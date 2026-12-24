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
use tool_eportal_xapi\local\forwarder;
use tool_eportal_xapi\local\http_exception;
use tool_eportal_xapi\local\http_factory;
use tool_eportal_xapi\local\lrs_client;
use tool_eportal_xapi\local\stager;

/**
 * Tests for the LRS client and the forwarder (xAPI 1.0.3; V6 p.102 4.1.2, p.104 4.1.4).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(lrs_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(forwarder::class)]
final class lrs_client_test extends \advanced_testcase {
    /** @var \ArrayObject Request history. */
    private \ArrayObject $history;

    /**
     * Common setup: Basic auth against a stub LRS.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        lrs_client::reset_cache();
        set_config('lrs_endpoint', 'https://lrs.example/xapi/', 'tool_eportal_xapi');
        set_config('lrs_authtype', 'basic', 'tool_eportal_xapi');
        set_config('lrs_username', 'moodle', 'tool_eportal_xapi');
        set_config('lrs_password', 'change-me', 'tool_eportal_xapi');
    }

    /**
     * Tear down: remove the injected handler.
     */
    protected function tearDown(): void {
        http_factory::set_handler_for_testing(null);
        parent::tearDown();
    }

    /**
     * A handler stack answering with $responses.
     *
     * @param Response[] $responses
     * @return HandlerStack
     */
    private function stack(array $responses): HandlerStack {
        $this->history = new \ArrayObject();
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        return $stack;
    }

    /**
     * A client answering with $responses.
     *
     * @param Response[] $responses
     * @return lrs_client
     */
    private function client(array $responses): lrs_client {
        return new lrs_client(new \core\http_client(['handler' => $this->stack($responses), 'http_errors' => false]));
    }

    /**
     * Two statements keyed by id.
     *
     * @return \stdClass[]
     */
    private static function statements(): array {
        $out = [];
        foreach (['11111111-2222-4333-8444-555555555551', '11111111-2222-4333-8444-555555555552'] as $id) {
            $out[$id] = (object) ['id' => $id, 'actor' => (object) ['objectType' => 'Agent',
                'account' => (object) ['homePage' => 'https://portal.example', 'name' => '1fcdd088-66fc-11ec-b362-ebfd340b9cee']],
                'verb' => (object) ['id' => api::VERB_COMPLETED], 'object' => (object) ['id' => 'http://x/t']];
        }
        return $out;
    }

    /**
     * A batch is one POST to …/statements with the xAPI version and Basic auth headers.
     */
    public function test_batch_post(): void {
        $client = $this->client([new Response(200, [], json_encode(array_keys(self::statements())))]);
        $results = $client->send(self::statements());
        $this->assertCount(2, $results);
        foreach ($results as $result) {
            $this->assertTrue($result['ok']);
        }
        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://lrs.example/xapi/statements', (string) $request->getUri());
        $this->assertSame('1.0.3', $request->getHeaderLine('X-Experience-API-Version'));
        $this->assertSame('Basic ' . base64_encode('moodle:change-me'), $request->getHeaderLine('Authorization'));
        $this->assertCount(2, json_decode((string) $request->getBody()));
    }

    /**
     * 409 on a batch → one PUT each; a 409 on a PUT (id already stored) counts as sent.
     */
    public function test_409_duplicate_treated_as_sent(): void {
        $client = $this->client([new Response(409), new Response(204), new Response(409)]);
        $results = array_values($client->send(self::statements()));
        $this->assertTrue($results[0]['ok']);
        $this->assertNull($results[0]['note']);
        $this->assertTrue($results[1]['ok']);
        $this->assertSame('lrs_conflict_already_stored', $results[1]['note']);
        $put = $this->history[1]['request'];
        $this->assertSame('PUT', $put->getMethod());
        $this->assertSame(
            'https://lrs.example/xapi/statements?statementId=11111111-2222-4333-8444-555555555551',
            (string) $put->getUri()
        );
    }

    /**
     * 400 on a batch isolates the bad statement; it fails permanently, the other is sent.
     */
    public function test_400_isolates_bad_statement(): void {
        $client = $this->client([new Response(400), new Response(204), new Response(400, [], '{"error":"bad actor"}')]);
        $results = array_values($client->send(self::statements()));
        $this->assertTrue($results[0]['ok']);
        $this->assertFalse($results[1]['ok']);
        $this->assertTrue($results[1]['permanent']);
    }

    /**
     * 5xx decides nothing: a transient exception.
     */
    public function test_503_is_transient(): void {
        $client = $this->client([new Response(503)]);
        try {
            $client->send(self::statements());
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame(503, $e->httpstatus);
            $this->assertTrue($e->is_transient());
        }
    }

    /**
     * OAuth 2.0 client credentials (client_secret_basic), and one token refresh after a 401.
     */
    public function test_oauth2(): void {
        set_config('lrs_authtype', 'oauth2', 'tool_eportal_xapi');
        set_config('lrs_tokenurl', 'https://lrs.example/oauth/token', 'tool_eportal_xapi');
        set_config('lrs_clientid', 'moodle', 'tool_eportal_xapi');
        set_config('lrs_clientsecret', 's3cret', 'tool_eportal_xapi');
        set_config('lrs_scope', 'statements/write', 'tool_eportal_xapi');
        $client = $this->client([
            new Response(200, [], '{"access_token":"t1","token_type":"bearer","expires_in":3600}'),
            new Response(401),
            new Response(200, [], '{"access_token":"t2","token_type":"bearer","expires_in":3600}'),
            new Response(200, [], '[]'),
        ]);
        $results = $client->send(self::statements());
        $this->assertCount(2, $results);

        $token = $this->history[0]['request'];
        $this->assertSame('https://lrs.example/oauth/token', (string) $token->getUri());
        $this->assertSame('Basic ' . base64_encode('moodle:s3cret'), $token->getHeaderLine('Authorization'));
        parse_str((string) $token->getBody(), $form);
        $this->assertSame('client_credentials', $form['grant_type']);
        $this->assertSame('statements/write', $form['scope']);
        $this->assertSame('Bearer t1', $this->history[1]['request']->getHeaderLine('Authorization'));
        $this->assertSame('Bearer t2', $this->history[3]['request']->getHeaderLine('Authorization'));
    }

    /**
     * The Basic password is stored encrypted (settings page, upgrade step) and sent decrypted.
     */
    public function test_basic_password_stored_encrypted_is_decrypted(): void {
        set_config('lrs_password', \core\encryption::encrypt('change-me'), 'tool_eportal_xapi');
        $client = $this->client([new Response(200, [], '[]')]);
        $client->send(self::statements());
        $this->assertSame(
            'Basic ' . base64_encode('moodle:change-me'),
            $this->history[0]['request']->getHeaderLine('Authorization')
        );
    }

    /**
     * The OAuth 2.0 client secret is stored encrypted and sent decrypted to the token URL.
     */
    public function test_oauth2_client_secret_stored_encrypted_is_decrypted(): void {
        set_config('lrs_authtype', 'oauth2', 'tool_eportal_xapi');
        set_config('lrs_tokenurl', 'https://lrs.example/oauth/token', 'tool_eportal_xapi');
        set_config('lrs_clientid', 'moodle', 'tool_eportal_xapi');
        set_config('lrs_clientsecret', \core\encryption::encrypt('s3cret'), 'tool_eportal_xapi');
        $client = $this->client([
            new Response(200, [], '{"access_token":"t1","token_type":"bearer","expires_in":3600}'),
            new Response(200, [], '[]'),
        ]);
        $client->send(self::statements());
        $this->assertSame(
            'Basic ' . base64_encode('moodle:s3cret'),
            $this->history[0]['request']->getHeaderLine('Authorization')
        );
    }

    /**
     * The settings page stores the secrets encrypted, and an unset secret reads as '' (so the
     * upgrade settings page never waits for it).
     */
    public function test_secret_setting_encrypts(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new \tool_eportal_xapi\admin\setting_secret('tool_eportal_xapi/lrs_clientsecret', 'Secret', '');
        unset_config('lrs_clientsecret', 'tool_eportal_xapi');
        $this->assertSame('', $setting->get_setting());
        $this->assertSame('', $setting->write_setting('s3cret'));
        $stored = get_config('tool_eportal_xapi', 'lrs_clientsecret');
        $this->assertNotSame('s3cret', $stored);
        $this->assertTrue(\tool_eportal_xapi\local\config::is_encrypted($stored));
        $this->assertSame('s3cret', \tool_eportal_xapi\local\config::get_secret('lrs_clientsecret'));
    }

    /**
     * The forwarder sends pending statements, normalised, and marks them sent.
     */
    public function test_forwarder(): void {
        global $DB;
        set_config('enabled', 1, 'tool_eportal_xapi');
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        $statements = [];
        $files = glob(__DIR__ . '/fixtures/v6-appx8_*.json') ?: [];
        if (count($files) !== 6) {
            self::markTestSkipped(
                'The ICT CONNECT 21 sample fixtures (tests/fixtures/v6-appx8_*.json) are not in this copy: '
                    . 'they are not GPL, so release packages leave them out. Run this test from a git clone.'
            );
        }
        foreach ($files as $file) {
            $statements[] = json_decode(file_get_contents($file));
        }
        $statements[0]->stored = '2022-03-03T05:00:00.000Z';
        (new stager())->stage($statements);

        http_factory::set_handler_for_testing($this->stack([new Response(200, [], '[]')]));
        $result = (new forwarder())->run();
        $this->assertSame('ok', $result->status);
        $this->assertSame(6, $result->sent);
        $this->assertSame(6, $DB->count_records('tool_eportal_xapi_stmt', ['forwardstatus' => stager::STATUS_SENT]));

        $body = json_decode((string) $this->history[0]['request']->getBody());
        $this->assertCount(6, $body);
        foreach ($body as $statement) {
            $this->assertSame(trim($statement->actor->account->homePage), $statement->actor->account->homePage);
            $this->assertObjectNotHasProperty('stored', $statement);
        }
    }

    /**
     * A transient LRS failure leaves statements pending, with no attempt counted against them:
     * the failure belongs to the run, not to the statements.
     */
    public function test_forwarder_transient_failure(): void {
        global $DB;
        set_config('enabled', 1, 'tool_eportal_xapi');
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $row = $generator->create_statement([]);

        http_factory::set_handler_for_testing($this->stack([new Response(500)]));
        $result = (new forwarder())->run();
        $this->assertSame('failed', $result->status);
        $this->assertNotEmpty($result->error);
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['id' => $row->id]);
        $this->assertEquals(stager::STATUS_PENDING, $row->forwardstatus);
        $this->assertEquals(0, $row->forwardattempts);
    }

    /**
     * Many failed runs (an LRS outage, an expired secret) never turn pending statements into
     * failed ones: they wait for the LRS to come back.
     */
    public function test_forwarder_failed_runs_keep_statements_pending(): void {
        global $DB;
        set_config('enabled', 1, 'tool_eportal_xapi');
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $row = $generator->create_statement([]);

        for ($run = 0; $run < 12; $run++) {
            // A later cron run, after any pause from the previous failure has passed.
            $DB->delete_records('tool_eportal_xapi_cursor', ['source' => 'lrs']);
            $response = $run % 2 ? new Response(401) : new Response(503);
            http_factory::set_handler_for_testing($this->stack([$response]));
            $result = (new forwarder())->run();
            $this->assertSame('failed', $result->status);
            $this->assertCount(1, $this->history);
        }
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['id' => $row->id]);
        $this->assertEquals(stager::STATUS_PENDING, $row->forwardstatus);
        $this->assertEquals(0, $row->forwardattempts);
    }

    /**
     * After a failed run the forwarder pauses, for at least as long as the LRS's Retry-After asks.
     */
    public function test_forwarder_backs_off_and_honours_retry_after(): void {
        set_config('enabled', 1, 'tool_eportal_xapi');
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $generator->create_statement([]);

        http_factory::set_handler_for_testing($this->stack([
            new Response(503, ['Retry-After' => '7200']),
            new Response(200, [], '[]'),
        ]));
        $this->assertSame('failed', (new forwarder())->run()->status);

        // The next scheduled run sends nothing.
        $this->assertSame('backoff', (new forwarder())->run()->status);
        $this->assertCount(1, $this->history);

        // The pause lasts at least the two hours the LRS asked for.
        $pause = \tool_eportal_xapi\local\cursor::find('lrs');
        $this->assertNotNull($pause);
        $this->assertGreaterThanOrEqual(time() + 7200 - 60, \tool_eportal_xapi\local\cursor::parse_time($pause->record->since));
    }

    /**
     * An http:// LRS endpoint on a non-local host is refused before anything is sent.
     */
    public function test_insecure_endpoint_refused(): void {
        set_config('lrs_endpoint', 'http://lrs.example/xapi/', 'tool_eportal_xapi');
        $client = $this->client([new Response(200, [], '[]')]);
        try {
            $client->send(self::statements());
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame('insecure_url', $e->errorcode2);
        }
        $this->assertCount(0, $this->history);
    }
}
