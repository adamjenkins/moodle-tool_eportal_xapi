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
 * Study-log sync monitoring page: last sync, counts, failures, "run now".
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_eportal_xapi\local\assertion_signer;
use tool_eportal_xapi\local\config;
use tool_eportal_xapi\local\cursor;
use tool_eportal_xapi\local\forwarder;
use tool_eportal_xapi\local\stager;
use tool_eportal_xapi\task\run_now;

admin_externalpage_setup('tool_eportal_xapi_monitor');

$context = \core\context\system::instance();
$pageurl = new moodle_url('/admin/tool/eportal_xapi/index.php');
$canmanage = has_capability('tool/eportal_xapi:manage', $context);

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    require_capability('tool/eportal_xapi:manage', $context);
    switch ($action) {
        case 'runfetch':
            run_now::queue('fetch');
            $message = get_string('runqueued', 'tool_eportal_xapi');
            break;
        case 'runforward':
            run_now::queue('forward');
            $message = get_string('runqueued', 'tool_eportal_xapi');
            break;
        case 'retryfailed':
            $message = get_string('retryfaileddone', 'tool_eportal_xapi', forwarder::retry_failed());
            break;
        default:
            throw new moodle_exception('invalidaction', 'tool_eportal_xapi');
    }
    redirect($pageurl, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$status = \tool_eportal_xapi\api::get_sync_status();
$live = cursor::find(cursor::SOURCE_LIVE);
$backfill = cursor::find(cursor::SOURCE_BACKFILL);
$signer = new assertion_signer();

$counts = [];
foreach (
    [
    stager::STATUS_PENDING => 'status_pending',
    stager::STATUS_SENT => 'status_sent',
    stager::STATUS_FAILED => 'status_failed',
    stager::STATUS_SKIPPED => 'status_skipped',
    ] as $code => $key
) {
    $counts[] = [
        'label' => get_string($key, 'tool_eportal_xapi'),
        'count' => $DB->count_records('tool_eportal_xapi_stmt', ['forwardstatus' => $code]),
    ];
}

// Reasons for failed and skipped statements: a sortable table (Reason, Count), the 50 most
// frequent reasons. Columns are sorted the core flexible_table way (user preference).
$reasons = new \core_table\flexible_table('tool_eportal_xapi_reasons');
$reasons->define_columns(['reason', 'cnt']);
$reasons->define_headers([get_string('reason', 'tool_eportal_xapi'), get_string('count', 'tool_eportal_xapi')]);
$reasons->define_baseurl($pageurl);
$reasons->sortable(true, 'cnt', SORT_DESC);
$reasons->set_attribute('class', 'generaltable table-sm');
$reasons->setup();
$reasonsql = $DB->sql_compare_text('lasterror', 255);
$sort = $reasons->get_sql_sort() ?: 'cnt DESC';
$errorrows = $DB->get_records_sql(
    "SELECT $reasonsql AS reason, COUNT(1) AS cnt
       FROM {tool_eportal_xapi_stmt}
      WHERE forwardstatus IN (:failed, :skipped) AND lasterror IS NOT NULL
   GROUP BY $reasonsql
   ORDER BY $sort",
    ['failed' => stager::STATUS_FAILED, 'skipped' => stager::STATUS_SKIPPED],
    0,
    50
);

$backoffuntil = $live ? $live->get_backoff_until() : 0;
$lrsbackoffuntil = forwarder::get_backoff_until();
$data = [
    'enabled' => config::enabled(),
    'lrsenabled' => config::lrs_enabled(),
    'configured' => config::get_token_url() !== '' && trim((string) config::get('mexcbt_studylogurl', '')) !== '',
    'keyfrommexcbt' => $signer->get_source() === assertion_signer::SOURCE_MEXCBT,
    'jwksurl' => (new moodle_url('/admin/tool/eportal_xapi/certs.php'))->out(false),
    'issuer' => $signer->get_issuer(),
    'portalid' => config::get_portal_id(),
    'hasrun' => $status->lastrun > 0,
    'lastrun' => $status->lastrun ? userdate($status->lastrun) : '',
    'laststatus' => $status->laststatus,
    'lasterror' => $status->lasterror,
    'failcount' => $live ? (int) $live->record->failcount : 0,
    'since' => $live ? $live->record->since : config::initial_since(),
    'morepending' => $live && !empty($live->record->moreurl),
    'backoff' => $backoffuntil > time(),
    'backoffuntil' => $backoffuntil > time() ? userdate($backoffuntil) : '',
    'backfillrunning' => $backfill !== null,
    'total' => $status->total,
    'unlinked' => $DB->count_records_select('tool_eportal_xapi_stmt', 'userid IS NULL'),
    'counts' => $counts,
    'haserrors' => !empty($errorrows),
    'errorstable' => '',
    'lrsbackoff' => $lrsbackoffuntil > time(),
    'lrsbackoffuntil' => $lrsbackoffuntil > time() ? userdate($lrsbackoffuntil) : '',
    'lrslasterror' => forwarder::get_last_run_error(),
    'metafetched' => $DB->count_records('tool_eportal_xapi_meta', ['httpstatus' => 200]),
    'metanotpublic' => $DB->count_records('tool_eportal_xapi_meta', ['httpstatus' => 406]),
    'metafailed' => $DB->count_records_select('tool_eportal_xapi_meta', 'httpstatus NOT IN (200, 406)'),
    'canmanage' => $canmanage,
    'actionurl' => $pageurl->out(false),
    'sesskey' => sesskey(),
    'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'tool_eportal_xapi']))->out(false),
    'cansettings' => has_capability('moodle/site:config', $context),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('monitor', 'tool_eportal_xapi'));
if ($errorrows) {
    // Capture from the first row: flexible_table prints each row as it is added.
    ob_start();
    foreach ($errorrows as $row) {
        $reasons->add_data([html_writer::tag('code', s($row->reason)), (int) $row->cnt]);
    }
    $reasons->finish_output();
    $data['errorstable'] = ob_get_clean();
}
echo $OUTPUT->render_from_template('tool_eportal_xapi/monitor', $data);
echo $OUTPUT->footer();
