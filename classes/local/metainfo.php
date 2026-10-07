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
 * Fetches MEXCBT question metadata (getMetaInfo) for deliveries seen in the staging table
 * [SPEC ML-10]. Results land in tool_eportal_xapi_meta; 406 (not public) is stored too, so
 * it is not asked again until REFRESH has passed.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metainfo {
    /** @var int Refetch age for stored metadata (and for a 406 or failure). */
    public const REFRESH = 30 * DAYSECS;

    /** @var int Failed fetches are retried after this long. */
    public const RETRY = DAYSECS;

    /** @var int Default deliveries per run. */
    public const MAX_PER_RUN = 50;

    /** @var mexcbt_client */
    private mexcbt_client $client;

    /**
     * Constructor.
     *
     * @param mexcbt_client|null $client
     */
    public function __construct(?mexcbt_client $client = null) {
        $this->client = $client ?? new mexcbt_client();
    }

    /**
     * Fetch metadata for deliveries that have none, or stale metadata.
     *
     * @param int $max
     * @return \stdClass status (ok|disabled|failed), fetched, notpublic, failed, error
     */
    public function run(int $max = self::MAX_PER_RUN): \stdClass {
        global $DB;
        $result = (object) ['status' => 'ok', 'fetched' => 0, 'notpublic' => 0, 'failed' => 0, 'error' => null];
        if (!config::enabled() || trim((string) config::get('mexcbt_metainfourl', '')) === '') {
            $result->status = 'disabled';
            return $result;
        }
        $now = time();
        $sql = "SELECT s.deliveryidhash, MIN(s.id) AS firstid
                  FROM {tool_eportal_xapi_stmt} s
             LEFT JOIN {tool_eportal_xapi_meta} m ON m.deliveryidhash = s.deliveryidhash
                 WHERE s.deliveryidhash IS NOT NULL
                   AND (m.id IS NULL
                        OR (m.httpstatus IN (200, 406) AND m.timefetched < :refresh)
                        OR (m.httpstatus NOT IN (200, 406) AND m.timefetched < :retry))
              GROUP BY s.deliveryidhash";
        $rows = $DB->get_records_sql($sql, ['refresh' => $now - self::REFRESH, 'retry' => $now - self::RETRY], 0, $max);
        foreach ($rows as $row) {
            $deliveryid = $DB->get_field('tool_eportal_xapi_stmt', 'deliveryid', ['id' => $row->firstid]);
            try {
                $this->fetch_one($deliveryid);
                $status = (int) $DB->get_field('tool_eportal_xapi_meta', 'httpstatus', ['deliveryidhash' => sha1($deliveryid)]);
                if ($status === 406) {
                    $result->notpublic++;
                } else {
                    $result->fetched++;
                }
            } catch (http_exception $e) {
                $result->failed++;
                $result->error = $e->getMessage();
                $this->store($deliveryid, $e->httpstatus, null);
                if ($e->is_transient() || $e->errorcode2 === 'notconfigured') {
                    $result->status = 'failed';
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * Fetch and store one delivery's metadata.
     *
     * @param string $deliveryid
     * @return int the HTTP status stored (200 or 406)
     * @throws http_exception
     */
    public function fetch_one(string $deliveryid): int {
        $response = $this->client->fetch_metainfo($deliveryid, true);
        $this->store($deliveryid, $response['status'], $response['json']);
        return $response['status'];
    }

    /**
     * Upsert a meta row.
     *
     * @param string $deliveryid
     * @param int $status
     * @param string|null $json
     * @return void
     */
    private function store(string $deliveryid, int $status, ?string $json): void {
        global $DB;
        $hash = sha1($deliveryid);
        $existing = $DB->get_record('tool_eportal_xapi_meta', ['deliveryidhash' => $hash]);
        if ($existing && $json === null && $status !== 406 && $existing->httpstatus == 200) {
            // Keep good metadata when a refresh fails; only note the time so it is retried later.
            $DB->set_field('tool_eportal_xapi_meta', 'timefetched', time() - self::REFRESH + self::RETRY, ['id' => $existing->id]);
            return;
        }
        $record = (object) [
            'deliveryidhash' => $hash,
            'deliveryid' => $deliveryid,
            'json' => $json,
            'httpstatus' => $status,
            'timefetched' => time(),
        ];
        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('tool_eportal_xapi_meta', $record);
        } else {
            $DB->insert_record('tool_eportal_xapi_meta', $record);
        }
    }
}
