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

/**
 * One staged statement, as returned by \tool_eportal_xapi\api (RELATIONS §5.3). Read-only.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class statement_record {
    /**
     * Constructor.
     *
     * @param int $id row id
     * @param string $statementid xAPI statement id
     * @param int|null $userid Moodle user, null if the UUID is not known here
     * @param string $actoruuid user identifier (UUID)
     * @param string $verb verb IRI
     * @param string $objectid object IRI
     * @param string|null $deliveryid MEXCBT deliveryId
     * @param string|null $parentid parent activity IRI (interaction statements)
     * @param bool|null $success result.success
     * @param bool|null $completion result.completion
     * @param float|null $scoreraw result.score.raw
     * @param float|null $scoremax result.score.max
     * @param float|null $scorescaled result.score.scaled
     * @param string|null $response result.response
     * @param int $timestamp statement timestamp, epoch seconds
     */
    public function __construct(
        public readonly int $id,
        public readonly string $statementid,
        public readonly ?int $userid,
        public readonly string $actoruuid,
        public readonly string $verb,
        public readonly string $objectid,
        public readonly ?string $deliveryid,
        public readonly ?string $parentid,
        public readonly ?bool $success,
        public readonly ?bool $completion,
        public readonly ?float $scoreraw,
        public readonly ?float $scoremax,
        public readonly ?float $scorescaled,
        public readonly ?string $response,
        public readonly int $timestamp,
    ) {
    }

    /**
     * Build from a tool_eportal_xapi_stmt row.
     *
     * @param \stdClass $row
     * @return self
     */
    public static function from_record(\stdClass $row): self {
        $nullablefloat = fn($v) => $v === null ? null : (float) $v;
        $nullablebool = fn($v) => $v === null ? null : (bool) (int) $v;
        return new self(
            (int) $row->id,
            (string) $row->statementid,
            $row->userid === null ? null : (int) $row->userid,
            (string) $row->actoruuid,
            (string) $row->verb,
            (string) $row->objectid,
            $row->deliveryid,
            $row->parentid,
            $nullablebool($row->success),
            $nullablebool($row->completion),
            $nullablefloat($row->scoreraw),
            $nullablefloat($row->scoremax),
            $nullablefloat($row->scorescaled),
            $row->response,
            (int) $row->timestamp,
        );
    }
}
