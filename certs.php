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
 * Publishes the public key of this plugin's fallback key pair as a JWKS.
 *
 * Used only when mod_mexcbt is not installed; with mod_mexcbt the study-log client assertion
 * is signed with mod_mexcbt's LTI key, published at /mod/mexcbt/certs.php (RELATIONS §5.1).
 * Adapted from mod/lti/certs.php.
 *
 * @package    tool_eportal_xapi
 * @copyright  2019 Stephen Vickers
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
define('NO_MOODLE_COOKIES', true);

require_once(__DIR__ . '/../../../config.php');

@header('Content-Type: application/json; charset=utf-8');

echo json_encode(\tool_eportal_xapi\local\assertion_signer::get_fallback_jwks(), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
