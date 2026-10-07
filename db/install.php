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

/**
 * Install steps: fallback key pair and the first since value.
 *
 * The key generation is adapted from mod_lti_verify_private_key() in
 * mod/lti/upgradelib.php (via \tool_eportal_xapi\local\assertion_signer::ensure_fallback_key()).
 *
 * @package    tool_eportal_xapi
 * @copyright  2019 Damyon Wiese
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs once when the plugin is installed.
 *
 * @return bool
 */
function xmldb_tool_eportal_xapi_install(): bool {
    // The fallback key pair, used only when mod_mexcbt is not installed
    // (dev-docs/gakushu-e-portal/RELATIONS.md §5.1).
    \tool_eportal_xapi\local\assertion_signer::ensure_fallback_key();

    // First since value: 30 days before install (RELATIONS §5.1 "initialsince").
    if (!get_config('tool_eportal_xapi', 'initialsince')) {
        set_config(
            'initialsince',
            \tool_eportal_xapi\local\cursor::format_time(time() - 30 * DAYSECS),
            'tool_eportal_xapi'
        );
    }
    return true;
}
