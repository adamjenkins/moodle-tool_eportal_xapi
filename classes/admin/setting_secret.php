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

namespace tool_eportal_xapi\admin;

/**
 * An optional secret (LRS password, LRS client secret), stored encrypted with \core\encryption.
 *
 * Core's encrypted password setting counts as "new" until it is saved, and its "Click to enter
 * text" field is not submitted unless it is opened, so an unset secret would hold up the upgrade
 * settings page for ever. Most sites use only one of the two LRS auth types, so an unset secret
 * simply reads as empty here. Read the value with config::get_secret(), which decrypts it.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_secret extends \core_admin\setting\setting\encryptedpassword {
    /**
     * Returns the stored (encrypted) value, or '' when none was ever saved.
     *
     * @return string
     */
    public function get_setting() {
        return parent::get_setting() ?? '';
    }
}
