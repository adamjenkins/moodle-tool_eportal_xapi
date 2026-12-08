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

namespace tool_eportal_xapi\local;

use tool_eportal_xapi\event\statements_forwarded;
use tool_eportal_xapi\validator\registry;

/**
 * Forwards pending staged statements to the LRS in batches.
 *
 * Before sending, a statement is normalised for the LRS: actor.account.homePage is trimmed
 * (資料8 has a trailing space, which is not a valid IRI), and "stored" and "authority" are
 * removed because the receiving LRS sets them (xAPI 1.0.3 Data §2.4.8, §2.4.9). The id, actor,
 * verb, object, result, context and timestamp are sent unchanged. Validators run again so a
 * validator added after staging still protects the LRS.
 *
 * Failures: only a statement-level answer counts against a statement (a permanent 4xx on its
 * own PUT marks it failed). A failure of the whole run (network, 429, 5xx, 401/403, or a missing
 * or insecure setting) leaves every statement pending and pauses forwarding instead: 2^(n-1) x
 * BACKOFF_UNIT after the n-th failed run in a row, capped at BACKOFF_CAP, and never shorter than
 * the LRS's Retry-After. The pause is kept in the tool_eportal_xapi_cursor row BACKOFF_SOURCE,
 * whose since column holds the end of the pause (ISO 8601).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forwarder {
    /** @var string Cursor row holding the forwarder's pause after failed runs. */
    public const BACKOFF_SOURCE = 'lrs';

    /** @var int First pause: a little under one scheduled run interval (10 minutes). */
    public const BACKOFF_UNIT = 540;

    /** @var int Longest pause from the doubling (6 hours); Retry-After may ask for up to a day. */
    public const BACKOFF_CAP = 6 * HOURSECS;

    /** @var string Lock resource of the forwarder. */
    public const LOCK_RESOURCE = 'forward';

    /** @var int Default maximum batches per run. */
    public const MAX_BATCHES = 20;

    /** @var lrs_client */
    private lrs_client $client;

    /** @var \tool_eportal_xapi\validator\validator_interface[] */
    private array $validators;

    /**
     * Constructor.
     *
     * @param lrs_client|null $client
     * @param array|null $validators
     */
    public function __construct(?lrs_client $client = null, ?array $validators = null) {
        $this->client = $client ?? new lrs_client();
        $this->validators = $validators ?? registry::get_validators();
    }

    /**
     * Forward pending statements.
     *
     * @param int $maxbatches
     * @param bool $force ignore the pause after failed runs ("run now")
     * @return \stdClass status (ok|disabled|backoff|locked|failed), sent, failed, skipped, conflicts, error
     */
    public function run(int $maxbatches = self::MAX_BATCHES, bool $force = false): \stdClass {
        $result = (object) ['status' => 'ok', 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'conflicts' => 0,
            'error' => null];
        if (!config::enabled() || !config::lrs_enabled()) {
            $result->status = 'disabled';
            return $result;
        }
        if (!$force && self::get_backoff_until() > time()) {
            $result->status = 'backoff';
            return $result;
        }
        $lock = sync::get_lock(self::LOCK_RESOURCE);
        if (!$lock) {
            $result->status = 'locked';
            return $result;
        }
        try {
            $this->forward($maxbatches, $result);
        } finally {
            $lock->release();
        }
        if ($result->sent || $result->failed) {
            statements_forwarded::create([
                'other' => ['sent' => $result->sent, 'failed' => $result->failed],
            ])->trigger();
        }
        return $result;
    }

    /**
     * The batch loop.
     *
     * @param int $maxbatches
     * @param \stdClass $result updated in place
     * @return void
     */
    private function forward(int $maxbatches, \stdClass $result): void {
        global $DB;
        $batchsize = config::forward_batch_size();
        $lastid = 0;
        for ($batch = 0; $batch < $maxbatches; $batch++) {
            $records = $DB->get_records_select(
                'tool_eportal_xapi_stmt',
                'forwardstatus = ? AND id > ?',
                [stager::STATUS_PENDING, $lastid],
                'id ASC',
                '*',
                0,
                $batchsize
            );
            if (!$records) {
                break;
            }
            $lastid = max(array_keys($records));
            $tosend = [];
            $byid = [];
            foreach ($records as $record) {
                $statement = json_decode($record->statement);
                $reason = is_object($statement) ? registry::run($statement, $this->validators) : 'invalid_json';
                if ($reason !== null) {
                    $DB->update_record('tool_eportal_xapi_stmt', (object) ['id' => $record->id,
                        'forwardstatus' => stager::STATUS_SKIPPED, 'lasterror' => $reason]);
                    $result->skipped++;
                    continue;
                }
                $tosend[$record->statementid] = self::normalise($statement);
                $byid[$record->statementid] = $record;
            }
            if (!$tosend) {
                continue;
            }
            try {
                $outcomes = $this->client->send($tosend);
            } catch (http_exception $e) {
                // Nothing was decided about these statements: they stay pending, the run pauses.
                $result->status = 'failed';
                $result->error = $e->getMessage();
                self::record_run_failure($e);
                return;
            }
            $now = time();
            foreach ($outcomes as $statementid => $outcome) {
                $record = $byid[$statementid];
                $update = (object) ['id' => $record->id, 'forwardattempts' => $record->forwardattempts + 1];
                if ($outcome['ok']) {
                    $update->forwardstatus = stager::STATUS_SENT;
                    $update->timeforwarded = $now;
                    $update->lasterror = $outcome['note'];
                    $result->sent++;
                    if ($outcome['note'] !== null) {
                        $result->conflicts++;
                    }
                } else {
                    // The LRS refused this statement itself (a permanent 4xx on its PUT).
                    $update->lasterror = \core_text::substr((string) $outcome['note'], 0, 1000);
                    $update->forwardstatus = stager::STATUS_FAILED;
                    $result->failed++;
                }
                $DB->update_record('tool_eportal_xapi_stmt', $update);
            }
        }
        self::clear_backoff();
    }

    /**
     * Time before which a scheduled run must not contact the LRS (0 = no pause).
     *
     * @return int
     */
    public static function get_backoff_until(): int {
        $row = cursor::find(self::BACKOFF_SOURCE);
        if (!$row || (int) $row->record->failcount <= 0) {
            return 0;
        }
        $until = cursor::parse_time((string) $row->record->since);
        return $until === null ? 0 : (int) $until;
    }

    /**
     * The last run failure, for the monitoring page.
     *
     * @return string|null
     */
    public static function get_last_run_error(): ?string {
        $row = cursor::find(self::BACKOFF_SOURCE);
        return $row && (int) $row->record->failcount > 0 ? $row->record->lasterror : null;
    }

    /**
     * Record a failed run and set the pause.
     *
     * @param http_exception $e
     * @return void
     */
    private static function record_run_failure(http_exception $e): void {
        $row = cursor::load(self::BACKOFF_SOURCE, cursor::format_time(0));
        $row->mark_failure($e->httpstatus, $e->getMessage());
        $fails = (int) $row->record->failcount;
        $delay = (int) min(self::BACKOFF_CAP, (2 ** min($fails - 1, 16)) * self::BACKOFF_UNIT);
        if ($e->retryafter !== null) {
            $delay = max($delay, min($e->retryafter, DAYSECS));
        }
        $row->record->since = cursor::format_time(time() + $delay);
        $row->save();
    }

    /**
     * Forget the pause after a run that reached the LRS.
     *
     * @return void
     */
    private static function clear_backoff(): void {
        $row = cursor::find(self::BACKOFF_SOURCE);
        if ($row && (int) $row->record->failcount > 0) {
            $row->record->since = cursor::format_time(0);
            $row->mark_success();
        }
    }

    /**
     * Normalise a statement for the LRS (see the class comment).
     *
     * @param \stdClass $statement
     * @return \stdClass
     */
    public static function normalise(\stdClass $statement): \stdClass {
        if (isset($statement->actor->account->homePage) && is_string($statement->actor->account->homePage)) {
            $statement->actor->account->homePage = trim($statement->actor->account->homePage);
        }
        unset($statement->stored, $statement->authority);
        return $statement;
    }

    /**
     * Put failed statements back in the queue (admin "retry failed").
     *
     * @return int rows reset
     */
    public static function retry_failed(): int {
        global $DB;
        $count = $DB->count_records('tool_eportal_xapi_stmt', ['forwardstatus' => stager::STATUS_FAILED]);
        $DB->execute(
            'UPDATE {tool_eportal_xapi_stmt} SET forwardstatus = ?, forwardattempts = 0 WHERE forwardstatus = ?',
            [stager::STATUS_PENDING, stager::STATUS_FAILED]
        );
        return $count;
    }
}
