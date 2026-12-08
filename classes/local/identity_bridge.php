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
 * Soft bridge to ltisource_eportal's identity API (an optional dependency: every call works,
 * and returns nothing, when ltisource_eportal is not installed).
 *
 * Without ltisource_eportal no UUID can be mapped to a Moodle user: staged rows keep
 * userid = null and are matched later if the plugin is installed.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class identity_bridge {
    /** @var array<string, int|null> UUID → userid cache for the current process. */
    private static array $cache = [];

    /**
     * Whether the identity API is installed.
     *
     * @return bool
     */
    public static function available(): bool {
        return \core\plugin_manager::instance()->get_plugin_info('ltisource_eportal') !== null
            && class_exists('\ltisource_eportal\identity');
    }

    /**
     * Moodle user id for a UUID.
     *
     * @param string $uuid
     * @return int|null
     */
    public static function find_userid(string $uuid): ?int {
        $uuid = strtolower(trim($uuid));
        if ($uuid === '' || !self::available()) {
            return null;
        }
        if (!array_key_exists($uuid, self::$cache)) {
            self::$cache[$uuid] = \ltisource_eportal\identity::find_userid_by_uuid($uuid);
        }
        return self::$cache[$uuid];
    }

    /**
     * The UUID of a Moodle user.
     *
     * @param int $userid
     * @return string|null
     */
    public static function get_uuid(int $userid): ?string {
        if (!self::available()) {
            return null;
        }
        return \ltisource_eportal\identity::get_uuid($userid);
    }

    /**
     * Drop one UUID from the cache (its mapping was removed in this process).
     *
     * @param string $uuid
     * @return void
     */
    public static function forget(string $uuid): void {
        unset(self::$cache[strtolower(trim($uuid))]);
    }

    /**
     * Clear the cache (tests).
     *
     * @return void
     */
    public static function reset_cache(): void {
        self::$cache = [];
    }
}
