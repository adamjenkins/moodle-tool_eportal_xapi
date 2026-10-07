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

use core\http_client;
use Psr\Http\Message\ResponseInterface;

/**
 * Client for the MEXCBT study-log API and question-metadata API.
 *
 * Study logs [SPEC ML-9; V6 p.65-69]: GET /v2/xAPI/statements with headers
 * Accept-Encoding: gzip, Accept-Language: ja, Authorization: Bearer, X-Experience-API-Version: 1.0.3;
 * since is REQUIRED and inclusive, until is inclusive, limit 0 = server max (at most 1000).
 * The response's "more" is a full URL that MUST be used verbatim to continue.
 *
 * Question metadata [SPEC ML-10; V6 p.70-77]: GET getMetaInfo?delivery_id=…&need_interaction=true,
 * Bearer token with the testmeta scope; 406 = metadata not public.
 *
 * Status: unverified against real MEXCBT (built against eportal-mock-mexcbt).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mexcbt_client {
    /** @var string The xAPI version header value MEXCBT speaks. */
    public const XAPI_VERSION = '1.0.3';

    /** @var token_client */
    private token_client $tokens;

    /** @var http_client|null */
    private ?http_client $http;

    /**
     * Constructor.
     *
     * @param token_client|null $tokens
     * @param http_client|null $http
     */
    public function __construct(?token_client $tokens = null, ?http_client $http = null) {
        $this->tokens = $tokens ?? new token_client(null, $http);
        $this->http = $http;
    }

    /**
     * The first page URL for a since/until window.
     *
     * @param string $since ISO 8601 ms UTC; required by MEXCBT
     * @param string|null $until ISO 8601 ms UTC, inclusive
     * @param int|null $limit null = the pagelimit setting; 0 = server max; capped at 1000
     * @return string
     * @throws \coding_exception when since is empty
     * @throws http_exception when the study-log URL is not configured
     */
    public function build_first_url(string $since, ?string $until = null, ?int $limit = null): string {
        if (trim($since) === '') {
            throw new \coding_exception('MEXCBT requires the since parameter (SPEC ML-9).');
        }
        $base = trim((string) config::get('mexcbt_studylogurl', ''));
        if ($base === '') {
            throw new http_exception('error_notconfigured', 0, 'mexcbt_studylogurl', 'notconfigured');
        }
        $limit = $limit === null ? config::page_limit() : max(0, min($limit, config::MAX_PAGE));
        $params = ['since' => $since];
        if ($until !== null && $until !== '') {
            $params['until'] = $until;
        }
        $params['limit'] = $limit;
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Fetch one page of statements from a URL (a first-page URL or a "more" URL, used verbatim).
     *
     * @param string $url
     * @return array{statements: \stdClass[], more: ?string, consistentthrough: ?string, status: int}
     * @throws http_exception
     */
    public function fetch_page(string $url): array {
        $response = $this->get_with_token($url, fn() => $this->tokens->get_studylog_token());
        $status = $response->getStatusCode();
        if ($status !== 200) {
            throw new http_exception(
                'error_studylog',
                $status,
                self::short_error($response),
                (string) $status,
                self::retry_after($response)
            );
        }
        $body = json_decode((string) $response->getBody());
        if (!is_object($body) || !isset($body->statements) || !is_array($body->statements)) {
            throw new http_exception('error_studylog', $status, 'invalid_json', 'invalid_response');
        }
        $more = null;
        if (isset($body->more) && is_string($body->more) && $body->more !== '') {
            // Copied verbatim, never modified [SPEC ML-9].
            $more = $body->more;
        }
        $consistent = $response->getHeaderLine('X-Experience-API-Consistent-Through');
        return [
            'statements' => array_values(array_filter($body->statements, 'is_object')),
            'more' => $more,
            'consistentthrough' => $consistent !== '' ? $consistent : null,
            'status' => $status,
        ];
    }

    /**
     * Fetch the question metadata for a delivery.
     *
     * @param string $deliveryid
     * @param bool $needinteraction ask for interaction_meta_list
     * @return array{status: int, json: ?string}
     * @throws http_exception on errors other than 406
     */
    public function fetch_metainfo(string $deliveryid, bool $needinteraction = true): array {
        $base = trim((string) config::get('mexcbt_metainfourl', ''));
        if ($base === '') {
            throw new http_exception('error_notconfigured', 0, 'mexcbt_metainfourl', 'notconfigured');
        }
        $params = ['delivery_id' => $deliveryid];
        if ($needinteraction) {
            $params['need_interaction'] = 'true';
        }
        $url = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $response = $this->get_with_token($url, fn() => $this->tokens->get_testmeta_token());
        $status = $response->getStatusCode();
        if ($status === 406) {
            return ['status' => 406, 'json' => null];
        }
        if ($status !== 200) {
            throw new http_exception(
                'error_metainfo',
                $status,
                self::short_error($response),
                (string) $status,
                self::retry_after($response)
            );
        }
        $json = (string) $response->getBody();
        if (!is_array(json_decode($json, true))) {
            throw new http_exception('error_metainfo', $status, 'invalid_json', 'invalid_response');
        }
        return ['status' => 200, 'json' => $json];
    }

    /**
     * GET with a bearer token; on 401 the token cache is cleared and the request retried once.
     *
     * @param string $url
     * @param callable $tokenfn returns the bearer token
     * @return ResponseInterface
     * @throws http_exception on a network error
     */
    private function get_with_token(string $url, callable $tokenfn): ResponseInterface {
        $http = $this->http ?? http_factory::create();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $headers = [
                'Accept' => 'application/json',
                'Accept-Encoding' => 'gzip',
                'Accept-Language' => 'ja',
                'Authorization' => 'Bearer ' . $tokenfn(),
                'Content-Type' => 'application/json',
                'X-Experience-API-Version' => self::XAPI_VERSION,
            ];
            try {
                $response = $http->get($url, ['headers' => $headers, 'decode_content' => true]);
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                throw new http_exception('error_studylog', 0, $e->getMessage(), 'network');
            }
            if ($response->getStatusCode() !== 401 || $attempt === 1) {
                return $response;
            }
            token_client::reset_cache();
        }
        return $response;
    }

    /**
     * A short, safe error detail from a response (an xAPI/OAuth "error" or "message", truncated).
     *
     * @param ResponseInterface $response
     * @return string
     */
    public static function short_error(ResponseInterface $response): string {
        $body = json_decode((string) $response->getBody(), true);
        $detail = '';
        if (is_array($body)) {
            foreach (['error', 'message', 'error_description'] as $key) {
                if (isset($body[$key]) && is_scalar($body[$key])) {
                    $detail = (string) $body[$key];
                    break;
                }
            }
        }
        if ($detail === '') {
            $detail = $response->getReasonPhrase();
        }
        return \core_text::substr(clean_param($detail, PARAM_TEXT), 0, 200);
    }

    /**
     * Seconds from a Retry-After header (delta-seconds form only).
     *
     * @param ResponseInterface $response
     * @return int|null
     */
    public static function retry_after(ResponseInterface $response): ?int {
        $value = trim($response->getHeaderLine('Retry-After'));
        return ctype_digit($value) ? (int) $value : null;
    }
}
