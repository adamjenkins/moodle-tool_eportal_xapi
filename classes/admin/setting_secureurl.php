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

use tool_eportal_xapi\local\config;

/**
 * A URL setting that must be https (http is accepted for localhost only, for the test mocks).
 *
 * Tokens, the signed client assertion and the LRS credentials are sent to these URLs. The same
 * rule is enforced again when a URL is used (config::require_secure_url()), so a value set
 * in config.php or from the command line cannot bypass it.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_secureurl extends \admin_setting_configtext {
    /**
     * Validate: the parent's type check, then https.
     *
     * @param string $data
     * @return bool|string true, or the error message
     */
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }
        if (trim((string) $data) === '' || config::is_secure_url((string) $data)) {
            return true;
        }
        return get_string('error_insecureurlsetting', 'tool_eportal_xapi');
    }
}
