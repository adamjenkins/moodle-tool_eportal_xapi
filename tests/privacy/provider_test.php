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

namespace tool_eportal_xapi\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Privacy provider tests.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    private \stdClass $u1;

    /** @var \stdClass */
    private \stdClass $u2;

    /**
     * Two users with statements each.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->u1 = $this->getDataGenerator()->create_user();
        $this->u2 = $this->getDataGenerator()->create_user();
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $generator->create_statement(['result' => ['response' => 'u1-answer']], (int) $this->u1->id);
        $generator->create_statement([], (int) $this->u1->id);
        $generator->create_statement([], (int) $this->u2->id);
    }

    /**
     * Metadata lists the table and both external locations.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('tool_eportal_xapi'))->get_collection();
        $byname = [];
        foreach ($items as $item) {
            $byname[$item->get_name()] = $item;
        }
        $this->assertArrayHasKey('tool_eportal_xapi_stmt', $byname);
        $this->assertArrayHasKey('mexcbt_studylog', $byname);
        $this->assertArrayHasKey('lrs', $byname);

        // Every stored column that is about the learner is declared.
        $fields = array_keys($byname['tool_eportal_xapi_stmt']->get_privacy_fields());
        $expected = ['statementid', 'actoruuid', 'actorhomepage', 'userid', 'verb', 'objectid', 'deliveryid',
            'parentid', 'success', 'completion', 'scoreraw', 'scoremax', 'scorescaled', 'response', 'timestamp',
            'timestampraw', 'stored', 'statement', 'timefetched', 'forwardstatus', 'timeforwarded', 'lasterror'];
        foreach ($expected as $field) {
            $this->assertContains($field, $fields);
        }

        // What is forwarded to the LRS includes the statement's time and context.
        $fields = array_keys($byname['lrs']->get_privacy_fields());
        foreach (['actoruuid', 'verb', 'object', 'result', 'context', 'timestamp'] as $field) {
            $this->assertContains($field, $fields);
        }

        // Every description is a real string.
        $strings = get_string_manager();
        foreach ($byname as $item) {
            $this->assertTrue($strings->string_exists($item->get_summary(), 'tool_eportal_xapi'));
            foreach ($item->get_privacy_fields() as $identifier) {
                $this->assertTrue($strings->string_exists($identifier, 'tool_eportal_xapi'), $identifier);
            }
        }
    }

    /**
     * The released-UUID rows (a hash of a deleted learner's UUID and the deletion time, kept in
     * tool_eportal_xapi_cursor) are declared, with real strings.
     */
    public function test_get_metadata_declares_released_uuids(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('tool_eportal_xapi'))->get_collection();
        $byname = [];
        foreach ($items as $item) {
            $byname[$item->get_name()] = $item;
        }
        $this->assertArrayHasKey('tool_eportal_xapi_cursor', $byname);
        $fields = $byname['tool_eportal_xapi_cursor']->get_privacy_fields();
        $this->assertSame(['source', 'lastrun'], array_keys($fields));
        $strings = get_string_manager();
        $this->assertTrue($strings->string_exists($byname['tool_eportal_xapi_cursor']->get_summary(), 'tool_eportal_xapi'));
        foreach ($fields as $identifier) {
            $this->assertTrue($strings->string_exists($identifier, 'tool_eportal_xapi'), $identifier);
        }
    }

    /**
     * A privacy erasure marks the user's UUID as released: the same statement fetched again
     * afterwards (the 6-hour overlap re-read, or a backfill) is not stored again, so it is not
     * linked back to the user. This works without ltisource_eportal (the UUID comes from the
     * user's own rows).
     */
    public function test_erasure_releases_uuid(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $uuid = \core\uuid::generate();
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $row = $generator->create_statement(['actoruuid' => $uuid], (int) $user->id);
        $statement = json_decode($row->statement);

        $context = \core\context\user::instance($user->id);
        provider::delete_data_for_user(new approved_contextlist($user, 'tool_eportal_xapi', [$context->id]));
        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['actoruuid' => $uuid]));

        // The next fetch reads the same statement again.
        $result = (new \tool_eportal_xapi\local\stager())->stage([$statement]);

        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['actoruuid' => $uuid]));
        $this->assertSame(1, $result->released);
    }

    /**
     * Contexts and users.
     */
    public function test_contexts_and_users(): void {
        $contexts = provider::get_contexts_for_userid((int) $this->u1->id)->get_contextids();
        $this->assertEquals([\core\context\user::instance($this->u1->id)->id], array_values($contexts));

        $nobody = $this->getDataGenerator()->create_user();
        $this->assertCount(0, provider::get_contexts_for_userid((int) $nobody->id));

        $userlist = new userlist(\core\context\user::instance($this->u2->id), 'tool_eportal_xapi');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$this->u2->id], $userlist->get_userids());

        $userlist = new userlist(\core\context\system::instance(), 'tool_eportal_xapi');
        provider::get_users_in_context($userlist);
        $this->assertCount(0, $userlist);
    }

    /**
     * Export writes the user's statements to their user context.
     */
    public function test_export(): void {
        $context = \core\context\user::instance($this->u1->id);
        $this->export_context_data_for_user((int) $this->u1->id, $context, 'tool_eportal_xapi');
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data([get_string('privacy:path', 'tool_eportal_xapi')]);
        $this->assertCount(2, $data->statements);
        $responses = array_column(array_map(fn($s) => (array) $s, $data->statements), 'response');
        $this->assertContains('u1-answer', $responses);
    }

    /**
     * Delete for one user leaves the other user's data.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $context = \core\context\user::instance($this->u1->id);
        provider::delete_data_for_user(new approved_contextlist($this->u1, 'tool_eportal_xapi', [$context->id]));
        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $this->u1->id]));
        $this->assertSame(1, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $this->u2->id]));
    }

    /**
     * Delete for users in a context, and for all users in a context.
     */
    public function test_delete_data_for_users_and_context(): void {
        global $DB;
        $context = \core\context\user::instance($this->u2->id);
        provider::delete_data_for_users(new approved_userlist($context, 'tool_eportal_xapi', [$this->u2->id]));
        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $this->u2->id]));
        $this->assertSame(2, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $this->u1->id]));

        provider::delete_data_for_all_users_in_context(\core\context\user::instance($this->u1->id));
        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt'));
    }

    /**
     * Rows staged before the UUID was linked (userid null) are found and deleted by UUID
     * when ltisource_eportal is installed.
     */
    public function test_delete_by_uuid(): void {
        global $DB;
        if (!\tool_eportal_xapi\local\identity_bridge::available()) {
            $this->markTestSkipped('ltisource_eportal is not installed: deletion by UUID needs its identity API.');
        }
        $uuid = \ltisource_eportal\identity::get_or_create_uuid((int) $this->u1->id);
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $row = $generator->create_statement(['actoruuid' => $uuid]);
        $DB->set_field('tool_eportal_xapi_stmt', 'userid', null, ['id' => $row->id]);

        $context = \core\context\user::instance($this->u1->id);
        provider::delete_data_for_user(new approved_contextlist($this->u1, 'tool_eportal_xapi', [$context->id]));
        $this->assertFalse($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $row->id]));
    }

    /**
     * Deleting a Moodle user deletes their staged statements (observer).
     */
    public function test_user_deleted_observer(): void {
        global $DB;
        \core\user::delete_user($this->u2);
        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $this->u2->id]));
        $this->assertSame(2, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $this->u1->id]));
    }
}
