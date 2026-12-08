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

namespace tool_eportal_xapi\admin;

/**
 * Tests for the https-only URL setting.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(setting_secureurl::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_eportal_xapi\local\config::class)]
final class setting_secureurl_test extends \advanced_testcase {
    /**
     * Load the admin library.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
    }

    /**
     * Values and whether they are accepted.
     *
     * @return array
     */
    public static function url_provider(): array {
        return [
            'empty' => ['', true],
            'https' => ['https://lrs.example/xapi/', true],
            'http remote' => ['http://lrs.example/xapi/', false],
            'http localhost' => ['http://localhost:8302/xapi/', true],
            'http 127.0.0.1' => ['http://127.0.0.1:8302/xapi/', true],
            'http lookalike' => ['http://127.0.0.1.example/xapi/', false],
        ];
    }

    /**
     * https only, http for localhost.
     *
     * @param string $value
     * @param bool $accepted
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('url_provider')]
    public function test_validate(string $value, bool $accepted): void {
        $setting = new setting_secureurl('tool_eportal_xapi/lrs_endpoint', 'LRS endpoint', '', '', PARAM_URL);
        $result = $setting->validate($value);
        if ($accepted) {
            $this->assertTrue($result);
        } else {
            $this->assertSame(get_string('error_insecureurlsetting', 'tool_eportal_xapi'), $result);
        }
    }
}
