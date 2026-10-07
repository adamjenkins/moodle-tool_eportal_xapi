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
 * Builds the validator chain from the "validators" setting.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /**
     * Validators named in the setting (unknown names are skipped with a debugging message).
     *
     * actor_uuid is always included: UUID-only actors are a MUST for this suite, so turning it
     * off by editing the setting is not possible.
     *
     * @param string[]|null $names null = the setting
     * @return validator_interface[]
     */
    public static function get_validators(?array $names = null): array {
        $names = $names ?? \tool_eportal_xapi\local\config::validator_names();
        if (!in_array('actor_uuid', $names, true)) {
            array_unshift($names, 'actor_uuid');
        }
        $validators = [];
        foreach ($names as $name) {
            $class = str_contains($name, '\\') ? $name : '\\tool_eportal_xapi\\validator\\' . clean_param($name, PARAM_ALPHANUMEXT);
            if (!class_exists($class) || !is_subclass_of($class, validator_interface::class)) {
                debugging('tool_eportal_xapi: unknown statement validator ' . s($name), DEBUG_DEVELOPER);
                continue;
            }
            $validators[$class] = new $class();
        }
        return array_values($validators);
    }

    /**
     * Run a chain; the first failure wins.
     *
     * @param \stdClass $statement
     * @param validator_interface[] $validators
     * @return string|null
     */
    public static function run(\stdClass $statement, array $validators): ?string {
        foreach ($validators as $validator) {
            $reason = $validator->validate($statement);
            if ($reason !== null) {
                return $reason;
            }
        }
        return null;
    }
}
