<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_eportal_xapi;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use tool_eportal_xapi\local\assertion_signer;
use tool_eportal_xapi\local\cursor;
use tool_eportal_xapi\local\http_exception;
use tool_eportal_xapi\local\http_factory;
use tool_eportal_xapi\local\mexcbt_client;
use tool_eportal_xapi\local\token_client;

/**
 * Tests for the MEXCBT study-log and metadata client (V6 p.65-77).
 *
 * Uses a Guzzle MockHandler rather than \curl::mock_response(): curl's mock always answers
 * HTTP 200, so 401/429/406 could not be tested with it.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(mexcbt_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(cursor::class)]
final class mexcbt_client_test extends \advanced_testcase {
    /** @var \ArrayObject Request history. */
    private \ArrayObject $history;

    /** @var string Study-log base URL used in the tests. */
    private const BASE = 'https://studylog.mexcbt.example/v2/xAPI/statements';

    /**
     * Common setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        token_client::reset_cache();
        set_config('mexcbt_tokenurl', 'https://mexcbt.example/api/Lti/AccessToken/portal-0001', 'tool_eportal_xapi');
        set_config('mexcbt_studylogurl', self::BASE, 'tool_eportal_xapi');
        set_config('mexcbt_metainfourl', 'https://meta.mexcbt.example/mjk/apis/getMetaInfo', 'tool_eportal_xapi');
        assertion_signer::ensure_fallback_key();
    }

    /**
     * A client answered by $responses.
     *
     * @param Response[] $responses
     * @return mexcbt_client
     */
    private function client(array $responses): mexcbt_client {
        $this->history = new \ArrayObject();
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $http = new \core\http_client(['handler' => $stack, 'http_errors' => false]);
        return new mexcbt_client(new token_client(new assertion_signer(false), $http), $http);
    }

    /**
     * A token response.
     *
     * @param string $token
     * @return Response
     */
    private static function token(string $token = 'tok'): Response {
        return new Response(200, [], json_encode(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => 3600]));
    }

    /**
     * since is required.
     */
    public function test_since_required(): void {
        $client = $this->client([]);
        $this->expectException(\coding_exception::class);
        $client->build_first_url('');
    }

    /**
     * The first URL carries since, until and limit; limit is capped at 1000.
     */
    public function test_first_url_and_limit_cap(): void {
        $client = $this->client([]);
        set_config('pagelimit', 5000, 'tool_eportal_xapi');
        $url = $client->build_first_url('2022-01-05T08:15:00.000', '2022-01-06T00:00:00.000');
        $this->assertStringStartsWith(self::BASE . '?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('2022-01-05T08:15:00.000', $query['since']);
        $this->assertSame('2022-01-06T00:00:00.000', $query['until']);
        $this->assertSame('1000', $query['limit']);

        set_config('pagelimit', 0, 'tool_eportal_xapi');
        parse_str(parse_url($client->build_first_url('2022-01-05T08:15:00.000'), PHP_URL_QUERY), $query);
        $this->assertSame('0', $query['limit']);
        $this->assertArrayNotHasKey('until', $query);
    }

    /**
     * The "more" URL is returned and then requested verbatim, with the required headers.
     */
    public function test_more_followed_verbatim(): void {
        $more = 'https://studylog.mexcbt.example/v2/xAPI/statements?since=2022-01-05T08%3A15%3A00.000&cursor=AbC%2Fx%3D%3D';
        $client = $this->client([
            self::token('tok-a'),
            new Response(
                200,
                ['X-Experience-API-Version' => '1.0.3',
                'X-Experience-API-Consistent-Through' => '2022-03-03T06:00:00.000Z'],
                json_encode(['statements' => [['id' => 'a']], 'more' => $more])
            ),
            new Response(200, [], json_encode(['statements' => [['id' => 'b']]])),
        ]);

        $page1 = $client->fetch_page($client->build_first_url('2022-01-05T08:15:00.000'));
        $this->assertSame($more, $page1['more']);
        $this->assertSame('2022-03-03T06:00:00.000Z', $page1['consistentthrough']);
        $this->assertCount(1, $page1['statements']);

        $page2 = $client->fetch_page($page1['more']);
        $this->assertNull($page2['more']);

        // Requests: token, page 1, page 2 (the token is reused).
        $this->assertCount(3, $this->history);
        $request = $this->history[2]['request'];
        $this->assertSame($more, (string) $request->getUri());
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('1.0.3', $request->getHeaderLine('X-Experience-API-Version'));
        $this->assertSame('ja', $request->getHeaderLine('Accept-Language'));
        $this->assertSame('gzip', $request->getHeaderLine('Accept-Encoding'));
        $this->assertSame('Bearer tok-a', $request->getHeaderLine('Authorization'));
    }

    /**
     * 429 is a transient failure carrying Retry-After.
     */
    public function test_429(): void {
        $client = $this->client([self::token(), new Response(429, ['Retry-After' => '120'], '')]);
        try {
            $client->fetch_page($client->build_first_url('2022-01-05T08:15:00.000'));
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame(429, $e->httpstatus);
            $this->assertTrue($e->is_transient());
            $this->assertSame(120, $e->retryafter);
        }
    }

    /**
     * A 401 from the study-log API clears the token cache and retries once with a new token.
     */
    public function test_401_refreshes_token(): void {
        $client = $this->client([
            self::token('old'),
            new Response(401, [], ''),
            self::token('new'),
            new Response(200, [], '{"statements":[]}'),
        ]);
        $page = $client->fetch_page($client->build_first_url('2022-01-05T08:15:00.000'));
        $this->assertSame([], $page['statements']);
        $this->assertCount(4, $this->history);
        $this->assertSame('Bearer new', $this->history[3]['request']->getHeaderLine('Authorization'));
    }

    /**
     * Back-off after 429/5xx: 2^failcount x 30 minutes, capped at 24 hours; none after a 400.
     */
    public function test_backoff(): void {
        $cursor = cursor::load(cursor::SOURCE_LIVE, '2022-01-05T08:15:00.000');
        $cursor->mark_failure(429, 'x');
        $this->assertSame((int) $cursor->record->lastrun + 2 * 1800, $cursor->get_backoff_until());
        $cursor->mark_failure(503, 'x');
        $this->assertSame((int) $cursor->record->lastrun + 4 * 1800, $cursor->get_backoff_until());
        for ($i = 0; $i < 10; $i++) {
            $cursor->mark_failure(500, 'x');
        }
        $this->assertSame((int) $cursor->record->lastrun + DAYSECS, $cursor->get_backoff_until());
        $cursor->mark_failure(400, 'x');
        $this->assertSame(0, $cursor->get_backoff_until());
        $cursor->mark_success();
        $this->assertSame(0, $cursor->get_backoff_until());
    }

    /**
     * Time format: ISO 8601 to the millisecond, UTC [V6 p.66].
     */
    public function test_time_format(): void {
        // 1641370500 is 2022-01-05 08:15:00 UTC (checked with Python's datetime.timestamp()).
        $this->assertSame('2022-01-05T08:15:00.000', cursor::format_time(1641370500));
        $this->assertSame('2022-01-05T08:15:00.250', cursor::format_time(1641370500.25));
        $this->assertEqualsWithDelta(1646282703.051, cursor::parse_time('2022-03-03T04:45:03.051+00:00'), 0.0005);
        $this->assertEqualsWithDelta(1641370500.0, cursor::parse_time('2022-01-05T08:15:00.000'), 0.0005);
        $this->assertNull(cursor::parse_time('yesterday'));
    }

    /**
     * A study-log page whose Content-Length is over the limit is refused before its body is read,
     * with a clean error instead of an exhausted cron process.
     */
    public function test_page_over_size_limit_refused(): void {
        $client = $this->client([
            self::token(),
            new Response(200, ['Content-Length' => (string) (http_factory::MAX_BODY + 1)], '{"statements":[]}'),
        ]);
        try {
            $client->fetch_page($client->build_first_url('2022-01-05T08:15:00.000'));
            $this->fail('Expected an http_exception for a response over the size limit');
        } catch (http_exception $e) {
            $this->assertSame('response_too_large', $e->errorcode2);
            $this->assertFalse($e->is_transient());
        }
    }

    /**
     * getMetaInfo: 200 returns the JSON (資料9), 406 means not public.
     */
    public function test_metainfo(): void {
        $fixture = __DIR__ . '/fixtures/v6-appx9_p156-160_mexcbt-metainfo-api-response.json';
        if (!is_readable($fixture)) {
            self::markTestSkipped(
                'The ICT CONNECT 21 sample fixture (tests/fixtures/v6-appx9_*.json) is not in this copy: '
                    . 'it is not GPL, so release packages leave it out. Run this test from a git clone.'
            );
        }
        $json = file_get_contents($fixture);
        $client = $this->client([self::token(), new Response(200, [], $json), new Response(406, [], '')]);

        $result = $client->fetch_metainfo('http://cbt.mexcbt.mext.go.jp/tao.rdf#i63a3def6c427e143988a660796aee39a09');
        $this->assertSame(200, $result['status']);
        $this->assertSame('入門問題_児童生徒向け', json_decode($result['json'], true)['q_content_title']);
        parse_str(parse_url((string) $this->history[1]['request']->getUri(), PHP_URL_QUERY), $query);
        $this->assertSame('http://cbt.mexcbt.mext.go.jp/tao.rdf#i63a3def6c427e143988a660796aee39a09', $query['delivery_id']);
        $this->assertSame('true', $query['need_interaction']);

        $result = $client->fetch_metainfo('http://cbt.mock.local/tao.rdf#hidden');
        $this->assertSame(['status' => 406, 'json' => null], $result);
    }

    /**
     * Data for test_more_url_pinned: URLs on another scheme, host or port than the study-log URL.
     *
     * @return array
     */
    public static function foreign_url_provider(): array {
        return [
            'other host' => ['https://attacker.example/v2/xAPI/statements?cursor=abc'],
            'http downgrade' => ['http://studylog.mexcbt.example/v2/xAPI/statements?cursor=abc'],
            'other port' => ['https://studylog.mexcbt.example:8443/v2/xAPI/statements?cursor=abc'],
        ];
    }

    /**
     * A page URL (such as a "more" URL from the response) on another scheme, host or port than
     * the configured study-log URL is never requested, so the Bearer token cannot leak.
     *
     * @param string $url
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('foreign_url_provider')]
    public function test_more_url_pinned(string $url): void {
        $client = $this->client([self::token(), new Response(200, [], '{"statements":[]}')]);
        try {
            $client->fetch_page($url);
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame('more_host_mismatch', $e->errorcode2);
        }
        $this->assertCount(0, $this->history);
    }

    /**
     * A relative "more" URL is resolved against the study-log URL's origin, its path and query
     * unchanged.
     */
    public function test_relative_more_resolved(): void {
        $client = $this->client([
            self::token(),
            new Response(200, [], json_encode(['statements' => [], 'more' => '/v2/xAPI/statements?cursor=AbC%2Fx'])),
        ]);
        $page = $client->fetch_page($client->build_first_url('2022-01-05T08:15:00.000'));
        $this->assertSame('https://studylog.mexcbt.example/v2/xAPI/statements?cursor=AbC%2Fx', $page['more']);
    }

    /**
     * An http:// study-log URL is refused (tokens would travel in clear text); localhost is allowed
     * for the test mocks.
     */
    public function test_insecure_studylog_url_refused(): void {
        $client = $this->client([]);
        set_config('mexcbt_studylogurl', 'http://studylog.mexcbt.example/v2/xAPI/statements', 'tool_eportal_xapi');
        try {
            $client->build_first_url('2022-01-05T08:15:00.000');
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame('insecure_url', $e->errorcode2);
        }

        set_config('mexcbt_studylogurl', 'http://127.0.0.1:8301/v2/xAPI/statements', 'tool_eportal_xapi');
        $url = $client->build_first_url('2022-01-05T08:15:00.000');
        $this->assertStringStartsWith('http://127.0.0.1:8301/v2/xAPI/statements?', $url);
    }

    /**
     * A network error on the metadata API is reported as a metadata error, not a study-log one.
     */
    public function test_metainfo_network_error_message(): void {
        $client = $this->client([
            self::token(),
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://meta.mexcbt.example/mjk/apis/getMetaInfo')
            ),
        ]);
        try {
            $client->fetch_metainfo('http://cbt.mock.local/tao.rdf#i0001');
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame('error_metainfo', $e->errorcode);
            $this->assertSame(0, $e->httpstatus);
        }
    }
}
