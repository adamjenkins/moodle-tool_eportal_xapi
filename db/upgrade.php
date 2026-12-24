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

/**
 * Upgrade steps for tool_eportal_xapi.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_tool_eportal_xapi_upgrade($oldversion) {
    if ($oldversion < 2026122400) {
        // The LRS password and client secret are now stored encrypted (\core\encryption).
        // Encrypt values saved in plain text by earlier versions. Re-runnable: a value already
        // encrypted is left alone.
        foreach (['lrs_password', 'lrs_clientsecret'] as $name) {
            $value = get_config('tool_eportal_xapi', $name);
            if (is_string($value) && $value !== '' && !\tool_eportal_xapi\local\config::is_encrypted($value)) {
                set_config($name, \core\encryption::encrypt($value), 'tool_eportal_xapi');
            }
        }
        upgrade_plugin_savepoint(true, 2026122400, 'tool', 'eportal_xapi');
    }

    return true;
}
