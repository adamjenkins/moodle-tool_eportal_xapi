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

/**
 * Tests for the public read API.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(statement_record::class)]
final class api_test extends \advanced_testcase {
    /** @var string A delivery id. */
    private const D1 = 'http://cbt.mock.local/tao.rdf#i0001';

    /** @var string Another delivery id. */
    private const D2 = 'http://cbt.mock.local/tao.rdf#i0002';

    /**
     * Stage a statement.
     *
     * @param int $userid
     * @param string $verb
     * @param string $delivery
     * @param string $time ISO 8601
     * @param array $extra
     * @return \stdClass
     */
    private function stmt(int $userid, string $verb, string $delivery, string $time, array $extra = []): \stdClass {
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        return $generator->create_statement(array_replace_recursive(
            ['verb' => ['id' => $verb], 'deliveryid' => $delivery, 'timestamp' => $time],
            $extra
        ), $userid);
    }

    /**
     * get_statements_for_users: newest first, filters, paging.
     */
    public function test_get_statements_for_users(): void {
        $this->resetAfterTest();
        $u1 = (int) $this->getDataGenerator()->create_user()->id;
        $u2 = (int) $this->getDataGenerator()->create_user()->id;
        $u3 = (int) $this->getDataGenerator()->create_user()->id;
        $this->stmt($u1, api::VERB_ATTEMPTED, self::D1, '2026-05-01T09:00:00.000Z');
        $this->stmt($u1, api::VERB_COMPLETED, self::D1, '2026-05-01T09:30:00.000Z');
        $this->stmt($u2, api::VERB_COMPLETED, self::D2, '2026-05-02T09:30:00.000Z');
        $this->stmt($u3, api::VERB_COMPLETED, self::D1, '2026-05-03T09:30:00.000Z');

        $all = api::get_statements_for_users([$u1, $u2]);
        $this->assertCount(3, $all);
        $this->assertInstanceOf(statement_record::class, $all[0]);
        $this->assertSame($u2, $all[0]->userid);
        $this->assertSame(api::VERB_ATTEMPTED, $all[2]->verb);

        $this->assertCount(2, api::get_statements_for_users([$u1, $u2], ['verb' => api::VERB_COMPLETED]));
        $this->assertCount(2, api::get_statements_for_users([$u1, $u2], ['deliveryid' => self::D1]));
        $since = strtotime('2026-05-01T09:15:00Z');
        $until = strtotime('2026-05-01T23:59:59Z');
        $this->assertCount(1, api::get_statements_for_users([$u1, $u2], ['since' => $since, 'until' => $until]));
        $page = api::get_statements_for_users([$u1, $u2], [], 1, 1);
        $this->assertCount(1, $page);
        $this->assertSame(api::VERB_COMPLETED, $page[0]->verb);
        $this->assertSame($u1, $page[0]->userid);
        $this->assertSame([], api::get_statements_for_users([]));
    }

    /**
     * get_latest_completed returns one record per user, the newest.
     */
    public function test_get_latest_completed(): void {
        $this->resetAfterTest();
        $u1 = (int) $this->getDataGenerator()->create_user()->id;
        $u2 = (int) $this->getDataGenerator()->create_user()->id;
        $this->stmt(
            $u1,
            api::VERB_COMPLETED,
            self::D1,
            '2026-05-01T09:30:00.000Z',
            ['result' => ['score' => ['raw' => 3, 'max' => 10, 'scaled' => 0.3]]]
        );
        $this->stmt(
            $u1,
            api::VERB_COMPLETED,
            self::D1,
            '2026-06-01T09:30:00.000Z',
            ['result' => ['score' => ['raw' => 8, 'max' => 10, 'scaled' => 0.8], 'success' => true]]
        );
        $this->stmt($u2, api::VERB_COMPLETED, self::D2, '2026-06-01T09:30:00.000Z');
        $this->stmt($u2, api::VERB_ATTEMPTED, self::D1, '2026-06-01T09:00:00.000Z');

        $latest = api::get_latest_completed(self::D1, [$u1, $u2]);
        $this->assertSame([$u1], array_keys($latest));
        $this->assertSame(8.0, $latest[$u1]->scoreraw);
        $this->assertSame(10.0, $latest[$u1]->scoremax);
        $this->assertTrue($latest[$u1]->success);
        $this->assertSame(self::D1, $latest[$u1]->deliveryid);
    }

    /**
     * get_answered returns the answered statements for the delivery, with response and parent.
     */
    public function test_get_answered(): void {
        $this->resetAfterTest();
        $u1 = (int) $this->getDataGenerator()->create_user()->id;
        $this->stmt($u1, api::VERB_ANSWERED, self::D1, '2026-05-01T09:10:00.000Z', [
            'object' => ['id' => self::D1 . '?activity=RESPONSE_1'],
            'result' => ['response' => 'choice_2', 'success' => false],
            'context' => ['contextActivities' => ['parent' => [['id' => 'http://cbt.mock.local/tao.rdf#item1']]]],
        ]);
        $this->stmt($u1, api::VERB_ANSWERED, self::D2, '2026-05-01T09:10:00.000Z');
        $this->stmt($u1, api::VERB_COMPLETED, self::D1, '2026-05-01T09:30:00.000Z');

        $answered = api::get_answered(self::D1, [$u1]);
        $this->assertCount(1, $answered);
        $this->assertSame('choice_2', $answered[0]->response);
        $this->assertFalse($answered[0]->success);
        $this->assertSame('http://cbt.mock.local/tao.rdf#item1', $answered[0]->parentid);
        $this->assertSame([], api::get_answered(self::D1, []));
    }

    /**
     * get_metainfo: decoded JSON for 200, null for 406 and unknown deliveries.
     */
    public function test_get_metainfo(): void {
        global $DB;
        $this->resetAfterTest();
        $fixture = __DIR__ . '/fixtures/v6-appx9_p156-160_mexcbt-metainfo-api-response.json';
        if (!is_readable($fixture)) {
            self::markTestSkipped(
                'The ICT CONNECT 21 sample fixture (tests/fixtures/v6-appx9_*.json) is not in this copy: '
                    . 'it is not GPL, so release packages leave it out. Run this test from a git clone.'
            );
        }
        $json = file_get_contents($fixture);
        $DB->insert_record('tool_eportal_xapi_meta', (object) ['deliveryidhash' => sha1(self::D1), 'deliveryid' => self::D1,
            'json' => $json, 'httpstatus' => 200, 'timefetched' => time()]);
        $DB->insert_record('tool_eportal_xapi_meta', (object) ['deliveryidhash' => sha1(self::D2), 'deliveryid' => self::D2,
            'json' => null, 'httpstatus' => 406, 'timefetched' => time()]);

        $meta = api::get_metainfo(self::D1);
        $this->assertSame('文部科学省', $meta['q_publisher_name']);
        $this->assertIsArray($meta['item_meta_list']);
        $this->assertNull(api::get_metainfo(self::D2));
        $this->assertNull(api::get_metainfo('http://unknown'));
    }

    /**
     * get_sync_status counts and cursor fields.
     */
    public function test_get_sync_status(): void {
        $this->resetAfterTest();
        $status = api::get_sync_status();
        $this->assertSame(0, $status->lastrun);
        $this->assertSame(0, $status->total);

        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        $u1 = (int) $this->getDataGenerator()->create_user()->id;
        $this->stmt($u1, api::VERB_COMPLETED, self::D1, '2026-05-01T09:30:00.000Z');
        $cursor = \tool_eportal_xapi\local\cursor::load(\tool_eportal_xapi\local\cursor::SOURCE_LIVE, '2026-05-01T00:00:00.000');
        $cursor->mark_failure(503, 'Service Unavailable');

        $status = api::get_sync_status();
        $this->assertSame(1, $status->total);
        $this->assertSame(1, $status->pending);
        $this->assertSame(0, $status->failed);
        $this->assertSame(503, $status->laststatus);
        $this->assertSame('Service Unavailable', $status->lasterror);
        $this->assertGreaterThan(0, $status->lastrun);
    }
}
