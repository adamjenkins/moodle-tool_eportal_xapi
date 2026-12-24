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

namespace tool_eportal_xapi\task;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use tool_eportal_xapi\local\assertion_signer;
use tool_eportal_xapi\local\cursor;
use tool_eportal_xapi\local\http_factory;
use tool_eportal_xapi\local\sync;
use tool_eportal_xapi\local\token_client;

/**
 * Tests for the fetch task and the sync loop (paging, cursor, back-off, backfill).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(fetch_mexcbt_statements::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sync::class)]
final class fetch_mexcbt_statements_test extends \advanced_testcase {
    /** @var \ArrayObject Request history. */
    private \ArrayObject $history;

    /** @var string Study-log base URL. */
    private const BASE = 'https://studylog.mexcbt.example/v2/xAPI/statements';

    /** @var string The "more" URL the fake server returns. */
    private const MORE = 'https://studylog.mexcbt.example/v2/xAPI/statements?since=2022-03-01T00%3A00%3A00.000&cursor=Zz%2B1';

    /**
     * Common setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        token_client::reset_cache();
        set_config('enabled', 1, 'tool_eportal_xapi');
        set_config('mexcbt_tokenurl', 'https://mexcbt.example/api/Lti/AccessToken/portal-0001', 'tool_eportal_xapi');
        set_config('mexcbt_studylogurl', self::BASE, 'tool_eportal_xapi');
        set_config('initialsince', '2022-03-01T00:00:00.000', 'tool_eportal_xapi');
        assertion_signer::ensure_fallback_key();
        // Sign with the fallback key even when mod_mexcbt is installed on the test site.
        assertion_signer::force_source_for_testing(false);
    }

    /**
     * Tear down.
     */
    protected function tearDown(): void {
        http_factory::set_handler_for_testing(null);
        assertion_signer::force_source_for_testing(null);
        parent::tearDown();
    }

    /**
     * Inject responses into every HTTP client the plugin creates.
     *
     * @param Response[] $responses
     */
    private function respond(array $responses): void {
        $this->history = new \ArrayObject();
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        http_factory::set_handler_for_testing($stack);
    }

    /**
     * The 資料8 samples split into two pages.
     *
     * @return array[]
     */
    private static function pages(): array {
        $statements = [];
        $files = glob(dirname(__DIR__) . '/fixtures/v6-appx8_*.json') ?: [];
        if (count($files) !== 6) {
            self::markTestSkipped(
                'The ICT CONNECT 21 sample fixtures (tests/fixtures/v6-appx8_*.json) are not in this copy: '
                    . 'they are not GPL, so release packages leave them out. Run this test from a git clone.'
            );
        }
        foreach ($files as $file) {
            $statements[] = json_decode(file_get_contents($file), true);
        }
        return array_chunk($statements, 3);
    }

    /**
     * The task follows "more" verbatim, stages everything, clears moreurl and advances since.
     */
    public function test_two_pages(): void {
        global $DB;
        [$page1, $page2] = self::pages();
        $this->respond([
            new Response(200, [], '{"access_token":"tok","token_type":"Bearer","expires_in":3600}'),
            new Response(200, [], json_encode(['statements' => $page1, 'more' => self::MORE])),
            new Response(200, [], json_encode(['statements' => $page2])),
        ]);
        $sink = $this->redirectEvents();

        $this->expectOutputRegex('/status=ok pages=2 received=6 staged=6/');
        (new fetch_mexcbt_statements())->execute();

        $this->assertSame(6, $DB->count_records('tool_eportal_xapi_stmt'));
        $this->assertCount(3, $this->history);
        parse_str(parse_url((string) $this->history[1]['request']->getUri(), PHP_URL_QUERY), $query);
        $this->assertSame('2022-03-01T00:00:00.000', $query['since']);
        $this->assertSame(self::MORE, (string) $this->history[2]['request']->getUri());

        $cursor = cursor::find(cursor::SOURCE_LIVE);
        $this->assertNull($cursor->record->moreurl);
        $this->assertEquals(200, $cursor->record->laststatus);
        $this->assertEquals(0, $cursor->record->failcount);
        // Newest sample timestamp 2022-03-03T05:11:15.355Z minus the 6 h overlap.
        // Python: datetime.fromtimestamp(1646284275.355 - 21600, tz=timezone.utc) == 2022-03-02T23:11:15.355.
        $this->assertSame('2022-03-02T23:11:15.355', $cursor->record->since);

        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \tool_eportal_xapi\event\sync_completed);
        $this->assertCount(1, $events);
        $this->assertSame(6, reset($events)->other['staged']);
    }

    /**
     * A run stopped by the page cap saves "more"; the next run resumes from it verbatim.
     */
    public function test_resume_from_more(): void {
        [$page1, $page2] = self::pages();
        $this->respond([
            new Response(200, [], '{"access_token":"tok"}'),
            new Response(200, [], json_encode(['statements' => $page1, 'more' => self::MORE])),
            new Response(200, [], json_encode(['statements' => $page2])),
        ]);
        $result = (new sync())->run_live(false, 1);
        $this->assertSame('ok', $result->status);
        $this->assertFalse($result->complete);
        $cursor = cursor::find(cursor::SOURCE_LIVE);
        $this->assertSame(self::MORE, $cursor->record->moreurl);
        $this->assertSame('2022-03-01T00:00:00.000', $cursor->record->since);

        $result = (new sync())->run_live(false, 1);
        $this->assertTrue($result->complete);
        $this->assertSame(self::MORE, (string) $this->history[2]['request']->getUri());
        $this->assertNull(cursor::find(cursor::SOURCE_LIVE)->record->moreurl);
    }

    /**
     * 503 → failure recorded, sync_failed fired, and the next scheduled run backs off without a request.
     */
    public function test_backoff_skips_next_run(): void {
        $this->respond([
            new Response(200, [], '{"access_token":"tok"}'),
            new Response(503),
        ]);
        $sink = $this->redirectEvents();
        $result = (new sync())->run_live();
        $this->assertSame('failed', $result->status);
        $this->assertSame(503, $result->httpstatus);
        $this->assertCount(1, array_filter(
            $sink->get_events(),
            fn($e) => $e instanceof \tool_eportal_xapi\event\sync_failed
        ));

        $cursor = cursor::find(cursor::SOURCE_LIVE);
        $this->assertEquals(1, $cursor->record->failcount);
        $this->assertGreaterThan(time(), $cursor->get_backoff_until());

        $requests = count($this->history);
        $result = (new sync())->run_live();
        $this->assertSame('backoff', $result->status);
        $this->assertCount($requests, $this->history);
    }

    /**
     * A "more" URL on another host is not followed: the page already read is kept, the bad URL
     * is dropped from the cursor and the run is recorded as failed.
     */
    public function test_more_on_other_host_not_followed(): void {
        global $DB;
        [$page1, $page2] = self::pages();
        $foreign = 'https://attacker.example/v2/xAPI/statements?cursor=Zz%2B1';
        $this->respond([
            new Response(200, [], '{"access_token":"tok"}'),
            new Response(200, [], json_encode(['statements' => $page1, 'more' => $foreign])),
            new Response(200, [], json_encode(['statements' => $page2])),
        ]);
        $result = (new sync())->run_live();

        // Token and page 1 only: nothing was sent to the other host.
        $this->assertCount(2, $this->history);
        foreach ($this->history as $entry) {
            $this->assertNotSame('attacker.example', $entry['request']->getUri()->getHost());
        }
        $this->assertSame('failed', $result->status);
        $this->assertSame(3, $DB->count_records('tool_eportal_xapi_stmt'));
        $cursor = cursor::find(cursor::SOURCE_LIVE);
        $this->assertNull($cursor->record->moreurl);
        $this->assertStringContainsString('more_host_mismatch', (string) $cursor->record->lasterror);
    }

    /**
     * A statement dated in the future (no stored value, no Consistent-Through header) does not
     * move since beyond now, so the statements that arrive later are not skipped.
     */
    public function test_future_statement_does_not_push_since_ahead(): void {
        $statement = [
            'id' => \core\uuid::generate(),
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => 'https://portal.example.jp',
                'name' => \core\uuid::generate()]],
            'verb' => ['id' => \tool_eportal_xapi\api::VERB_COMPLETED],
            'object' => ['objectType' => 'Activity', 'id' => 'http://cbt.mock.local/tao.rdf#i0001'],
            'timestamp' => '2100-01-01T00:00:00.000Z',
        ];
        $this->respond([
            new Response(200, [], '{"access_token":"tok","token_type":"Bearer","expires_in":3600}'),
            new Response(200, [], json_encode(['statements' => [$statement]])),
        ]);
        $before = time();
        $result = (new sync())->run_live();
        $this->assertSame('ok', $result->status);
        $this->assertTrue($result->complete);

        $since = cursor::parse_time(cursor::find(cursor::SOURCE_LIVE)->record->since);
        $this->assertLessThanOrEqual(time() - sync::OVERLAP, $since);
        $this->assertGreaterThanOrEqual($before - sync::OVERLAP - 1, $since);
    }

    /**
     * Disabled: nothing happens.
     */
    public function test_disabled(): void {
        set_config('enabled', 0, 'tool_eportal_xapi');
        $this->respond([]);
        $this->assertSame('disabled', (new sync())->run_live()->status);
        $this->assertCount(0, $this->history);
    }

    /**
     * Backfill uses its own cursor: the live cursor is untouched and the backfill cursor is removed when done.
     */
    public function test_backfill_separate_cursor(): void {
        global $DB;
        $live = cursor::load(cursor::SOURCE_LIVE, '2026-10-01T00:00:00.000');
        [$page1] = self::pages();
        $this->respond([
            new Response(200, [], '{"access_token":"tok"}'),
            new Response(200, [], json_encode(['statements' => $page1])),
        ]);
        $result = (new sync())->run_backfill('2022-03-01T00:00:00.000', '2022-03-31T23:59:59.999');
        $this->assertSame('ok', $result->status);
        $this->assertSame(3, $result->staged);
        parse_str(parse_url((string) $this->history[1]['request']->getUri(), PHP_URL_QUERY), $query);
        $this->assertSame('2022-03-01T00:00:00.000', $query['since']);
        $this->assertSame('2022-03-31T23:59:59.999', $query['until']);

        $this->assertNull(cursor::find(cursor::SOURCE_BACKFILL));
        $after = $DB->get_record('tool_eportal_xapi_cursor', ['source' => cursor::SOURCE_LIVE]);
        $this->assertEquals($live->record, $after);
    }
}
