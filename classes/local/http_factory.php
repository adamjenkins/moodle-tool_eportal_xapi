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

use core\http_client;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;

/**
 * Creates the HTTP clients used to talk to MEXCBT and the LRS.
 *
 * Production clients are plain \core\http_client instances, so Moodle's curl security
 * (blocked hosts, allowed ports) and proxy settings apply. PHPUnit can inject a Guzzle
 * handler stack (a MockHandler plus history) so no test ever reaches the network.
 *
 * Response size: every request carries size_options() and every body is read with read_body(),
 * so an oversized response fails with http_exception response_too_large instead of filling the
 * cron process's memory.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_factory {
    /** @var HandlerStack|null Handler stack injected by unit tests. */
    private static ?HandlerStack $testhandler = null;

    /** @var int Request timeout in seconds. */
    public const TIMEOUT = 60;

    /** @var int Connect timeout in seconds. */
    public const CONNECT_TIMEOUT = 10;

    /**
     * @var int Largest response body read from a study-log page or a metadata response, in bytes.
     * A page holds at most 1000 statements (V6 p.65-69), a few kB each.
     */
    public const MAX_BODY = 50 * 1024 * 1024;

    /** @var int Largest token response, LRS response or error body read, in bytes. */
    public const MAX_SMALL_BODY = 1024 * 1024;

    /**
     * A new HTTP client. HTTP error statuses do not throw: callers read the status code.
     *
     * @return http_client
     */
    public static function create(): http_client {
        $options = [
            'http_errors' => false,
            'timeout' => self::TIMEOUT,
            'connect_timeout' => self::CONNECT_TIMEOUT,
        ];
        if (self::$testhandler !== null) {
            $options['handler'] = self::$testhandler;
        }
        return new http_client($options);
    }

    /**
     * Request options that refuse a response whose Content-Length is over $limit before its
     * body is read. Add them to every request; read the body with read_body().
     *
     * @param int $limit bytes
     * @return array Guzzle request options
     */
    public static function size_options(int $limit): array {
        return [
            // Typed loosely: Guzzle's MockHandler also passes queued exceptions here.
            'on_headers' => static function ($response) use ($limit): void {
                if (!$response instanceof ResponseInterface) {
                    return;
                }
                $length = trim($response->getHeaderLine('Content-Length'));
                if ($length !== '' && ctype_digit($length) && (int) $length > $limit) {
                    throw self::too_large($response->getStatusCode(), $limit);
                }
            },
        ];
    }

    /**
     * Read a response body, refusing it once it passes $limit bytes, so a misbehaving server
     * cannot fill the cron process's memory. Works when no Content-Length was sent (chunked or
     * compressed responses): the body is read in pieces and the read stops at the limit.
     *
     * @param ResponseInterface $response
     * @param int $limit bytes
     * @return string
     * @throws http_exception response_too_large
     */
    public static function read_body(ResponseInterface $response, int $limit): string {
        $length = trim($response->getHeaderLine('Content-Length'));
        if ($length !== '' && ctype_digit($length) && (int) $length > $limit) {
            throw self::too_large($response->getStatusCode(), $limit);
        }
        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $out = '';
        while (!$body->eof()) {
            $chunk = $body->read(65536);
            if ($chunk === '') {
                break;
            }
            $out .= $chunk;
            if (strlen($out) > $limit) {
                throw self::too_large($response->getStatusCode(), $limit);
            }
        }
        return $out;
    }

    /**
     * The http_exception inside a Guzzle exception, when the size check in size_options() threw
     * it (Guzzle wraps exceptions thrown by on_headers).
     *
     * @param \Throwable $e
     * @return http_exception|null
     */
    public static function size_failure(\Throwable $e): ?http_exception {
        for ($previous = $e; $previous !== null; $previous = $previous->getPrevious()) {
            if ($previous instanceof http_exception && $previous->errorcode2 === 'response_too_large') {
                return $previous;
            }
        }
        return null;
    }

    /**
     * The exception for a response over the limit.
     *
     * @param int $status
     * @param int $limit
     * @return http_exception
     */
    private static function too_large(int $status, int $limit): http_exception {
        return new http_exception('error_responsetoolarge', $status, (string) $limit, 'response_too_large');
    }

    /**
     * Inject a handler stack for unit tests (null removes it).
     *
     * @param HandlerStack|null $handler
     * @return void
     */
    public static function set_handler_for_testing(?HandlerStack $handler): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('set_handler_for_testing() is only available in unit tests.');
        }
        self::$testhandler = $handler;
    }
}
