<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_eportal_xapi\local;

/**
 * UUIDs released by deleted users.
 *
 * When a Moodle user is deleted, their statements are deleted and their UUID is remembered here
 * with the time of deletion. Afterwards:
 * - a statement for that UUID with a timestamp up to the deletion time (the 6-hour overlap
 *   re-read, or a late conversion by MEXCBT) is not staged again;
 * - stager::link_unresolved_users() never attaches statements of that UUID to a user, so a
 *   deleted learner's activity cannot end up on another account that later gets the same UUID.
 *
 * Storage: rows of tool_eportal_xapi_cursor whose source is PREFIX + the first 18 hex digits
 * of sha1(UUID), with lastrun = the deletion time. Only a hash is kept, not the UUID.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class released_uuids {
    /** @var string Prefix of the cursor source column for a released UUID. */
    public const PREFIX = 'r:';

    /**
     * The cursor source key for a UUID (20 characters, the column's length).
     *
     * @param string $uuid
     * @return string
     */
    public static function key(string $uuid): string {
        return self::PREFIX . substr(sha1(strtolower(trim($uuid))), 0, 18);
    }

    /**
     * Remember that a UUID was released now.
     *
     * @param string $uuid
     * @return void
     */
    public static function release(string $uuid): void {
        global $DB;
        if (trim($uuid) === '') {
            return;
        }
        $key = self::key($uuid);
        $now = time();
        $existing = $DB->get_record('tool_eportal_xapi_cursor', ['source' => $key]);
        if ($existing) {
            $DB->set_field('tool_eportal_xapi_cursor', 'lastrun', $now, ['id' => $existing->id]);
            return;
        }
        $DB->insert_record('tool_eportal_xapi_cursor', (object) [
            'source' => $key,
            'since' => cursor::format_time($now),
            'moreurl' => null,
            'lastrun' => $now,
            'laststatus' => 0,
            'lasterror' => null,
            'failcount' => 0,
        ]);
    }

    /**
     * Release times for a list of UUIDs.
     *
     * @param string[] $uuids
     * @return array<string, int> lower-case UUID => time released, only for released ones
     */
    public static function released_at(array $uuids): array {
        global $DB;
        $bykey = [];
        foreach ($uuids as $uuid) {
            $uuid = strtolower(trim((string) $uuid));
            if ($uuid !== '') {
                $bykey[self::key($uuid)] = $uuid;
            }
        }
        $out = [];
        foreach (array_chunk(array_keys($bykey), 500) as $chunk) {
            $rows = $DB->get_records_list('tool_eportal_xapi_cursor', 'source', $chunk, '', 'source, lastrun');
            foreach ($rows as $row) {
                $out[$bykey[$row->source]] = (int) $row->lastrun;
            }
        }
        return $out;
    }
}
