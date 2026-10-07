// This file is part of eportal-fixtures.
//
// eportal-fixtures is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// eportal-fixtures is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with eportal-fixtures.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_eportal_xapi\local;

use core\http_client;
use GuzzleHttp\HandlerStack;

/**
 * Creates the HTTP clients used to talk to MEXCBT and the LRS.
 *
 * Production clients are plain \core\http_client instances, so Moodle's curl security
 * (blocked hosts, allowed ports) and proxy settings apply. PHPUnit can inject a Guzzle
 * handler stack (a MockHandler plus history) so no test ever reaches the network.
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
