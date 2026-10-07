// This file is part of eportal-fixtures.
//
// eportal-fixtures is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// eportal-fixtures is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with eportal-fixtures.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Uninstall steps.
 *
 * Core drops the three tables, the plugin config (including the fallback private key),
 * the scheduled and adhoc tasks and the capabilities. Nothing else is stored outside them:
 * the plugin sets no user preferences and owns no files.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs before the plugin's tables and config are removed.
 *
 * @return bool
 */
function xmldb_tool_eportal_xapi_uninstall(): bool {
    // Remove the private key explicitly first, so it never outlives a failed uninstall.
    unset_config('privatekey', 'tool_eportal_xapi');
    unset_config('kid', 'tool_eportal_xapi');
    return true;
}
