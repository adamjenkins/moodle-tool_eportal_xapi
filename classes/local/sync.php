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

use tool_eportal_xapi\event\sync_completed;
use tool_eportal_xapi\event\sync_failed;

/**
 * Polls the MEXCBT study-log API and stages what it returns.
 *
 * Paging: the first request carries since (inclusive) and limit; every following request is the
 * previous response's "more" URL, used verbatim (V6 p.65-69). A pending "more" URL is saved on the
 * cursor after every page, so an interrupted run resumes where it stopped. A "more" URL on another
 * scheme, host or port than the study-log URL is dropped (see mexcbt_client).
 *
 * Advancing since (OPEN: V6 does not say which statement time since filters on): when the chain
 * ends, since moves to the newest stored-or-timestamp value seen, but no later than the
 * X-Experience-API-Consistent-Through header and no later than now, minus OVERLAP. Re-reading
 * the overlap is cheap because staging de-duplicates by statement id, and it covers the conversion lag: V6 p.60 says
 * study logs become available some hours after the test. since never moves backwards.
 *
 * Each source (live, backfill) runs under its own lock, so the scheduled task, "run now" and the
 * CLI scripts never drain the same cursor at the same time.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {
    /** @var int Seconds re-read on every run (see the class comment). */
    public const OVERLAP = 6 * HOURSECS;

    /** @var int Default maximum pages per scheduled run. */
    public const MAX_PAGES = 50;

    /** @var string Lock type for \core\lock\lock_config::get_lock_factory(). */
    public const LOCK_TYPE = 'tool_eportal_xapi';

    /** @var mexcbt_client */
    private mexcbt_client $client;

    /** @var stager */
    private stager $stager;

    /**
     * Constructor.
     *
     * @param mexcbt_client|null $client
     * @param stager|null $stager
     */
    public function __construct(?mexcbt_client $client = null, ?stager $stager = null) {
        $this->client = $client ?? new mexcbt_client();
        $this->stager = $stager ?? new stager();
    }

    /**
     * One live polling run (the scheduled task and "run now").
     *
     * @param bool $force ignore the back-off window
     * @param int $maxpages
     * @return \stdClass result: status (ok|disabled|backoff|locked|failed), pages, received, staged,
     *     duplicates, invalid, rejected, linked, httpstatus, error
     */
    public function run_live(bool $force = false, int $maxpages = self::MAX_PAGES): \stdClass {
        $result = self::new_result();
        if (!config::enabled()) {
            $result->status = 'disabled';
            return $result;
        }
        $lock = self::get_lock(cursor::SOURCE_LIVE);
        if (!$lock) {
            $result->status = 'locked';
            return $result;
        }
        try {
            $cursor = cursor::load(cursor::SOURCE_LIVE);
            if (!$force && $cursor->get_backoff_until() > time()) {
                $result->status = 'backoff';
                return $result;
            }
            $this->drain($cursor, null, $maxpages, true, $result);
            $result->linked = stager::link_unresolved_users();
        } finally {
            $lock->release();
        }
        $this->trigger_event($result, cursor::SOURCE_LIVE);
        return $result;
    }

    /**
     * Backfill a window with its own cursor; the live cursor is untouched.
     *
     * @param string $since ISO 8601, inclusive
     * @param string|null $until ISO 8601, inclusive
     * @param bool $resume continue a previous interrupted backfill (its saved "more" URL)
     * @param callable|null $progress called with the result after every page
     * @return \stdClass result as run_live() (status locked when another backfill is running)
     */
    public function run_backfill(string $since, ?string $until, bool $resume = false, ?callable $progress = null): \stdClass {
        $result = self::new_result();
        $lock = self::get_lock(cursor::SOURCE_BACKFILL);
        if (!$lock) {
            $result->status = 'locked';
            return $result;
        }
        try {
            if (!$resume) {
                cursor::delete(cursor::SOURCE_BACKFILL);
            }
            $cursor = cursor::load(cursor::SOURCE_BACKFILL, $since);
            if (!$resume) {
                $cursor->record->since = $since;
                $cursor->record->moreurl = null;
                $cursor->save();
            }
            $this->drain($cursor, $until, PHP_INT_MAX, false, $result, $progress);
            if ($result->status === 'ok') {
                cursor::delete(cursor::SOURCE_BACKFILL);
            }
            $result->linked = stager::link_unresolved_users();
        } finally {
            $lock->release();
        }
        $this->trigger_event($result, cursor::SOURCE_BACKFILL);
        return $result;
    }

    /**
     * Try to take the lock for one source without waiting.
     *
     * @param string $source a cursor source, or 'forward' for the LRS forwarder
     * @return \core\lock\lock|false
     */
    public static function get_lock(string $source): \core\lock\lock|false {
        $factory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);
        return $factory->get_lock($source, 0);
    }

    /**
     * Follow the page chain.
     *
     * @param cursor $cursor
     * @param string|null $until
     * @param int $maxpages
     * @param bool $advancesince
     * @param \stdClass $result updated in place
     * @param callable|null $progress
     * @return void
     */
    private function drain(
        cursor $cursor,
        ?string $until,
        int $maxpages,
        bool $advancesince,
        \stdClass $result,
        ?callable $progress = null
    ): void {
        $usingmore = !empty($cursor->record->moreurl);
        $maxtime = null;
        $consistent = null;
        $done = false;
        try {
            $url = $usingmore ? $cursor->record->moreurl : $this->client->build_first_url($cursor->record->since, $until);
            while ($result->pages < $maxpages) {
                try {
                    $page = $this->client->fetch_page($url);
                } catch (http_exception $e) {
                    $stale = in_array($e->httpstatus, [400, 404], true) || $e->errorcode2 === 'more_host_mismatch';
                    if ($usingmore && $stale) {
                        // A stale or foreign "more" URL: drop it; the next run restarts from since.
                        $cursor->record->moreurl = null;
                        $cursor->save();
                    }
                    throw $e;
                }
                $result->pages++;
                $result->httpstatus = $page['status'];
                if ($consistent === null && $page['consistentthrough'] !== null) {
                    $consistent = cursor::parse_time($page['consistentthrough']);
                }
                $staged = $this->stager->stage($page['statements']);
                foreach (['received', 'staged', 'duplicates', 'invalid', 'rejected'] as $key) {
                    $result->$key += $staged->$key;
                }
                if ($staged->maxtime !== null && ($maxtime === null || $staged->maxtime > $maxtime)) {
                    $maxtime = $staged->maxtime;
                }
                if ($progress) {
                    $progress($result);
                }
                if ($page['more'] === null) {
                    $cursor->record->moreurl = null;
                    $done = true;
                    break;
                }
                $url = $page['more'];
                $usingmore = true;
                $cursor->record->moreurl = $page['more'];
                $cursor->save();
            }
        } catch (http_exception $e) {
            $result->status = 'failed';
            $result->httpstatus = $e->httpstatus;
            $result->error = $e->getMessage();
            $cursor->mark_failure($e->httpstatus, $e->getMessage());
            return;
        } catch (\moodle_exception $e) {
            // Signing or configuration problems (for example no key in mod_mexcbt).
            $result->status = 'failed';
            $result->httpstatus = 0;
            $result->error = $e->getMessage();
            $cursor->mark_failure(0, $e->getMessage());
            return;
        }
        if ($done && $advancesince) {
            $candidate = $maxtime;
            if ($candidate !== null && $consistent !== null) {
                $candidate = min($candidate, $consistent);
            }
            if ($candidate !== null) {
                // Never beyond now: a statement with a future stored/timestamp value (a misbehaving
                // upstream) must not push since ahead and make later statements be skipped.
                $candidate = min($candidate, (float) time());
                $newsince = $candidate - self::OVERLAP;
                $oldsince = cursor::parse_time($cursor->record->since);
                if ($oldsince === null || $newsince > $oldsince) {
                    $cursor->record->since = cursor::format_time($newsince);
                }
            }
        }
        $result->status = 'ok';
        $result->complete = $done;
        $cursor->mark_success($result->httpstatus ?: 200);
    }

    /**
     * Fire sync_completed or sync_failed.
     *
     * @param \stdClass $result
     * @param string $source
     * @return void
     */
    private function trigger_event(\stdClass $result, string $source): void {
        if ($result->status === 'failed') {
            sync_failed::create([
                'other' => ['source' => $source, 'httpstatus' => (int) $result->httpstatus],
            ])->trigger();
        } else if ($result->status === 'ok') {
            sync_completed::create([
                'other' => [
                    'source' => $source,
                    'received' => $result->received,
                    'staged' => $result->staged,
                    'duplicates' => $result->duplicates,
                    'rejected' => $result->rejected,
                ],
            ])->trigger();
        }
    }

    /**
     * An empty result object.
     *
     * @return \stdClass
     */
    public static function new_result(): \stdClass {
        return (object) [
            'status' => 'ok',
            'complete' => false,
            'pages' => 0,
            'received' => 0,
            'staged' => 0,
            'duplicates' => 0,
            'invalid' => 0,
            'rejected' => 0,
            'linked' => 0,
            'httpstatus' => 0,
            'error' => null,
        ];
    }
}
