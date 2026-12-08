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

use Firebase\JWT\JWT;

/**
 * Signs the RFC 7523 client assertion for the MEXCBT token endpoint.
 *
 * V6 requires the study-log client assertion to use the same RSA key pair as LTI
 * (V6 p.60-61), so when mod_mexcbt is installed the assertion is signed by
 * \mod_mexcbt\platform::sign_client_assertion() and this plugin never holds that key.
 * mod_mexcbt owns the portal's LTI platform key, so MEXCBT sees one JWKS URL for both the
 * LTI launch and the study-log API. Without mod_mexcbt the
 * plugin falls back to its own key pair, generated at install and published at certs.php,
 * with iss = sub = $CFG->wwwroot.
 *
 * ensure_fallback_key() is adapted from mod_lti_verify_private_key() (mod/lti/upgradelib.php)
 * and get_fallback_jwks() from \mod_lti\local\ltiopenid\jwks_helper::get_jwks().
 *
 * @package    tool_eportal_xapi
 * @copyright  2019 Damyon Wiese
 * @copyright  2020 Claude Vervoort (Cengage)
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assertion_signer {
    /** @var string Key source: mod_mexcbt's LTI platform key. */
    public const SOURCE_MEXCBT = 'mexcbt';

    /** @var string Key source: this plugin's own fallback key. */
    public const SOURCE_FALLBACK = 'fallback';

    /** @var int Assertion lifetime in seconds. */
    public const LIFETIME = 300;

    /** @var bool Whether mod_mexcbt signs. */
    private bool $usemexcbt;

    /** @var bool|null Source forced by unit tests for every new signer. */
    private static ?bool $forcedfortesting = null;

    /**
     * Constructor.
     *
     * @param bool|null $usemexcbt null = auto-detect mod_mexcbt; true/false forces a source (tests)
     */
    public function __construct(?bool $usemexcbt = null) {
        $this->usemexcbt = $usemexcbt ?? self::$forcedfortesting ?? self::mexcbt_available();
    }

    /**
     * Force the key source of every signer created afterwards (unit tests only; null = auto).
     *
     * @param bool|null $usemexcbt
     * @return void
     */
    public static function force_source_for_testing(?bool $usemexcbt): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('force_source_for_testing() is only available in unit tests.');
        }
        self::$forcedfortesting = $usemexcbt;
    }

    /**
     * Whether mod_mexcbt's platform API is installed (an optional dependency).
     *
     * @return bool
     */
    public static function mexcbt_available(): bool {
        return \core\plugin_manager::instance()->get_plugin_info('mod_mexcbt') !== null
            && class_exists('\mod_mexcbt\platform');
    }

    /**
     * Which key signs the assertions.
     *
     * @return string SOURCE_MEXCBT or SOURCE_FALLBACK
     */
    public function get_source(): string {
        return $this->usemexcbt ? self::SOURCE_MEXCBT : self::SOURCE_FALLBACK;
    }

    /**
     * The issuer (iss = sub) of the assertion.
     *
     * @return string
     */
    public function get_issuer(): string {
        global $CFG;
        if ($this->usemexcbt) {
            return \mod_mexcbt\platform::get_issuer();
        }
        return $CFG->wwwroot;
    }

    /**
     * Sign a client assertion for an audience (the token endpoint URL).
     *
     * Claims (V6 p.61, p.64): iss = sub = issuer, aud, iat, exp, jti.
     *
     * @param string $audience the token endpoint URL
     * @return string compact JWS
     */
    public function sign(string $audience): string {
        if ($this->usemexcbt) {
            return \mod_mexcbt\platform::sign_client_assertion($audience, self::LIFETIME);
        }
        self::ensure_fallback_key();
        $now = time();
        $payload = [
            'iss' => $this->get_issuer(),
            'sub' => $this->get_issuer(),
            'aud' => $audience,
            'iat' => $now,
            'exp' => $now + self::LIFETIME,
            'jti' => bin2hex(random_bytes(16)),
        ];
        $key = get_config('tool_eportal_xapi', 'privatekey');
        $kid = get_config('tool_eportal_xapi', 'kid');
        return JWT::encode($payload, $key, 'RS256', $kid);
    }

    /**
     * Generate the fallback RSA 2048 key pair if none exists yet.
     *
     * @return void
     * @throws \moodle_exception if openssl cannot create a key
     */
    public static function ensure_fallback_key(): void {
        if (!empty(get_config('tool_eportal_xapi', 'privatekey'))) {
            return;
        }
        $res = openssl_pkey_new([
            'digest_alg' => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $privatekey = '';
        if ($res === false || !openssl_pkey_export($res, $privatekey) || empty($privatekey)) {
            throw new \moodle_exception('error_opensslkey', 'tool_eportal_xapi');
        }
        set_config('kid', bin2hex(random_bytes(10)), 'tool_eportal_xapi');
        set_config('privatekey', $privatekey, 'tool_eportal_xapi');
    }

    /**
     * The fallback key's public JWKS (served by certs.php).
     *
     * @return array{keys: array<int, array<string, string>>}
     */
    public static function get_fallback_jwks(): array {
        $jwks = ['keys' => []];
        $privatekey = get_config('tool_eportal_xapi', 'privatekey');
        if (empty($privatekey)) {
            return $jwks;
        }
        $res = openssl_pkey_get_private($privatekey);
        $details = $res ? openssl_pkey_get_details($res) : false;
        if (!$details || !isset($details['rsa']['e']) || !isset($details['rsa']['n'])) {
            return $jwks;
        }
        $jwks['keys'][] = [
            'kty' => 'RSA',
            'alg' => 'RS256',
            'kid' => (string) get_config('tool_eportal_xapi', 'kid'),
            'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
            'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
            'use' => 'sig',
        ];
        return $jwks;
    }

    /**
     * The fallback key's public key in PEM form (for tests and the admin page).
     *
     * @return string|null
     */
    public static function get_fallback_public_key(): ?string {
        $privatekey = get_config('tool_eportal_xapi', 'privatekey');
        if (empty($privatekey)) {
            return null;
        }
        $res = openssl_pkey_get_private($privatekey);
        $details = $res ? openssl_pkey_get_details($res) : false;
        return $details['key'] ?? null;
    }
}
