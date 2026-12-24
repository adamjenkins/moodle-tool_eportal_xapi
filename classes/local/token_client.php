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

/**
 * OAuth 2.0 client-credentials token client for the MEXCBT study-log and metadata APIs.
 *
 * Request (V6 p.62-63; RFC 7523 §2.2): POST
 * grant_type=client_credentials, client_assertion_type=urn:ietf:params:oauth:client-assertion-type:jwt-bearer,
 * client_assertion=<signed JWT>, scope=<space-separated scopes>. The parameter table on V6 p.62
 * leaves out client_assertion itself; RFC 7523 §2.2 requires it with client_assertion_type.
 * Errors: 400 {"error":"invalid_request"}, 401 (expired JWT).
 *
 * Tokens are cached in memory for the life of the process (a cron task run).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token_client {
    /** @var string The JWT bearer client assertion type. */
    public const ASSERTION_TYPE = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';

    /** @var int Seconds subtracted from expires_in so a token is never used at its edge. */
    private const EXPIRY_MARGIN = 60;

    /** @var array<string, array{token: string, expires: int}> Cache keyed by scope. */
    private static array $cache = [];

    /** @var assertion_signer */
    private assertion_signer $signer;

    /** @var http_client|null */
    private ?http_client $http;

    /**
     * Constructor.
     *
     * @param assertion_signer|null $signer
     * @param http_client|null $http
     */
    public function __construct(?assertion_signer $signer = null, ?http_client $http = null) {
        $this->signer = $signer ?? new assertion_signer();
        $this->http = $http;
    }

    /**
     * Bearer token for the study-log scope.
     *
     * @return string
     */
    public function get_studylog_token(): string {
        return $this->get_token(config::scope_studylog());
    }

    /**
     * Bearer token for the question-metadata scope.
     *
     * @return string
     */
    public function get_testmeta_token(): string {
        return $this->get_token(config::scope_testmeta());
    }

    /**
     * A token valid for $scope, from the cache or a new request.
     *
     * When requestbothscopes is on, both scopes are asked for in one request and the token is
     * cached for both: the scope table on V6 p.61 pairs the scopes differently from V6 p.70, so
     * this works whichever page is right.
     *
     * @param string $scope
     * @return string
     * @throws http_exception
     */
    public function get_token(string $scope): string {
        if (isset(self::$cache[$scope]) && self::$cache[$scope]['expires'] > time()) {
            return self::$cache[$scope]['token'];
        }
        $scopes = [$scope];
        if (config::get('requestbothscopes', 1)) {
            $scopes = array_values(array_unique([config::scope_studylog(), config::scope_testmeta(), $scope]));
        }
        $result = $this->request_token($scopes);
        foreach ($scopes as $s) {
            self::$cache[$s] = $result;
        }
        return $result['token'];
    }

    /**
     * Forget cached tokens (after a 401 from a resource server, and in tests).
     *
     * @return void
     */
    public static function reset_cache(): void {
        self::$cache = [];
    }

    /**
     * POST to the token endpoint.
     *
     * @param string[] $scopes
     * @return array{token: string, expires: int}
     * @throws http_exception
     */
    public function request_token(array $scopes): array {
        $url = config::get_token_url();
        if ($url === '') {
            throw new http_exception('error_notconfigured', 0, 'mexcbt_tokenurl', 'notconfigured');
        }
        config::require_secure_url($url, 'mexcbt_tokenurl');
        $form = [
            'grant_type' => 'client_credentials',
            'client_assertion_type' => self::ASSERTION_TYPE,
            'client_assertion' => $this->signer->sign($url),
            'scope' => implode(' ', $scopes),
        ];
        $http = $this->http ?? http_factory::create();
        try {
            $response = $http->post($url, [
                'form_params' => $form,
                'headers' => ['Accept' => 'application/json'],
            ] + http_factory::size_options(http_factory::MAX_SMALL_BODY));
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw http_factory::size_failure($e) ?? new http_exception('error_token', 0, $e->getMessage(), 'network');
        }
        $status = $response->getStatusCode();
        $body = json_decode(http_factory::read_body($response, http_factory::MAX_SMALL_BODY), true);
        if ($status !== 200) {
            $error = is_array($body) && isset($body['error']) ? clean_param((string) $body['error'], PARAM_ALPHANUMEXT) : '';
            $detail = $status === 401 ? 'expired_or_invalid_assertion' : $error;
            throw new http_exception('error_token', $status, $detail, $error);
        }
        if (!is_array($body) || empty($body['access_token']) || !is_string($body['access_token'])) {
            throw new http_exception('error_token', $status, 'no_access_token', 'invalid_response');
        }
        if (isset($body['token_type']) && strcasecmp((string) $body['token_type'], 'bearer') !== 0) {
            throw new http_exception('error_token', $status, 'token_type', 'invalid_response');
        }
        // The expires_in field is OPTIONAL; MEXCBT documents one hour (V6 p.62-63).
        $expiresin = isset($body['expires_in']) ? (int) $body['expires_in'] : HOURSECS;
        return [
            'token' => $body['access_token'],
            'expires' => time() + max(0, $expiresin - self::EXPIRY_MARGIN),
        ];
    }
}
