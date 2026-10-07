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
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forwarder {
    /** @var int Attempts after which a statement is marked failed. */
    public const MAX_ATTEMPTS = 10;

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
     * @return \stdClass status (ok|disabled|failed), sent, failed, skipped, conflicts, error
     */
    public function run(int $maxbatches = self::MAX_BATCHES): \stdClass {
        global $DB;
        $result = (object) ['status' => 'ok', 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'conflicts' => 0,
            'error' => null];
        if (!config::enabled() || !config::lrs_enabled()) {
            $result->status = 'disabled';
            return $result;
        }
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
                $this->record_attempt($byid, $e->getMessage());
                $result->status = 'failed';
                $result->error = $e->getMessage();
                break;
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
                    $update->lasterror = \core_text::substr((string) $outcome['note'], 0, 1000);
                    if ($outcome['permanent'] || $update->forwardattempts >= self::MAX_ATTEMPTS) {
                        $update->forwardstatus = stager::STATUS_FAILED;
                        $result->failed++;
                    }
                }
                $DB->update_record('tool_eportal_xapi_stmt', $update);
            }
        }
        if ($result->sent || $result->failed) {
            statements_forwarded::create([
                'other' => ['sent' => $result->sent, 'failed' => $result->failed],
            ])->trigger();
        }
        return $result;
    }

    /**
     * Count an attempt on every statement of a batch that could not be decided.
     *
     * @param \stdClass[] $records keyed by statement id
     * @param string $error
     * @return void
     */
    private function record_attempt(array $records, string $error): void {
        global $DB;
        foreach ($records as $record) {
            $update = (object) [
                'id' => $record->id,
                'forwardattempts' => $record->forwardattempts + 1,
                'lasterror' => \core_text::substr($error, 0, 1000),
            ];
            if ($update->forwardattempts >= self::MAX_ATTEMPTS) {
                $update->forwardstatus = stager::STATUS_FAILED;
            }
            $DB->update_record('tool_eportal_xapi_stmt', $update);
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
