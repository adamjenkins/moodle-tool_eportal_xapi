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
use tool_eportal_xapi\local\released_uuids;

/**
 * Event observers.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A deleted user's staged statements are deleted too (privacy by default; the learners
     * are children). Statements already forwarded to the LRS are the LRS's to delete.
     *
     * Rows are found by userid and by the user's UUID, so statements staged before the UUID was
     * linked to the user (userid null) go too. The UUID is read from ltisource_eportal, which is
     * why this observer runs before ltisource_eportal's (priority in db/events.php), and also
     * from the user's own linked rows. Each UUID is then remembered as released, so later
     * fetches of the same period do not stage the statements again and they are never linked to
     * another account (released_uuids).
     *
     * @param \core\event\user_deleted $event
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int) $event->objectid;
        $uuids = $DB->get_fieldset_select(
            'tool_eportal_xapi_stmt',
            'DISTINCT actoruuid',
            "userid = :userid AND actoruuid <> ''",
            ['userid' => $userid]
        );
        $uuid = identity_bridge::get_uuid($userid);
        if ($uuid !== null && trim($uuid) !== '') {
            $uuids[] = strtolower(trim($uuid));
        }
        $DB->delete_records('tool_eportal_xapi_stmt', ['userid' => $userid]);
        foreach (array_unique($uuids) as $actoruuid) {
            $DB->delete_records('tool_eportal_xapi_stmt', ['actoruuid' => $actoruuid]);
            released_uuids::release($actoruuid);
            identity_bridge::forget($actoruuid);
        }
    }
}
