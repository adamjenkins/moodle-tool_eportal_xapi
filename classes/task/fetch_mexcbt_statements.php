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

namespace tool_eportal_xapi\task;

use tool_eportal_xapi\local\sync;

/**
 * Polls the MEXCBT study-log API (RELATIONS §5.5, every 30 minutes).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fetch_mexcbt_statements extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_fetch_mexcbt_statements', 'tool_eportal_xapi');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        $result = (new sync())->run_live();
        mtrace(self::summary($result));
    }

    /**
     * One-line log summary of a sync result (counts only, no statement content).
     *
     * @param \stdClass $result
     * @return string
     */
    public static function summary(\stdClass $result): string {
        return "tool_eportal_xapi fetch: status={$result->status} pages={$result->pages} received={$result->received}"
            . " staged={$result->staged} duplicates={$result->duplicates} invalid={$result->invalid}"
            . " rejected={$result->rejected} linked={$result->linked} http={$result->httpstatus}"
            . ($result->error ? ' error=' . $result->error : '');
    }
}
