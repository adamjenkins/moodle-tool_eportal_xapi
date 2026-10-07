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

namespace tool_eportal_xapi\event;

/**
 * Fired when a study-log polling run (live or backfill) finishes.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_completed extends \core\event\base {
    /**
     * Init.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \core\context\system::instance();
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_sync_completed', 'tool_eportal_xapi');
    }

    /**
     * Description (no personal data: counts and status only).
     *
     * @return string
     */
    public function get_description() {
        $o = $this->other;
        return "Study-log sync ({$o['source']}) received {$o['received']} statements, staged {$o['staged']}, " .
            "duplicates {$o['duplicates']}, rejected {$o['rejected']}.";
    }

    /**
     * Mapping for other on restore: nothing to map.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
