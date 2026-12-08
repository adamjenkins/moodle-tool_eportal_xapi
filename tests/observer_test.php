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

use tool_eportal_xapi\local\identity_bridge;
use tool_eportal_xapi\local\stager;

/**
 * Tests for the user_deleted observer: a deleted user's statements go, whether or not they
 * were linked to the user, and they are never attached to another account later.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(stager::class)]
final class observer_test extends \advanced_testcase {
    /**
     * Common setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        identity_bridge::reset_cache();
    }

    /**
     * A statement for the user's UUID that was never linked to the user (userid null) is deleted
     * with the user, as well as the linked ones.
     */
    public function test_user_deleted_removes_uuid_only_rows(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $uuid = \core\uuid::generate();
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $linked = $generator->create_statement(['actoruuid' => $uuid], (int) $user->id);
        $unlinked = $generator->create_statement(['actoruuid' => $uuid]);
        $other = $generator->create_statement([]);
        $this->assertNull($DB->get_field('tool_eportal_xapi_stmt', 'userid', ['id' => $unlinked->id]));

        \core\user::delete_user($user);

        $this->assertFalse($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $linked->id]));
        $this->assertFalse($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $unlinked->id]));
        $this->assertTrue($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $other->id]));
    }

    /**
     * After a user is deleted, an old statement of theirs fetched again (the overlap re-read) is
     * never attached to a new account that later receives the same UUID.
     */
    public function test_deleted_users_statements_not_relinked(): void {
        global $DB;
        if (!identity_bridge::available()) {
            $this->markTestSkipped('ltisource_eportal is not installed: UUID mapping needs its identity API.');
        }
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        $old = $this->getDataGenerator()->create_user();
        $uuid = \ltisource_eportal\identity::get_or_create_uuid((int) $old->id);
        $statement = self::statement($uuid, time() - HOURSECS);
        (new stager())->stage([$statement]);
        $this->assertEquals($old->id, $DB->get_field('tool_eportal_xapi_stmt', 'userid', ['statementid' => $statement->id]));

        \core\user::delete_user($old);
        // A later cron run (new process): nothing is cached.
        identity_bridge::reset_cache();

        // The same statement period is read again (6 h overlap) after the deletion.
        $again = self::statement($uuid, time() - 1800);
        (new stager())->stage([$again]);

        // A new account receives the same UUID, and the relink runs.
        $new = $this->getDataGenerator()->create_user();
        \ltisource_eportal\identity::assign_uuid((int) $new->id, $uuid, \ltisource_eportal\identity::SOURCE_ROSTER);
        identity_bridge::reset_cache();
        stager::link_unresolved_users();

        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $new->id]));
        $this->assertSame(0, $DB->count_records('tool_eportal_xapi_stmt', ['userid' => $old->id]));
    }

    /**
     * A minimal MEXCBT-shaped statement.
     *
     * @param string $uuid actor UUID
     * @param int $time statement timestamp
     * @return \stdClass
     */
    private static function statement(string $uuid, int $time): \stdClass {
        return json_decode(json_encode([
            'id' => \core\uuid::generate(),
            'actor' => ['objectType' => 'Agent', 'account' => ['homePage' => 'https://portal.example.jp', 'name' => $uuid]],
            'verb' => ['id' => api::VERB_ANSWERED],
            'object' => ['objectType' => 'Activity', 'id' => 'http://cbt.mock.local/tao.rdf#i0001'],
            'timestamp' => gmdate('Y-m-d\TH:i:s', $time) . '.000+00:00',
        ]));
    }
}
