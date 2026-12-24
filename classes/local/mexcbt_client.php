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
 * Study logs (V6 p.65-69): GET /v2/xAPI/statements with headers
 * Accept-Encoding: gzip, Accept-Language: ja, Authorization: Bearer, X-Experience-API-Version: 1.0.3;
 * since is REQUIRED and inclusive, until is inclusive, limit 0 = server max (at most 1000).
 * The response's "more" is a full URL that MUST be used verbatim to continue.
 *
 * Every page URL, "more" included, must have the same scheme, host and port as the configured
 * study-log URL, and that URL must be https (http only for localhost). A "more" URL anywhere
 * else is refused before the Bearer token is sent with it. Its path and query are still used
 * verbatim.
 *
 * Question metadata (V6 p.70-77): GET getMetaInfo?delivery_id=…&need_interaction=true,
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
            throw new \coding_exception('MEXCBT requires the since parameter (V6 p.66).');
        }
        $base = self::studylog_base();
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
     * @throws http_exception also when the URL is not on the study-log URL's scheme, host and port
     */
    public function fetch_page(string $url): array {
        self::require_same_origin($url, self::studylog_base());
        $response = $this->get_with_token($url, fn() => $this->tokens->get_studylog_token(), 'error_studylog');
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
        $body = json_decode(http_factory::read_body($response, http_factory::MAX_BODY));
        if (!is_object($body) || !isset($body->statements) || !is_array($body->statements)) {
            throw new http_exception('error_studylog', $status, 'invalid_json', 'invalid_response');
        }
        $more = null;
        if (isset($body->more) && is_string($body->more) && $body->more !== '') {
            // Copied verbatim, never modified (V6 p.65-69). A relative IRL (the usual xAPI form) is
            // resolved against the study-log URL's origin; fetch_page() checks the origin.
            $more = $body->more;
            if (str_starts_with($more, '/') && !str_starts_with($more, '//')) {
                $base = parse_url(self::studylog_base());
                $more = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '') . $more;
            }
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
        config::require_secure_url($base, 'mexcbt_metainfourl');
        $params = ['delivery_id' => $deliveryid];
        if ($needinteraction) {
            $params['need_interaction'] = 'true';
        }
        $url = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $response = $this->get_with_token($url, fn() => $this->tokens->get_testmeta_token(), 'error_metainfo');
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
        $json = http_factory::read_body($response, http_factory::MAX_BODY);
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
     * @param string $errorkey lang string for a network error (error_studylog or error_metainfo)
     * @return ResponseInterface
     * @throws http_exception on a network error
     */
    private function get_with_token(string $url, callable $tokenfn, string $errorkey): ResponseInterface {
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
                $response = $http->get(
                    $url,
                    ['headers' => $headers, 'decode_content' => true] + http_factory::size_options(http_factory::MAX_BODY)
                );
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                throw http_factory::size_failure($e) ?? new http_exception($errorkey, 0, $e->getMessage(), 'network');
            }
            if ($response->getStatusCode() !== 401 || $attempt === 1) {
                return $response;
            }
            token_client::reset_cache();
        }
        return $response;
    }

    /**
     * The configured study-log URL, checked for https.
     *
     * @return string
     * @throws http_exception when it is empty or not https
     */
    private static function studylog_base(): string {
        $base = trim((string) config::get('mexcbt_studylogurl', ''));
        if ($base === '') {
            throw new http_exception('error_notconfigured', 0, 'mexcbt_studylogurl', 'notconfigured');
        }
        config::require_secure_url($base, 'mexcbt_studylogurl');
        return $base;
    }

    /**
     * scheme://host[:port] of a URL, lower-case, with the default port made explicit.
     *
     * @param string $url
     * @return string '' when the URL has no scheme or host
     */
    public static function origin(string $url): string {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : ($scheme === 'http' ? 80 : 0));
        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }

    /**
     * Refuse a page URL whose scheme, host or port differs from the study-log URL's.
     *
     * @param string $url
     * @param string $base the configured study-log URL
     * @return void
     * @throws http_exception
     */
    private static function require_same_origin(string $url, string $base): void {
        $origin = self::origin($url);
        if ($origin === '' || $origin !== self::origin($base)) {
            throw new http_exception('error_morehost', 0, 'more_host_mismatch', 'more_host_mismatch');
        }
    }

    /**
     * A short, safe error detail from a response (an xAPI/OAuth "error" or "message", truncated).
     *
     * @param ResponseInterface $response
     * @return string
     */
    public static function short_error(ResponseInterface $response): string {
        try {
            $body = json_decode(http_factory::read_body($response, http_factory::MAX_SMALL_BODY), true);
        } catch (http_exception $e) {
            $body = null;
        }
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
