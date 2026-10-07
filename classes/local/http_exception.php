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
 * An HTTP-level failure talking to MEXCBT or the LRS.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_exception extends \moodle_exception {
    /** @var int HTTP status, 0 for a network error. */
    public readonly int $httpstatus;

    /** @var string Short machine-readable error (e.g. the OAuth2 "error" value). */
    public readonly string $errorcode2;

    /** @var int|null Seconds from a Retry-After header, if any. */
    public readonly ?int $retryafter;

    /**
     * Constructor.
     *
     * @param string $stringkey lang string key in tool_eportal_xapi
     * @param int $httpstatus HTTP status (0 = network error)
     * @param string $detail extra detail (never contains secrets or statements)
     * @param string $errorcode2 short machine-readable error
     * @param int|null $retryafter Retry-After seconds
     */
    public function __construct(
        string $stringkey,
        int $httpstatus,
        string $detail = '',
        string $errorcode2 = '',
        ?int $retryafter = null
    ) {
        $this->httpstatus = $httpstatus;
        $this->errorcode2 = $errorcode2;
        $this->retryafter = $retryafter;
        parent::__construct(
            $stringkey,
            'tool_eportal_xapi',
            '',
            (object) ['status' => $httpstatus, 'detail' => $detail],
            $detail
        );
    }

    /**
     * Whether this failure should trigger back-off (429, 5xx or a network error).
     *
     * @return bool
     */
    public function is_transient(): bool {
        return $this->httpstatus === 0 || $this->httpstatus === 429 || $this->httpstatus >= 500;
    }
}
