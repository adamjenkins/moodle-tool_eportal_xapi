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

namespace tool_eportal_xapi\local;

use tool_eportal_xapi\validator\actor_uuid;
use tool_eportal_xapi\validator\registry;

/**
 * Parses statements and stores them in tool_eportal_xapi_stmt, de-duplicated by statement id.
 *
 * Each row keeps the columns reports need (actor UUID, verb, object, deliveryId, parent, result,
 * timestamp) beside the statement JSON. The unique index on statementid gives insert-or-ignore
 * semantics: a statement already staged is counted as a duplicate. A statement of a deleted user
 * (see released_uuids) dated up to the deletion is not staged again.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stager {
    /** @var string MEXCBT deliveryId context extension (V6 資料8, p.147-155). */
    public const EXT_DELIVERYID = 'https://mexcbt.mext.go.jp/deliveryId';

    /** @var int Forward status: waiting for the LRS forwarder. */
    public const STATUS_PENDING = 0;

    /** @var int Forward status: accepted by the LRS. */
    public const STATUS_SENT = 1;

    /** @var int Forward status: the LRS refused it or retries ran out. */
    public const STATUS_FAILED = 2;

    /** @var int Forward status: never forwarded (LRS off, or a validator rejected it). */
    public const STATUS_SKIPPED = 3;

    /** @var string The only source in 0.1.0. */
    public const SOURCE_MEXCBT = 'mexcbt';

    /** @var \tool_eportal_xapi\validator\validator_interface[] */
    private array $validators;

    /**
     * Constructor.
     *
     * @param array|null $validators null = from the "validators" setting
     */
    public function __construct(?array $validators = null) {
        $this->validators = $validators ?? registry::get_validators();
    }

    /**
     * Stage a list of decoded statements.
     *
     * @param \stdClass[] $statements
     * @param string $source
     * @param int|null $forceuserid set userid directly (test generator); null = resolve from the UUID
     * @return \stdClass counts: received, staged, duplicates, invalid, rejected, released (statements
     *     of deleted users, dropped); plus maxtime (float|null)
     */
    public function stage(array $statements, string $source = self::SOURCE_MEXCBT, ?int $forceuserid = null): \stdClass {
        global $DB;
        $result = (object) ['received' => count($statements), 'staged' => 0, 'duplicates' => 0, 'invalid' => 0,
            'rejected' => 0, 'released' => 0, 'maxtime' => null, 'ids' => []];
        $parsed = [];
        foreach ($statements as $statement) {
            if (!is_object($statement)) {
                $result->invalid++;
                continue;
            }
            $time = self::statement_time($statement);
            if ($time !== null && ($result->maxtime === null || $time > $result->maxtime)) {
                $result->maxtime = $time;
            }
            $record = $this->parse($statement, $source);
            if ($record === null) {
                $result->invalid++;
                continue;
            }
            if (isset($parsed[$record->statementid])) {
                $result->duplicates++;
                continue;
            }
            $parsed[$record->statementid] = $record;
        }
        if (!$parsed) {
            return $result;
        }
        // Drop the ones already staged.
        foreach (array_chunk(array_keys($parsed), 500) as $chunk) {
            $existing = $DB->get_records_list('tool_eportal_xapi_stmt', 'statementid', $chunk, '', 'statementid');
            foreach (array_keys($existing) as $id) {
                unset($parsed[$id]);
                $result->duplicates++;
            }
        }
        // Statements of deleted users, up to the deletion, are not staged again.
        $released = released_uuids::released_at(array_column($parsed, 'actoruuid'));
        foreach ($parsed as $id => $record) {
            if (isset($released[$record->actoruuid]) && $record->timestamp <= $released[$record->actoruuid]) {
                unset($parsed[$id]);
                $result->released++;
            }
        }
        $lrsenabled = config::lrs_enabled();
        foreach ($parsed as $record) {
            if ($forceuserid !== null) {
                $record->userid = $forceuserid;
            } else if ($record->actoruuid !== '') {
                $record->userid = identity_bridge::find_userid($record->actoruuid);
            }
            if ($record->forwardstatus === self::STATUS_SKIPPED) {
                $result->rejected++;
            } else if (!$lrsenabled) {
                $record->lasterror = 'lrs_disabled';
                $record->forwardstatus = self::STATUS_SKIPPED;
            }
            try {
                $record->id = $DB->insert_record('tool_eportal_xapi_stmt', $record);
                $result->staged++;
                $result->ids[] = $record->id;
            } catch (\dml_write_exception $e) {
                // A concurrent run staged it first: insert-or-ignore.
                if ($DB->record_exists('tool_eportal_xapi_stmt', ['statementid' => $record->statementid])) {
                    $result->duplicates++;
                    if ($record->forwardstatus === self::STATUS_SKIPPED && $record->lasterror !== 'lrs_disabled') {
                        $result->rejected--;
                    }
                } else {
                    throw $e;
                }
            }
        }
        return $result;
    }

    /**
     * Parse one statement into a table row (not saved). Validators run here.
     *
     * @param \stdClass $statement
     * @param string $source
     * @return \stdClass|null null when the statement cannot be staged (no id, verb, object or timestamp)
     */
    public function parse(\stdClass $statement, string $source = self::SOURCE_MEXCBT): ?\stdClass {
        $id = isset($statement->id) && is_string($statement->id) ? strtolower(trim($statement->id)) : '';
        if (!preg_match(actor_uuid::UUID_PATTERN, $id)) {
            return null;
        }
        $verb = $statement->verb->id ?? null;
        $objectid = $statement->object->id ?? null;
        $timestampraw = $statement->timestamp ?? null;
        if (
            !is_string($verb) || $verb === '' || \core_text::strlen($verb) > 255
                || !is_string($objectid) || $objectid === ''
                || !is_string($timestampraw) || \core_text::strlen($timestampraw) > 40
        ) {
            return null;
        }
        $timestamp = cursor::parse_time($timestampraw);
        if ($timestamp === null) {
            return null;
        }

        $reason = registry::run($statement, $this->validators);

        $account = is_object($statement->actor ?? null) && is_object($statement->actor->account ?? null)
            ? $statement->actor->account : null;
        $name = is_string($account->name ?? null) ? strtolower(trim($account->name)) : '';
        $homepage = is_string($account->homePage ?? null) ? trim($account->homePage) : '';

        $context = is_object($statement->context ?? null) ? $statement->context : null;
        $deliveryid = null;
        if ($context && is_object($context->extensions ?? null)) {
            $value = $context->extensions->{self::EXT_DELIVERYID} ?? null;
            $deliveryid = is_string($value) && $value !== '' ? $value : null;
        }
        $parentid = null;
        $parent = $context->contextActivities->parent ?? null;
        if (is_object($parent)) {
            $parent = [$parent];
        }
        if (is_array($parent) && isset($parent[0]) && is_object($parent[0]) && is_string($parent[0]->id ?? null)) {
            $parentid = $parent[0]->id;
        }

        $result = is_object($statement->result ?? null) ? $statement->result : null;
        $score = is_object($result->score ?? null) ? $result->score : null;
        $stored = isset($statement->stored) && is_string($statement->stored)
            ? \core_text::substr($statement->stored, 0, 40) : null;

        // Privacy by default: an actor that carries personal data is never forwarded, and the
        // stored copy loses those properties too (the statement is kept only for the counts).
        $storecopy = $statement;
        if ($reason !== null && is_object($statement->actor ?? null)) {
            $storecopy = json_decode(json_encode($statement));
            foreach (actor_uuid::FORBIDDEN as $property) {
                unset($storecopy->actor->$property);
            }
        }

        return (object) [
            'statementid' => $id,
            'source' => $source,
            'actoruuid' => \core_text::strlen($name) <= 36 ? $name : '',
            'actorhomepage' => \core_text::substr($homepage, 0, 255),
            'userid' => null,
            'verb' => $verb,
            'objectid' => $objectid,
            'objectidhash' => sha1($objectid),
            'deliveryid' => $deliveryid,
            'deliveryidhash' => $deliveryid !== null ? sha1($deliveryid) : null,
            'parentid' => $parentid,
            'success' => self::bool_or_null($result->success ?? null),
            'completion' => self::bool_or_null($result->completion ?? null),
            'scoreraw' => self::number_or_null($score->raw ?? null),
            'scoremax' => self::number_or_null($score->max ?? null),
            'scorescaled' => self::number_or_null($score->scaled ?? null),
            'response' => isset($result->response) && is_scalar($result->response) ? (string) $result->response : null,
            'timestamp' => (int) floor($timestamp),
            'timestampraw' => $timestampraw,
            'stored' => $stored,
            'statement' => json_encode($storecopy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'timefetched' => time(),
            'forwardstatus' => $reason === null ? self::STATUS_PENDING : self::STATUS_SKIPPED,
            'forwardattempts' => 0,
            'timeforwarded' => null,
            'lasterror' => $reason,
        ];
    }

    /**
     * Fill userid on rows staged before their UUID was known (ltisource_eportal installed
     * later, or the roster imported after the test).
     *
     * The UUIDs with the newest rows are looked up first, so UUIDs that never resolve (learners
     * not on this site) cannot use up every run. UUIDs released by deleted users are skipped.
     *
     * @param int $limit maximum number of distinct UUIDs to look up
     * @return int rows updated
     */
    public static function link_unresolved_users(int $limit = 500): int {
        global $DB;
        if (!identity_bridge::available()) {
            return 0;
        }
        $uuids = array_keys($DB->get_records_sql(
            "SELECT actoruuid, MAX(id) AS newestid
               FROM {tool_eportal_xapi_stmt}
              WHERE userid IS NULL AND actoruuid <> ''
           GROUP BY actoruuid
           ORDER BY MAX(id) DESC",
            [],
            0,
            $limit
        ));
        $released = released_uuids::released_at($uuids);
        $updated = 0;
        foreach ($uuids as $uuid) {
            if (isset($released[$uuid])) {
                continue;
            }
            $userid = identity_bridge::find_userid($uuid);
            if ($userid) {
                $count = $DB->count_records_select('tool_eportal_xapi_stmt', 'actoruuid = ? AND userid IS NULL', [$uuid]);
                $DB->set_field_select('tool_eportal_xapi_stmt', 'userid', $userid, 'actoruuid = ? AND userid IS NULL', [$uuid]);
                $updated += $count;
            }
        }
        return $updated;
    }

    /**
     * The time used to advance the cursor: stored if present, else timestamp.
     *
     * @param \stdClass $statement
     * @return float|null
     */
    public static function statement_time(\stdClass $statement): ?float {
        foreach (['stored', 'timestamp'] as $property) {
            if (isset($statement->$property) && is_string($statement->$property)) {
                $time = cursor::parse_time($statement->$property);
                if ($time !== null) {
                    return $time;
                }
            }
        }
        return null;
    }

    /**
     * Bool → 0/1, anything else → null.
     *
     * @param mixed $value
     * @return int|null
     */
    private static function bool_or_null(mixed $value): ?int {
        return is_bool($value) ? (int) $value : null;
    }

    /**
     * Number → float, anything else → null.
     *
     * @param mixed $value
     * @return float|null
     */
    private static function number_or_null(mixed $value): ?float {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }
}
