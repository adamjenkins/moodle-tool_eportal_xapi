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

use tool_eportal_xapi\local\stager;

/**
 * Tests for the stager, using every 資料8 sample statement.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(stager::class)]
final class stager_test extends \advanced_testcase {
    /**
     * The six 資料8 samples, decoded, keyed by file name.
     *
     * @return \stdClass[]
     */
    private static function samples(): array {
        $files = glob(__DIR__ . '/fixtures/v6-appx8_*.json') ?: [];
        if (count($files) !== 6) {
            self::markTestSkipped(
                'The ICT CONNECT 21 sample fixtures (tests/fixtures/v6-appx8_*.json) are not in this copy: '
                    . 'they are not GPL, so release packages leave them out. Run this test from a git clone.'
            );
        }
        $samples = [];
        foreach ($files as $file) {
            $samples[basename($file)] = json_decode(file_get_contents($file));
        }
        return $samples;
    }

    /**
     * Every sample is staged with the right columns.
     */
    public function test_all_samples_staged(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');

        $samples = self::samples();
        $this->assertCount(6, $samples);
        $result = (new stager())->stage(array_values($samples));
        $this->assertSame(6, $result->staged);
        $this->assertSame(0, $result->invalid);
        $this->assertSame(0, $result->rejected);
        $this->assertSame(6, $DB->count_records('tool_eportal_xapi_stmt', ['forwardstatus' => stager::STATUS_PENDING]));

        // Attempted.
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => 'b2d52f2c-cc4d-42d0-bd9e-78329b1ee00f']);
        $this->assertSame('mexcbt', $row->source);
        $this->assertSame('1fcdd088-66fc-11ec-b362-ebfd340b9cee', $row->actoruuid);
        $this->assertSame(api::VERB_ATTEMPTED, $row->verb);
        $this->assertSame('http://cbt.mexcbt.mext.go.jp/tao.rdf#i622045f5e345c32796458b2f60e7cedf2', $row->deliveryid);
        $this->assertSame(sha1($row->deliveryid), $row->deliveryidhash);
        $this->assertSame(sha1($row->objectid), $row->objectidhash);
        // Python: datetime.fromisoformat('2022-03-03T04:45:03.051+00:00').timestamp() == 1646282703.051.
        $this->assertEquals(1646282703, $row->timestamp);
        $this->assertSame('2022-03-03T04:45:03.051+00:00', $row->timestampraw);
        $this->assertNull($row->userid);

        // Completed: the trailing space in homePage is trimmed; scores and flags extracted.
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => 'b1c0a4c4-0248-4bcf-9b7a-7f6fdb7124fa']);
        $this->assertSame('https://example.platform.jp', $row->actorhomepage);
        $this->assertSame(api::VERB_COMPLETED, $row->verb);
        $this->assertEquals(0, $row->success);
        $this->assertEquals(1, $row->completion);
        $this->assertEquals(5, $row->scoreraw);
        $this->assertEquals(10, $row->scoremax);
        $this->assertEquals(0.5, $row->scorescaled);
        // The stored statement is the statement as received.
        $this->assertEquals($samples['v6-appx8_p148-149_xapi_completed.json'], json_decode($row->statement));

        // Answered type 1: response.
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => '0d0e1dae-1110-4a7c-931d-dc0c41865f25']);
        $this->assertSame('choice_2', $row->response);
        $this->assertEquals(1, $row->success);
        $this->assertNull($row->parentid);

        // Answered type 2 interaction: parent id.
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => 'cab0d5f6-1f6e-4de3-b1de-4074d466280e']);
        $this->assertSame('http://cbt.mexcbt.mext.go.jp/tao.rdf#i622045e9b35ff31863602e0f0d3ced844', $row->parentid);
        $this->assertSame('3', $row->response);
        $this->assertNull($row->scoreraw);

        // Answered type 2 item: no success flag.
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => 'fe4bd9d9-cd48-46ef-9582-a2a0fea3ea39']);
        $this->assertNull($row->success);
        $this->assertEquals(6, $row->scoremax);

        // Viewed.
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => '472a2eec-2f36-422c-a5ad-9c543a48f55c']);
        $this->assertSame(api::VERB_VIEWED, $row->verb);
    }

    /**
     * Staging the same statements again stores nothing new; duplicates inside one batch count once.
     */
    public function test_duplicates_ignored(): void {
        global $DB;
        $this->resetAfterTest();
        $samples = array_values(self::samples());
        $stager = new stager();
        $stager->stage($samples);

        $again = $stager->stage(array_merge($samples, [$samples[0]]));
        $this->assertSame(0, $again->staged);
        $this->assertSame(7, $again->duplicates);
        $this->assertSame(6, $DB->count_records('tool_eportal_xapi_stmt'));
    }

    /**
     * With the LRS off, statements are kept but marked skipped.
     */
    public function test_lrs_disabled_skips(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('lrs_enabled', 0, 'tool_eportal_xapi');
        (new stager())->stage(array_values(self::samples()));
        $this->assertSame(6, $DB->count_records_select(
            'tool_eportal_xapi_stmt',
            'forwardstatus = :status AND ' . $DB->sql_compare_text('lasterror') . ' = ' . $DB->sql_compare_text(':err'),
            ['status' => stager::STATUS_SKIPPED, 'err' => 'lrs_disabled']
        ));
    }

    /**
     * An actor with an e-mail address is rejected, never forwarded, and the address is not stored.
     */
    public function test_personal_data_rejected_and_redacted(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        $statement = self::samples()['v6-appx8_p147-148_xapi_attempted.json'];
        $statement->actor->mbox = 'mailto:child@example.jp';
        $statement->actor->name = 'Taro Yamada';

        $result = (new stager())->stage([$statement]);
        $this->assertSame(1, $result->rejected);
        $row = $DB->get_record('tool_eportal_xapi_stmt', ['statementid' => $statement->id]);
        $this->assertEquals(stager::STATUS_SKIPPED, $row->forwardstatus);
        $this->assertStringStartsWith('actor_personal_data:', $row->lasterror);
        $this->assertStringNotContainsString('child@example.jp', $row->statement);
        $this->assertStringNotContainsString('Taro Yamada', $row->statement);
    }

    /**
     * Statements without an id, verb, object or a parseable timestamp are not staged.
     */
    public function test_invalid_statements(): void {
        $this->resetAfterTest();
        $base = self::samples()['v6-appx8_p147-148_xapi_attempted.json'];
        $noid = clone $base;
        unset($noid->id);
        $badtime = json_decode(json_encode($base));
        $badtime->id = '11111111-2222-4333-8444-555555555555';
        $badtime->timestamp = 'not a time';
        $result = (new stager())->stage([$noid, $badtime, 'not an object']);
        $this->assertSame(3, $result->invalid);
        $this->assertSame(0, $result->staged);
    }

    /**
     * A forced userid is stored (generator path); without ltisource_eportal the UUID is not resolved.
     */
    public function test_userid(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $row = $generator->create_statement(['verb' => ['id' => api::VERB_ANSWERED]], (int) $user->id);
        $this->assertEquals($user->id, $row->userid);
        $this->assertSame(api::VERB_ANSWERED, $row->verb);
    }

    /**
     * When more UUIDs are unresolved than one run looks up, the newest are tried first, so UUIDs
     * that never resolve (learners not on this site) cannot block the ones that do.
     */
    public function test_link_newest_uuids_first(): void {
        global $DB;
        $this->resetAfterTest();
        if (!\tool_eportal_xapi\local\identity_bridge::available()) {
            $this->markTestSkipped('ltisource_eportal is not installed: UUID mapping needs its identity API.');
        }
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        // Three UUIDs nobody on this site has, staged first (they also sort first).
        foreach ([1, 2, 3] as $n) {
            $generator->create_statement(['actoruuid' => sprintf('00000000-0000-4000-8000-%012d', $n)]);
        }
        // A newer statement whose UUID is mapped to a user only after it was staged.
        $uuid = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
        $row = $generator->create_statement(['actoruuid' => $uuid]);
        $this->assertNull($DB->get_field('tool_eportal_xapi_stmt', 'userid', ['id' => $row->id]));
        $user = $this->getDataGenerator()->create_user();
        \ltisource_eportal\identity::assign_uuid((int) $user->id, $uuid, \ltisource_eportal\identity::SOURCE_ROSTER);
        \tool_eportal_xapi\local\identity_bridge::reset_cache();

        $this->assertSame(1, stager::link_unresolved_users(2));
        $this->assertEquals($user->id, $DB->get_field('tool_eportal_xapi_stmt', 'userid', ['id' => $row->id]));
    }
}
