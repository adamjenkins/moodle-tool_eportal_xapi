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

namespace tool_eportal_xapi;

use tool_eportal_xapi\local\cursor;
use tool_eportal_xapi\local\stager;

/**
 * Public read API for other plugins (report_eportal).
 *
 * Raw data access only: no capability checks here. The caller checks capabilities and context
 * before calling, and passes only user ids it is allowed to see.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api {
    /** @var string xAPI verb: attempted. */
    public const VERB_ATTEMPTED = 'http://adlnet.gov/expapi/verbs/attempted';

    /** @var string xAPI verb: completed. */
    public const VERB_COMPLETED = 'http://adlnet.gov/expapi/verbs/completed';

    /** @var string xAPI verb: answered. */
    public const VERB_ANSWERED = 'http://adlnet.gov/expapi/verbs/answered';

    /** @var string xAPI verb: viewed (MEXCBT uses the Tin Can verb). */
    public const VERB_VIEWED = 'http://id.tincanapi.com/verb/viewed';

    /**
     * Statements of these users, newest first.
     *
     * @param int[] $userids
     * @param array $filters keys: verb (string), deliveryid (string), since (int, inclusive), until (int, inclusive)
     * @param int $limitfrom
     * @param int $limitnum 0 = no limit
     * @return statement_record[]
     */
    public static function get_statements_for_users(
        array $userids,
        array $filters = [],
        int $limitfrom = 0,
        int $limitnum = 0
    ): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $where = ["userid $insql"];
        if (isset($filters['verb']) && $filters['verb'] !== '') {
            $where[] = 'verb = :verb';
            $params['verb'] = (string) $filters['verb'];
        }
        if (isset($filters['deliveryid']) && $filters['deliveryid'] !== '') {
            $where[] = 'deliveryidhash = :dhash';
            $params['dhash'] = sha1((string) $filters['deliveryid']);
        }
        if (isset($filters['since'])) {
            $where[] = 'timestamp >= :since';
            $params['since'] = (int) $filters['since'];
        }
        if (isset($filters['until'])) {
            $where[] = 'timestamp <= :until';
            $params['until'] = (int) $filters['until'];
        }
        $rows = $DB->get_records_select(
            'tool_eportal_xapi_stmt',
            implode(' AND ', $where),
            $params,
            'timestamp DESC, id DESC',
            self::FIELDS,
            $limitfrom,
            $limitnum
        );
        return array_values(array_map([statement_record::class, 'from_record'], $rows));
    }

    /**
     * The latest completed statement per user for a delivery.
     *
     * @param string $deliveryid
     * @param int[] $userids
     * @return array<int, statement_record> keyed by userid
     */
    public static function get_latest_completed(string $deliveryid, array $userids): array {
        $latest = [];
        foreach (self::get_for_delivery($deliveryid, $userids, self::VERB_COMPLETED) as $record) {
            // Rows come newest first, so the first one per user wins.
            if (!isset($latest[$record->userid])) {
                $latest[$record->userid] = $record;
            }
        }
        return $latest;
    }

    /**
     * Answered statements for a delivery (item analysis), newest first.
     *
     * @param string $deliveryid
     * @param int[] $userids
     * @return statement_record[]
     */
    public static function get_answered(string $deliveryid, array $userids): array {
        return self::get_for_delivery($deliveryid, $userids, self::VERB_ANSWERED);
    }

    /**
     * Decoded getMetaInfo response, or null (not fetched, not public (406) or failed).
     *
     * @param string $deliveryid
     * @return array|null
     */
    public static function get_metainfo(string $deliveryid): ?array {
        global $DB;
        $row = $DB->get_record('tool_eportal_xapi_meta', ['deliveryidhash' => sha1($deliveryid)]);
        if (!$row || (int) $row->httpstatus !== 200 || $row->json === null) {
            return null;
        }
        $decoded = json_decode($row->json, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Sync status for the monitoring page.
     *
     * @return \stdClass {lastrun, laststatus, lasterror, pending, failed, total}
     */
    public static function get_sync_status(): \stdClass {
        global $DB;
        $cursor = cursor::find(cursor::SOURCE_LIVE);
        return (object) [
            'lastrun' => $cursor ? (int) $cursor->record->lastrun : 0,
            'laststatus' => $cursor ? (int) $cursor->record->laststatus : 0,
            'lasterror' => $cursor ? $cursor->record->lasterror : null,
            'pending' => $DB->count_records('tool_eportal_xapi_stmt', ['forwardstatus' => stager::STATUS_PENDING]),
            'failed' => $DB->count_records('tool_eportal_xapi_stmt', ['forwardstatus' => stager::STATUS_FAILED]),
            'total' => $DB->count_records('tool_eportal_xapi_stmt'),
        ];
    }

    /** @var string Columns read into a statement_record. */
    private const FIELDS = 'id, statementid, userid, actoruuid, verb, objectid, deliveryid, parentid, success, completion,'
        . ' scoreraw, scoremax, scorescaled, response, timestamp';

    /**
     * Statements of one verb for a delivery and users, newest first.
     *
     * @param string $deliveryid
     * @param int[] $userids
     * @param string $verb
     * @return statement_record[]
     */
    private static function get_for_delivery(string $deliveryid, array $userids, string $verb): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        if (!$userids || $deliveryid === '') {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        $params['dhash'] = sha1($deliveryid);
        $params['verb'] = $verb;
        $rows = $DB->get_records_select(
            'tool_eportal_xapi_stmt',
            "deliveryidhash = :dhash AND userid $insql AND verb = :verb",
            $params,
            'timestamp DESC, id DESC',
            self::FIELDS
        );
        $records = [];
        foreach ($rows as $row) {
            // A sha1 collision is not a realistic risk, but compare the real value anyway.
            if ($row->deliveryid === $deliveryid) {
                $records[] = statement_record::from_record($row);
            }
        }
        return $records;
    }
}
