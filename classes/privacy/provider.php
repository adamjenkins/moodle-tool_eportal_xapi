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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_eportal_xapi\local\identity_bridge;
use tool_eportal_xapi\local\released_uuids;

/**
 * Privacy provider: MEXCBT study-log statements are personal data.
 *
 * Statements are stored per user and exported in the user context. A user's statements are
 * found by userid and, when ltisource_eportal is installed, also by the user's UUID
 * (actoruuid), so statements staged before the UUID was linked are covered too.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the stored and transmitted data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $fields = [];
        foreach (
            [
                'statementid', 'actoruuid', 'actorhomepage', 'userid', 'verb', 'objectid', 'deliveryid', 'parentid',
                'success', 'completion', 'scoreraw', 'scoremax', 'scorescaled', 'response', 'timestamp', 'timestampraw',
                'stored', 'statement', 'timefetched', 'forwardstatus', 'timeforwarded', 'lasterror',
            ] as $field
        ) {
            $fields[$field] = 'privacy:metadata:tool_eportal_xapi_stmt:' . $field;
        }
        $collection->add_database_table('tool_eportal_xapi_stmt', $fields, 'privacy:metadata:tool_eportal_xapi_stmt');

        // A user erased or deleted leaves a one-way hash of their UUID and the time of deletion in
        // the cursor table (local\released_uuids), linked to no user, so the same statements are
        // not stored and linked again when they are fetched again.
        $collection->add_database_table('tool_eportal_xapi_cursor', [
            'source' => 'privacy:metadata:tool_eportal_xapi_cursor:source',
            'lastrun' => 'privacy:metadata:tool_eportal_xapi_cursor:lastrun',
        ], 'privacy:metadata:tool_eportal_xapi_cursor');

        $collection->add_external_location_link('mexcbt_studylog', [
            'actoruuid' => 'privacy:metadata:mexcbt_studylog:actoruuid',
            'statement' => 'privacy:metadata:mexcbt_studylog:statement',
        ], 'privacy:metadata:mexcbt_studylog');

        $collection->add_external_location_link('lrs', [
            'actoruuid' => 'privacy:metadata:lrs:actoruuid',
            'verb' => 'privacy:metadata:lrs:verb',
            'object' => 'privacy:metadata:lrs:object',
            'result' => 'privacy:metadata:lrs:result',
            'context' => 'privacy:metadata:lrs:context',
            'timestamp' => 'privacy:metadata:lrs:timestamp',
        ], 'privacy:metadata:lrs');

        return $collection;
    }

    /**
     * The user's own user context, when they have staged statements.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::has_data($userid)) {
            $contextlist->add_user_context($userid);
        }
        return $contextlist;
    }

    /**
     * Users with data in a user context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \core\context\user) {
            return;
        }
        if (self::has_data((int) $context->instanceid)) {
            $userlist->add_user((int) $context->instanceid);
        }
    }

    /**
     * Export the user's statements.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \core\context\user || (int) $context->instanceid !== $userid) {
                continue;
            }
            [$select, $params] = self::user_select($userid);
            $rows = $DB->get_records_select('tool_eportal_xapi_stmt', $select, $params, 'timestamp ASC, id ASC');
            if (!$rows) {
                continue;
            }
            $statements = [];
            foreach ($rows as $row) {
                $statements[] = (object) [
                    'statementid' => $row->statementid,
                    'actoruuid' => $row->actoruuid,
                    'verb' => $row->verb,
                    'objectid' => $row->objectid,
                    'deliveryid' => $row->deliveryid,
                    'success' => $row->success === null ? null : transform::yesno($row->success),
                    'completion' => $row->completion === null ? null : transform::yesno($row->completion),
                    'scoreraw' => $row->scoreraw,
                    'scoremax' => $row->scoremax,
                    'scorescaled' => $row->scorescaled,
                    'response' => $row->response,
                    'timestamp' => transform::datetime($row->timestamp),
                    'forwardedtolrs' => (int) $row->forwardstatus === 1 ? transform::yesno(1) : transform::yesno(0),
                    'statement' => json_decode($row->statement),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path', 'tool_eportal_xapi')],
                (object) ['statements' => $statements]
            );
        }
    }

    /**
     * Delete everything in a context (only user contexts hold data).
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \core\context\user) {
            self::delete_user((int) $context->instanceid);
        }
    }

    /**
     * Delete one user's data.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \core\context\user && (int) $context->instanceid === $userid) {
                self::delete_user($userid);
            }
        }
    }

    /**
     * Delete several users' data in one context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \core\context\user) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            if ((int) $userid === (int) $context->instanceid) {
                self::delete_user((int) $userid);
            }
        }
    }

    /**
     * SQL selecting a user's rows: by userid, and by UUID when it is known.
     *
     * @param int $userid
     * @return array{0: string, 1: array}
     */
    private static function user_select(int $userid): array {
        $uuid = identity_bridge::get_uuid($userid);
        if ($uuid !== null && $uuid !== '') {
            return ['userid = :userid OR actoruuid = :uuid', ['userid' => $userid, 'uuid' => strtolower($uuid)]];
        }
        return ['userid = :userid', ['userid' => $userid]];
    }

    /**
     * Whether the user has any staged statements.
     *
     * @param int $userid
     * @return bool
     */
    private static function has_data(int $userid): bool {
        global $DB;
        [$select, $params] = self::user_select($userid);
        return $DB->record_exists_select('tool_eportal_xapi_stmt', $select, $params);
    }

    /**
     * Delete a user's rows by userid and by UUID, and remember each UUID as released.
     *
     * Without the release, the next fetch's overlap re-read (sync::OVERLAP) or a backfill would
     * stage the erased statements again and link them back to the user. As with the user_deleted
     * observer, only statements dated up to the erasure are dropped later; new activity of a
     * user who still exists is staged as usual.
     *
     * @param int $userid
     * @return void
     */
    private static function delete_user(int $userid): void {
        global $DB;
        [$select, $params] = self::user_select($userid);
        $uuids = $DB->get_fieldset_select(
            'tool_eportal_xapi_stmt',
            'DISTINCT actoruuid',
            "({$select}) AND actoruuid <> ''",
            $params
        );
        $uuid = identity_bridge::get_uuid($userid);
        if ($uuid !== null && trim($uuid) !== '') {
            $uuids[] = strtolower(trim($uuid));
        }
        $DB->delete_records_select('tool_eportal_xapi_stmt', $select, $params);
        foreach (array_unique($uuids) as $actoruuid) {
            released_uuids::release($actoruuid);
        }
    }
}
