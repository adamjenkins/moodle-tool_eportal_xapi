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

use tool_eportal_xapi\local\config;
use tool_eportal_xapi\local\stager;

/**
 * Deletes staged statements older than the retention period (daily at 03:45, db/tasks.php).
 *
 * Age is measured from when the statement was fetched (timefetched, set by this site), not
 * from the statement's own timestamp, which comes from upstream: a statement dated in the
 * future would otherwise never be purged. Pending statements are kept until they are
 * forwarded, failed or skipped, so a long LRS outage never loses data silently. If LRS
 * forwarding is switched off while statements are pending, they stay pending (and are kept)
 * until it is switched on again.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_staging extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_purge_staging', 'tool_eportal_xapi');
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute() {
        global $DB;
        $days = (int) config::get('retentiondays', 400);
        if ($days <= 0) {
            mtrace('tool_eportal_xapi purge: retention is off (keep everything).');
            return;
        }
        $cutoff = time() - $days * DAYSECS;
        $select = 'timefetched < :cutoff AND forwardstatus <> :pending';
        $params = ['cutoff' => $cutoff, 'pending' => stager::STATUS_PENDING];
        $count = $DB->count_records_select('tool_eportal_xapi_stmt', $select, $params);
        $DB->delete_records_select('tool_eportal_xapi_stmt', $select, $params);
        mtrace("tool_eportal_xapi purge: deleted {$count} statements older than {$days} days.");
    }
}
