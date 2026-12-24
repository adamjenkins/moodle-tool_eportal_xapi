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
 * Typed access to the plugin settings.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /**
     * @var string Default study-log scope (V6 p.70). The scope table on V6 p.61 pairs the two scope
     * strings the other way round; the names suggest p.61 is swapped, so both are configurable.
     */
    public const DEFAULT_SCOPE_STUDYLOG = 'https://mexcbt.mext.go.jp/auth/scope/studylog.readonly';

    /** @var string Default question-metadata scope (V6 p.70; see DEFAULT_SCOPE_STUDYLOG). */
    public const DEFAULT_SCOPE_TESTMETA = 'https://mexcbt.mext.go.jp/auth/scope/testmeta.readonly';

    /** @var int Maximum statements per study-log page (V6 p.65-69). */
    public const MAX_PAGE = 1000;

    /**
     * Read one setting.
     *
     * @param string $name
     * @param mixed $default value when unset or ''
     * @return mixed
     */
    public static function get(string $name, mixed $default = ''): mixed {
        $value = get_config('tool_eportal_xapi', $name);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return $value;
    }

    /**
     * Read a secret setting (lrs_password, lrs_clientsecret), decrypted.
     *
     * The settings page stores these encrypted with \core\encryption (admin\setting_secret), and
     * the 2026122400 upgrade step encrypted values saved before. A value that is not in the
     * encrypted format (set in config.php or with admin/cli/cfg.php) is used as it is.
     *
     * @param string $name
     * @return string '' when unset
     * @throws http_exception when the value cannot be decrypted (for example the site's
     *     encryption key changed); the admin must enter the secret again
     */
    public static function get_secret(string $name): string {
        $value = (string) self::get($name, '');
        if ($value === '' || !self::is_encrypted($value)) {
            return $value;
        }
        try {
            return \core\encryption::decrypt($value);
        } catch (\moodle_exception $e) {
            throw new http_exception('error_secretdecrypt', 0, $name, 'secret_decrypt');
        }
    }

    /**
     * Whether a stored value is in \core\encryption's format ("<method>:<base64>").
     *
     * @param string $value
     * @return bool
     */
    public static function is_encrypted(string $value): bool {
        return str_starts_with($value, \core\encryption::METHOD_SODIUM . ':');
    }

    /**
     * Master switch for both sync tasks.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) self::get('enabled', 0);
    }

    /**
     * Whether LRS forwarding is on.
     *
     * @return bool
     */
    public static function lrs_enabled(): bool {
        return (bool) self::get('lrs_enabled', 0);
    }

    /**
     * The 学習eポータル識別子: mod_mexcbt's portalid, else this plugin's own setting.
     *
     * @return string
     */
    public static function get_portal_id(): string {
        if (assertion_signer::mexcbt_available()) {
            $id = (string) \mod_mexcbt\platform::get_portal_id();
            if ($id !== '') {
                return $id;
            }
        }
        return trim((string) self::get('portalid', ''));
    }

    /**
     * The MEXCBT token URL with the {portalid} placeholder replaced (V6 p.62).
     *
     * @return string '' when not configured
     */
    public static function get_token_url(): string {
        $url = trim((string) self::get('mexcbt_tokenurl', ''));
        if ($url === '') {
            return '';
        }
        if (str_contains($url, '{portalid}')) {
            $portalid = self::get_portal_id();
            if ($portalid === '') {
                return '';
            }
            $url = str_replace('{portalid}', rawurlencode($portalid), $url);
        }
        return $url;
    }

    /**
     * The study-log scope.
     *
     * @return string
     */
    public static function scope_studylog(): string {
        return trim((string) self::get('scope_studylog', self::DEFAULT_SCOPE_STUDYLOG));
    }

    /**
     * The question-metadata scope.
     *
     * @return string
     */
    public static function scope_testmeta(): string {
        return trim((string) self::get('scope_testmeta', self::DEFAULT_SCOPE_TESTMETA));
    }

    /**
     * The limit parameter: 0 = server maximum; never above 1000.
     *
     * @return int
     */
    public static function page_limit(): int {
        $limit = (int) self::get('pagelimit', 0);
        if ($limit <= 0) {
            return 0;
        }
        return min($limit, self::MAX_PAGE);
    }

    /**
     * Statements per LRS POST.
     *
     * @return int
     */
    public static function forward_batch_size(): int {
        return max(1, min(1000, (int) self::get('forwardbatchsize', 100)));
    }

    /**
     * The first since value for the live cursor.
     *
     * @return string ISO 8601 ms UTC
     */
    public static function initial_since(): string {
        $value = trim((string) self::get('initialsince', ''));
        if ($value === '' || cursor::parse_time($value) === null) {
            return cursor::format_time(time() - 30 * DAYSECS);
        }
        return $value;
    }

    /**
     * The validator short names (or class names) in use.
     *
     * @return string[]
     */
    public static function validator_names(): array {
        $raw = (string) self::get('validators', 'actor_uuid');
        return array_values(array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== ''));
    }

    /** @var string[] Hosts that may be reached over plain http (the local test mocks). */
    public const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1'];

    /**
     * Whether a URL is safe to send credentials to: https, or http to this machine only.
     *
     * Tokens, the client assertion and the LRS passwords travel in request headers and bodies,
     * so a plain-http URL would expose them on the network.
     *
     * @param string $url
     * @return bool
     */
    public static function is_secure_url(string $url): bool {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }
        $host = strtolower(trim($parts['host'], '[]'));
        return $scheme === 'http' && in_array($host, self::LOCAL_HOSTS, true);
    }

    /**
     * Refuse a URL that is not https (http is allowed for localhost only).
     *
     * @param string $url
     * @param string $setting the setting it came from, shown in the error
     * @return void
     * @throws http_exception
     */
    public static function require_secure_url(string $url, string $setting): void {
        if (!self::is_secure_url($url)) {
            throw new http_exception('error_insecureurl', 0, $setting, 'insecure_url');
        }
    }
}
