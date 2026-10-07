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
 * Backfill historical MEXCBT study logs for a window, with its own cursor.
 *
 * The live cursor is never touched. An interrupted backfill can be continued with --resume
 * (pass the same --until again).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_eportal_xapi\local\cursor;
use tool_eportal_xapi\local\sync;

[$options, $unrecognised] = cli_get_params(
    ['since' => '', 'until' => '', 'resume' => false, 'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}

$help = <<<HELP
Backfill MEXCBT study logs into the staging table (tool_eportal_xapi).

Options:
  --since=TIME    Start of the window, ISO 8601 (e.g. 2026-04-01T00:00:00.000). Required, inclusive.
  --until=TIME    End of the window, ISO 8601, inclusive. Optional.
  --resume        Continue an interrupted backfill from its saved "more" URL.
  -h, --help      Print this help.

Times without a zone are UTC. The live polling cursor is not changed.

Example:
  php admin/tool/eportal_xapi/cli/backfill.php --since=2026-04-01T00:00:00.000 --until=2026-07-31T23:59:59.999

HELP;

if ($options['help']) {
    echo $help;
    exit(0);
}

$since = trim((string) $options['since']);
$until = trim((string) $options['until']);
if ($since === '' && !$options['resume']) {
    cli_error("--since is required.\n\n" . $help);
}
if ($since !== '' && cursor::parse_time($since) === null) {
    cli_error('--since is not an ISO 8601 time: ' . $since);
}
if ($until !== '' && cursor::parse_time($until) === null) {
    cli_error('--until is not an ISO 8601 time: ' . $until);
}
if ($options['resume'] && $since === '') {
    $existing = cursor::find(cursor::SOURCE_BACKFILL);
    if (!$existing) {
        cli_error('Nothing to resume: no backfill cursor exists.');
    }
    $since = $existing->record->since;
}
// Normalise to the MEXCBT form (ms, UTC, no zone suffix).
$since = cursor::format_time(cursor::parse_time($since));
$until = $until === '' ? null : cursor::format_time(cursor::parse_time($until));

cli_writeln("Backfill since {$since}" . ($until ? " until {$until}" : '') . ($options['resume'] ? ' (resume)' : ''));
$result = (new sync())->run_backfill($since, $until, (bool) $options['resume'], function (\stdClass $r): void {
    cli_writeln("  page {$r->pages}: received {$r->received}, staged {$r->staged}, duplicates {$r->duplicates},"
        . " invalid {$r->invalid}, rejected {$r->rejected}");
});
cli_writeln(\tool_eportal_xapi\task\fetch_mexcbt_statements::summary($result));
if ($result->status !== 'ok') {
    cli_writeln('The backfill stopped; run again with --resume to continue.');
    exit(1);
}
exit(0);
