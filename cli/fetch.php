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
 * Run one study-log fetch, LRS forward or metadata fetch from the command line.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_eportal_xapi\local\forwarder;
use tool_eportal_xapi\local\metainfo;
use tool_eportal_xapi\local\sync;
use tool_eportal_xapi\task\fetch_mexcbt_statements;
use tool_eportal_xapi\task\forward_to_lrs;

[$options, $unrecognised] = cli_get_params(
    ['force' => false, 'forward' => false, 'metainfo' => '', 'help' => false],
    ['h' => 'help', 'f' => 'force']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}

if ($options['help']) {
    echo <<<HELP
Run the MEXCBT study-log sync once (tool_eportal_xapi).

Options:
  -f, --force          Ignore the pause after errors (for the fetch, and for the forward).
  --forward            Also forward pending statements to the LRS afterwards.
  --metainfo=ID        Only fetch the question metadata (getMetaInfo) for this delivery_id.
  -h, --help           Print this help.

The plugin must be enabled in its settings.

HELP;
    exit(0);
}

if ($options['metainfo'] !== '') {
    try {
        $status = (new metainfo())->fetch_one((string) $options['metainfo']);
        cli_writeln("getMetaInfo HTTP {$status}" . ($status === 406 ? ' (metadata not public)' : ''));
        exit(0);
    } catch (\moodle_exception $e) {
        cli_error($e->getMessage());
    }
}

$result = (new sync())->run_live((bool) $options['force']);
cli_writeln(fetch_mexcbt_statements::summary($result));
if ($options['forward']) {
    cli_writeln(forward_to_lrs::summary((new forwarder())->run(forwarder::MAX_BATCHES, (bool) $options['force'])));
}
exit($result->status === 'failed' ? 1 : 0);
