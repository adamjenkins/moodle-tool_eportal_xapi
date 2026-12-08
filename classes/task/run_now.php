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

use tool_eportal_xapi\local\forwarder;
use tool_eportal_xapi\local\sync;

/**
 * "Run now" from the monitoring page: one fetch and/or one forward run, both ignoring the pause
 * after errors. A run already in progress (scheduled task or CLI) holds the lock, and this one
 * then reports "locked" and does nothing.
 *
 * Custom data: {what: 'fetch' | 'forward' | 'all'}.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_now extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_run_now', 'tool_eportal_xapi');
    }

    /**
     * Queue one (an identical queued task is reused).
     *
     * @param string $what fetch | forward | all
     * @return void
     */
    public static function queue(string $what = 'all'): void {
        $task = new self();
        $task->set_custom_data(['what' => in_array($what, ['fetch', 'forward', 'all'], true) ? $what : 'all']);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        $data = (array) $this->get_custom_data();
        $what = $data['what'] ?? 'all';
        if ($what === 'fetch' || $what === 'all') {
            mtrace(fetch_mexcbt_statements::summary((new sync())->run_live(true)));
        }
        if ($what === 'forward' || $what === 'all') {
            mtrace(forward_to_lrs::summary((new forwarder())->run(forwarder::MAX_BATCHES, true)));
        }
    }
}
