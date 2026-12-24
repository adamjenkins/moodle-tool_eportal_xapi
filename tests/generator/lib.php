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
 * Data generator for tool_eportal_xapi (also used by report_eportal's tests).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_eportal_xapi_generator extends component_generator_base {
    /**
     * Stage one statement as if it had been fetched from MEXCBT.
     *
     * $statement is merged over a valid MEXCBT-shaped `completed` statement, so a test only
     * gives what matters, e.g. ['verb' => ['id' => api::VERB_ANSWERED], 'result' => ['score' => [...]]].
     * Extra keys: 'deliveryid' (string) sets the MEXCBT deliveryId extension; 'actoruuid' sets
     * actor.account.name.
     *
     * @param array $statement partial statement (arrays, as JSON-decoded with assoc)
     * @param int|null $userid Moodle user to link; null = resolve from the UUID (soft)
     * @return stdClass the stored tool_eportal_xapi_stmt row
     */
    public function create_statement(array $statement, ?int $userid = null): stdClass {
        global $DB;
        $deliveryid = $statement['deliveryid'] ?? 'http://cbt.mock.local/tao.rdf#i0001';
        $actoruuid = $statement['actoruuid'] ?? \core\uuid::generate();
        unset($statement['deliveryid'], $statement['actoruuid']);
        $base = [
            'version' => '1.0.3',
            'id' => \core\uuid::generate(),
            'actor' => [
                'objectType' => 'Agent',
                'account' => ['homePage' => 'https://portal.example.jp', 'name' => $actoruuid],
            ],
            'verb' => ['id' => \tool_eportal_xapi\api::VERB_COMPLETED, 'display' => ['en' => 'completed']],
            'object' => [
                'objectType' => 'Activity',
                'id' => $deliveryid,
                'definition' => ['type' => 'http://adlnet.gov/expapi/activities/assessment'],
            ],
            'result' => ['success' => true, 'completion' => true, 'score' => ['scaled' => 0.5, 'max' => 10, 'raw' => 5]],
            'context' => [
                'platform' => 'MEXCBT',
                'extensions' => [\tool_eportal_xapi\local\stager::EXT_DELIVERYID => $deliveryid],
            ],
            'timestamp' => gmdate('Y-m-d\TH:i:s') . '.000+00:00',
        ];
        $merged = array_replace_recursive($base, $statement);
        $object = json_decode(json_encode($merged));
        $stager = new \tool_eportal_xapi\local\stager();
        $result = $stager->stage([$object], \tool_eportal_xapi\local\stager::SOURCE_MEXCBT, $userid);
        if (!$result->ids) {
            throw new coding_exception('The generated statement could not be staged (invalid or duplicate).');
        }
        return $DB->get_record('tool_eportal_xapi_stmt', ['id' => reset($result->ids)], '*', MUST_EXIST);
    }

    /**
     * Stage one statement and mark it as not forwarded to the LRS, with a reason.
     *
     * Used by Behat ("tool_eportal_xapi > skipped statements") to fill the reasons table on the
     * status page.
     *
     * @param array $data 'reason' (required, stored in lasterror); 'status' 'skipped' (default) or 'failed'
     * @return stdClass the updated tool_eportal_xapi_stmt row
     */
    public function create_skipped_statement(array $data): stdClass {
        global $DB;
        $row = $this->create_statement([]);
        $row->forwardstatus = (($data['status'] ?? 'skipped') === 'failed')
            ? \tool_eportal_xapi\local\stager::STATUS_FAILED
            : \tool_eportal_xapi\local\stager::STATUS_SKIPPED;
        $row->lasterror = (string) $data['reason'];
        $DB->update_record('tool_eportal_xapi_stmt', $row);
        return $row;
    }
}
