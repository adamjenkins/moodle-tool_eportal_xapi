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
use Psr\Http\Message\ResponseInterface;

/**
 * xAPI 1.0.3 client for the LRS: POSTs statement batches (V6 p.43, p.80; xAPI 1.0.3 Communication §2.1).
 *
 * Auth: OAuth 2.0 client credentials (client_secret_basic), which the standard model requires
 * between the portal and the LRS (V6 p.102, 4.1.2), or HTTP Basic for LRS stubs. Only the
 * Statement resource is ever written: never State, Agents, Activities or profiles (V6 p.104,
 * 4.1.4). The endpoint and token URLs must be https (http only for localhost).
 *
 * Batch handling: 200 = every statement stored. 400 or 409 on a batch = fall back to one PUT per
 * statement so a single bad or already-stored statement cannot block the rest. On a PUT,
 * 204/200 = stored and 409 = that id already exists in the LRS, which counts as sent.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lrs_client {
    /** @var string The xAPI version we speak. */
    public const XAPI_VERSION = '1.0.3';

    /** @var array{token: string, expires: int}|null Cached LRS OAuth2 token. */
    private static ?array $token = null;

    /** @var http_client|null */
    private ?http_client $http;

    /**
     * Constructor.
     *
     * @param http_client|null $http
     */
    public function __construct(?http_client $http = null) {
        $this->http = $http;
    }

    /**
     * The statements resource URL: endpoint (ending /xapi/) + "statements".
     *
     * @return string
     * @throws http_exception when not configured
     */
    public function statements_url(): string {
        $base = trim((string) config::get('lrs_endpoint', ''));
        if ($base === '') {
            throw new http_exception('error_notconfigured', 0, 'lrs_endpoint', 'notconfigured');
        }
        config::require_secure_url($base, 'lrs_endpoint');
        return rtrim($base, '/') . '/statements';
    }

    /**
     * Send statements.
     *
     * @param \stdClass[] $statements keyed by statement id
     * @return array<string, array{ok: bool, permanent: bool, note: ?string}> keyed by statement id
     * @throws http_exception on auth, network, 429 or 5xx failures (nothing was decided)
     */
    public function send(array $statements): array {
        if (!$statements) {
            return [];
        }
        $response = $this->request('POST', $this->statements_url(), array_values($statements));
        $status = $response->getStatusCode();
        if ($status === 200 || $status === 204) {
            return array_map(fn() => ['ok' => true, 'permanent' => false, 'note' => null], $statements);
        }
        if ($status === 400 || $status === 409) {
            $results = [];
            foreach ($statements as $id => $statement) {
                $results[$id] = $this->put_one((string) $id, $statement);
            }
            return $results;
        }
        throw self::failure($response);
    }

    /**
     * PUT one statement.
     *
     * @param string $id
     * @param \stdClass $statement
     * @return array{ok: bool, permanent: bool, note: ?string}
     * @throws http_exception on auth, network, 429 or 5xx failures
     */
    public function put_one(string $id, \stdClass $statement): array {
        $url = $this->statements_url() . '?' . http_build_query(['statementId' => $id], '', '&', PHP_QUERY_RFC3986);
        $response = $this->request('PUT', $url, $statement);
        $status = $response->getStatusCode();
        if ($status === 204 || $status === 200) {
            return ['ok' => true, 'permanent' => false, 'note' => null];
        }
        if ($status === 409) {
            return ['ok' => true, 'permanent' => false, 'note' => 'lrs_conflict_already_stored'];
        }
        if ($status >= 400 && $status < 500 && $status !== 401 && $status !== 403 && $status !== 429) {
            return ['ok' => false, 'permanent' => true,
                'note' => 'HTTP ' . $status . ' ' . mexcbt_client::short_error($response)];
        }
        throw self::failure($response);
    }

    /**
     * Send one request with auth; a 401 with OAuth2 refreshes the token once.
     *
     * @param string $method
     * @param string $url
     * @param mixed $body JSON-encodable body
     * @return ResponseInterface
     * @throws http_exception on a network error or when auth cannot be built
     */
    private function request(string $method, string $url, mixed $body): ResponseInterface {
        $http = $this->http ?? http_factory::create();
        $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $headers = [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Experience-API-Version' => self::XAPI_VERSION,
                'Authorization' => $this->authorization($attempt > 0),
            ];
            try {
                $response = $http->request(
                    $method,
                    $url,
                    ['headers' => $headers, 'body' => $json] + http_factory::size_options(http_factory::MAX_SMALL_BODY)
                );
            } catch (\GuzzleHttp\Exception\GuzzleException $e) {
                throw http_factory::size_failure($e) ?? new http_exception('error_lrs', 0, $e->getMessage(), 'network');
            }
            if ($response->getStatusCode() !== 401 || $attempt === 1 || config::get('lrs_authtype', 'oauth2') !== 'oauth2') {
                return $response;
            }
        }
        return $response;
    }

    /**
     * The Authorization header value.
     *
     * @param bool $refresh ignore the cached OAuth2 token
     * @return string
     * @throws http_exception
     */
    private function authorization(bool $refresh): string {
        if (config::get('lrs_authtype', 'oauth2') === 'basic') {
            $user = (string) config::get('lrs_username', '');
            $pass = config::get_secret('lrs_password');
            if ($user === '') {
                throw new http_exception('error_notconfigured', 0, 'lrs_username', 'notconfigured');
            }
            return 'Basic ' . base64_encode($user . ':' . $pass);
        }
        return 'Bearer ' . $this->oauth_token($refresh);
    }

    /**
     * OAuth 2.0 client credentials with client_secret_basic.
     *
     * @param bool $refresh
     * @return string
     * @throws http_exception
     */
    private function oauth_token(bool $refresh): string {
        if (!$refresh && self::$token !== null && self::$token['expires'] > time()) {
            return self::$token['token'];
        }
        $url = trim((string) config::get('lrs_tokenurl', ''));
        $clientid = (string) config::get('lrs_clientid', '');
        $secret = config::get_secret('lrs_clientsecret');
        if ($url === '' || $clientid === '') {
            throw new http_exception('error_notconfigured', 0, 'lrs_tokenurl', 'notconfigured');
        }
        config::require_secure_url($url, 'lrs_tokenurl');
        $form = ['grant_type' => 'client_credentials'];
        $scope = trim((string) config::get('lrs_scope', ''));
        if ($scope !== '') {
            $form['scope'] = $scope;
        }
        $http = $this->http ?? http_factory::create();
        try {
            // RFC 6749 §2.3.1: form-urlencode the id and secret before Basic encoding.
            $basic = base64_encode(urlencode($clientid) . ':' . urlencode($secret));
            $response = $http->post($url, [
                'form_params' => $form,
                'headers' => ['Authorization' => 'Basic ' . $basic, 'Accept' => 'application/json'],
            ] + http_factory::size_options(http_factory::MAX_SMALL_BODY));
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw http_factory::size_failure($e) ?? new http_exception('error_lrstoken', 0, $e->getMessage(), 'network');
        }
        $body = json_decode(http_factory::read_body($response, http_factory::MAX_SMALL_BODY), true);
        if ($response->getStatusCode() !== 200 || !is_array($body) || empty($body['access_token'])) {
            throw new http_exception(
                'error_lrstoken',
                $response->getStatusCode(),
                mexcbt_client::short_error($response),
                'token',
                mexcbt_client::retry_after($response)
            );
        }
        $expiresin = isset($body['expires_in']) ? (int) $body['expires_in'] : HOURSECS;
        self::$token = ['token' => (string) $body['access_token'], 'expires' => time() + max(0, $expiresin - 60)];
        return self::$token['token'];
    }

    /**
     * Forget the cached LRS token (tests).
     *
     * @return void
     */
    public static function reset_cache(): void {
        self::$token = null;
    }

    /**
     * Exception for a response that decides nothing.
     *
     * @param ResponseInterface $response
     * @return http_exception
     */
    private static function failure(ResponseInterface $response): http_exception {
        return new http_exception(
            'error_lrs',
            $response->getStatusCode(),
            mexcbt_client::short_error($response),
            (string) $response->getStatusCode(),
            mexcbt_client::retry_after($response)
        );
    }
}
