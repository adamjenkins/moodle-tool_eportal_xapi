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

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use tool_eportal_xapi\local\assertion_signer;
use tool_eportal_xapi\local\http_exception;
use tool_eportal_xapi\local\token_client;

/**
 * Tests for the MEXCBT token client and the client assertion (V6 p.60-64).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(token_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(assertion_signer::class)]
final class token_client_test extends \advanced_testcase {
    /** @var \ArrayObject Request history. */
    private \ArrayObject $history;

    /**
     * Common setup: configuration and a fresh token cache.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        token_client::reset_cache();
        set_config('mexcbt_tokenurl', 'https://mexcbt.example/api/Lti/AccessToken/{portalid}', 'tool_eportal_xapi');
        set_config('portalid', 'portal-0001', 'tool_eportal_xapi');
        assertion_signer::ensure_fallback_key();
    }

    /**
     * A client whose HTTP calls are answered by $responses.
     *
     * @param Response[] $responses
     * @return token_client
     */
    private function client(array $responses): token_client {
        $this->history = new \ArrayObject();
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $http = new \core\http_client(['handler' => $stack, 'http_errors' => false]);
        return new token_client(new assertion_signer(false), $http);
    }

    /**
     * The request carries a correct RFC 7523 assertion: iss = sub = issuer, aud = token URL, jti, exp.
     */
    public function test_assertion_claims(): void {
        global $CFG;
        $client = $this->client([new Response(
            200,
            ['Content-Type' => 'application/json'],
            '{"access_token":"tok-1","token_type":"Bearer","expires_in":3600}'
        )]);

        $token = $client->get_studylog_token();
        $this->assertSame('tok-1', $token);
        $this->assertCount(1, $this->history);

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://mexcbt.example/api/Lti/AccessToken/portal-0001', (string) $request->getUri());
        parse_str((string) $request->getBody(), $form);
        $this->assertSame('client_credentials', $form['grant_type']);
        $this->assertSame('urn:ietf:params:oauth:client-assertion-type:jwt-bearer', $form['client_assertion_type']);
        // Both scopes are requested together by default (V6 p.61 and p.70 pair them differently).
        $scopes = explode(' ', $form['scope']);
        $this->assertContains('https://mexcbt.mext.go.jp/auth/scope/studylog.readonly', $scopes);
        $this->assertContains('https://mexcbt.mext.go.jp/auth/scope/testmeta.readonly', $scopes);

        $headers = new \stdClass();
        $claims = JWT::decode(
            $form['client_assertion'],
            new Key(assertion_signer::get_fallback_public_key(), 'RS256'),
            $headers
        );
        $this->assertSame($CFG->wwwroot, $claims->iss);
        $this->assertSame($CFG->wwwroot, $claims->sub);
        $this->assertSame('https://mexcbt.example/api/Lti/AccessToken/portal-0001', $claims->aud);
        $this->assertNotEmpty($claims->jti);
        $this->assertSame(assertion_signer::LIFETIME, $claims->exp - $claims->iat);
        $this->assertSame(get_config('tool_eportal_xapi', 'kid'), $headers->kid);
    }

    /**
     * Tokens are cached for the process; with requestbothscopes one token serves both APIs.
     */
    public function test_token_cached(): void {
        $client = $this->client([new Response(200, [], '{"access_token":"tok-2","token_type":"bearer"}')]);
        $this->assertSame('tok-2', $client->get_studylog_token());
        $this->assertSame('tok-2', $client->get_testmeta_token());
        $this->assertCount(1, $this->history);
    }

    /**
     * Only the asked-for scope is requested when requestbothscopes is off.
     */
    public function test_single_scope(): void {
        set_config('requestbothscopes', 0, 'tool_eportal_xapi');
        $client = $this->client([new Response(200, [], '{"access_token":"tok-3"}')]);
        $client->get_testmeta_token();
        parse_str((string) $this->history[0]['request']->getBody(), $form);
        $this->assertSame('https://mexcbt.mext.go.jp/auth/scope/testmeta.readonly', $form['scope']);
    }

    /**
     * 400 {"error":"invalid_request"} [V6 p.63] is reported with its status and error code.
     */
    public function test_400_invalid_request(): void {
        $client = $this->client([new Response(
            400,
            ['Content-Type' => 'application/json;charset=UTF-8'],
            '{"error":"invalid_request"}'
        )]);
        try {
            $client->get_studylog_token();
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame(400, $e->httpstatus);
            $this->assertSame('invalid_request', $e->errorcode2);
            $this->assertFalse($e->is_transient());
        }
    }

    /**
     * 401 (expired JWT) is reported as such.
     */
    public function test_401_expired(): void {
        $client = $this->client([new Response(401, [], '')]);
        try {
            $client->get_studylog_token();
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame(401, $e->httpstatus);
            $this->assertStringContainsString('expired_or_invalid_assertion', $e->getMessage());
        }
    }

    /**
     * Without a portal id the {portalid} placeholder cannot be filled: not configured, no request sent.
     */
    public function test_not_configured(): void {
        set_config('portalid', '', 'tool_eportal_xapi');
        if (assertion_signer::mexcbt_available()) {
            set_config('portalid', '', 'mod_mexcbt');
        }
        $client = $this->client([]);
        try {
            $client->get_studylog_token();
            $this->fail('Expected an http_exception');
        } catch (http_exception $e) {
            $this->assertSame('notconfigured', $e->errorcode2);
        }
        $this->assertCount(0, $this->history);
    }

    /**
     * A token response larger than the limit is refused while it is read, even when the server
     * sends no Content-Length (chunked or compressed responses).
     */
    public function test_token_response_over_size_limit_refused(): void {
        $padding = str_repeat('x', \tool_eportal_xapi\local\http_factory::MAX_SMALL_BODY);
        $client = $this->client([new Response(
            200,
            [],
            '{"access_token":"tok-1","token_type":"Bearer","expires_in":3600,"padding":"' . $padding . '"}'
        )]);
        try {
            $client->get_studylog_token();
            $this->fail('Expected an http_exception for a response over the size limit');
        } catch (http_exception $e) {
            $this->assertSame('response_too_large', $e->errorcode2);
        }
    }

    /**
     * The fallback JWKS publishes the key that verifies the assertion.
     */
    public function test_fallback_jwks(): void {
        $jwks = assertion_signer::get_fallback_jwks();
        $this->assertCount(1, $jwks['keys']);
        $key = $jwks['keys'][0];
        $this->assertSame('RSA', $key['kty']);
        $this->assertSame('RS256', $key['alg']);
        $this->assertSame('sig', $key['use']);
        $this->assertSame(get_config('tool_eportal_xapi', 'kid'), $key['kid']);

        $jwt = (new assertion_signer(false))->sign('https://aud.example/token');
        $decoded = JWT::decode($jwt, \Firebase\JWT\JWK::parseKeySet($jwks));
        $this->assertSame('https://aud.example/token', $decoded->aud);
    }
}
