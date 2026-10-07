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

namespace tool_eportal_xapi\validator;

/**
 * A statement validator (RELATIONS §5.4: the hook for future MEXT xAPI profiles).
 *
 * Validators run when a statement is staged and again before it is forwarded. A statement
 * that fails any validator is staged with forwardstatus = 3 (skipped) and never forwarded.
 *
 * Validators are listed by short name in the "validators" setting; a short name maps to
 * \tool_eportal_xapi\validator\<name>. Another plugin may supply one by giving its fully
 * qualified class name instead.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface validator_interface {
    /**
     * Validate one decoded xAPI statement.
     *
     * @param \stdClass $statement the statement (json_decode without assoc)
     * @return string|null null when the statement is acceptable, otherwise a short reason
     */
    public function validate(\stdClass $statement): ?string;
}
