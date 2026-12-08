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

/**
 * The polling cursor for one source (table tool_eportal_xapi_cursor).
 *
 * The live cursor is SOURCE_LIVE; the backfill CLI uses SOURCE_BACKFILL so the live
 * cursor is never touched. moreurl is stored and replayed verbatim (V6 p.65-69).
 * The same table also holds the LRS forwarder's pause (forwarder::BACKOFF_SOURCE) and the
 * hashes of UUIDs released by deleted users (released_uuids).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cursor {
    /** @var string Live polling cursor. */
    public const SOURCE_LIVE = 'mexcbt';

    /** @var string Backfill CLI cursor. */
    public const SOURCE_BACKFILL = 'mexcbt_backfill';

    /** @var int Back-off unit: one scheduled run interval (30 minutes). */
    public const BACKOFF_UNIT = 1800;

    /** @var int Back-off cap (24 hours). */
    public const BACKOFF_CAP = DAYSECS;

    /** @var \stdClass The row. */
    public \stdClass $record;

    /**
     * Constructor.
     *
     * @param \stdClass $record
     */
    private function __construct(\stdClass $record) {
        $this->record = $record;
    }

    /**
     * Load the cursor for a source, creating it when missing.
     *
     * @param string $source
     * @param string|null $since the since value of a new row (default: the initialsince setting)
     * @return self
     */
    public static function load(string $source, ?string $since = null): self {
        global $DB;
        $record = $DB->get_record('tool_eportal_xapi_cursor', ['source' => $source]);
        if (!$record) {
            $record = (object) [
                'source' => $source,
                'since' => $since ?? config::initial_since(),
                'moreurl' => null,
                'lastrun' => 0,
                'laststatus' => 0,
                'lasterror' => null,
                'failcount' => 0,
            ];
            $record->id = $DB->insert_record('tool_eportal_xapi_cursor', $record);
        }
        return new self($record);
    }

    /**
     * Load a cursor without creating it.
     *
     * @param string $source
     * @return self|null
     */
    public static function find(string $source): ?self {
        global $DB;
        $record = $DB->get_record('tool_eportal_xapi_cursor', ['source' => $source]);
        return $record ? new self($record) : null;
    }

    /**
     * Delete a cursor row.
     *
     * @param string $source
     * @return void
     */
    public static function delete(string $source): void {
        global $DB;
        $DB->delete_records('tool_eportal_xapi_cursor', ['source' => $source]);
    }

    /**
     * Persist the row.
     *
     * @return void
     */
    public function save(): void {
        global $DB;
        $DB->update_record('tool_eportal_xapi_cursor', $this->record);
    }

    /**
     * Time before which a scheduled run must not call MEXCBT again (0 = no back-off).
     *
     * On 429/5xx/network errors: skip runs for 2^failcount x 30 min, capped at 24 h.
     *
     * @return int
     */
    public function get_backoff_until(): int {
        $status = (int) $this->record->laststatus;
        $fails = (int) $this->record->failcount;
        $transient = $status === 0 || $status === 429 || $status >= 500;
        if ($fails <= 0 || !$transient) {
            return 0;
        }
        $delay = min(self::BACKOFF_CAP, (2 ** min($fails, 16)) * self::BACKOFF_UNIT);
        return (int) $this->record->lastrun + $delay;
    }

    /**
     * Record a successful run.
     *
     * @param int $status HTTP status
     * @return void
     */
    public function mark_success(int $status = 200): void {
        $this->record->lastrun = time();
        $this->record->laststatus = $status;
        $this->record->lasterror = null;
        $this->record->failcount = 0;
        $this->save();
    }

    /**
     * Record a failed run.
     *
     * @param int $status HTTP status (0 = network or configuration)
     * @param string $error short error text (no secrets, no statement content)
     * @return void
     */
    public function mark_failure(int $status, string $error): void {
        $this->record->lastrun = time();
        $this->record->laststatus = $status;
        $this->record->lasterror = \core_text::substr($error, 0, 1000);
        $this->record->failcount = (int) $this->record->failcount + 1;
        $this->save();
    }

    /**
     * Format a time as MEXCBT expects: ISO 8601 to the millisecond, UTC, e.g. 2022-01-05T08:15:00.000
     * (V6 p.66).
     *
     * @param int|float $time epoch seconds
     * @return string
     */
    public static function format_time(int|float $time): string {
        $seconds = (int) floor($time);
        $ms = (int) round(($time - $seconds) * 1000);
        if ($ms >= 1000) {
            $seconds++;
            $ms -= 1000;
        }
        return gmdate('Y-m-d\TH:i:s', $seconds) . sprintf('.%03d', $ms);
    }

    /**
     * Parse an ISO 8601 time (with or without zone; no zone = UTC).
     *
     * @param string $value
     * @return float|null epoch seconds with milliseconds, null when unparseable
     */
    public static function parse_time(string $value): ?float {
        $value = trim($value);
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/i', $value)) {
            return null;
        }
        try {
            $dt = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            return null;
        }
        return (float) $dt->format('U.v');
    }
}
