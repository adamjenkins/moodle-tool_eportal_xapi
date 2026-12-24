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

use tool_eportal_xapi\validator\actor_uuid;
use tool_eportal_xapi\validator\registry;

/**
 * Tests for the statement validators (V6 p.85 2.3.1.2, p.104 4.1.4).
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(actor_uuid::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(registry::class)]
final class validator_test extends \advanced_testcase {
    /**
     * A statement with the given actor.
     *
     * @param array $actor
     * @return \stdClass
     */
    private static function statement(array $actor): \stdClass {
        return json_decode(json_encode(['id' => '11111111-2222-4333-8444-555555555555', 'actor' => $actor]));
    }

    /**
     * Data for test_actor_uuid.
     *
     * @return array
     */
    public static function actor_provider(): array {
        $account = ['homePage' => 'https://example.platform.jp', 'name' => '1fcdd088-66fc-11ec-b362-ebfd340b9cee'];
        return [
            'account UUID accepted' => [['objectType' => 'Agent', 'account' => $account], null],
            'mbox rejected' => [['objectType' => 'Agent', 'mbox' => 'mailto:a@example.jp'], 'actor_personal_data:mbox'],
            'mbox with account rejected' => [['objectType' => 'Agent', 'mbox' => 'mailto:a@example.jp', 'account' => $account],
                'actor_personal_data:mbox'],
            'mbox_sha1sum rejected' => [['objectType' => 'Agent', 'mbox_sha1sum' => sha1('x'), 'account' => $account],
                'actor_personal_data:mbox_sha1sum'],
            'openid rejected' => [['objectType' => 'Agent', 'openid' => 'https://id.example/x', 'account' => $account],
                'actor_personal_data:openid'],
            'name rejected' => [['objectType' => 'Agent', 'name' => 'Hanako', 'account' => $account], 'actor_personal_data:name'],
            'group rejected' => [['objectType' => 'Group', 'account' => $account], 'actor_not_agent'],
            'no objectType rejected' => [['account' => $account], 'actor_not_agent'],
            'non-UUID name rejected' => [['objectType' => 'Agent', 'account' => ['homePage' => 'https://x', 'name' => 'student01']],
                'actor_name_not_uuid'],
            'no homePage rejected' => [['objectType' => 'Agent', 'account' => ['name' => '1fcdd088-66fc-11ec-b362-ebfd340b9cee']],
                'actor_no_homepage'],
        ];
    }

    /**
     * The actor_uuid rules.
     *
     * @param array $actor
     * @param string|null $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('actor_provider')]
    public function test_actor_uuid(array $actor, ?string $expected): void {
        $this->assertSame($expected, (new actor_uuid())->validate(self::statement($actor)));
    }

    /**
     * All 資料8 samples pass.
     */
    public function test_samples_pass(): void {
        $files = glob(__DIR__ . '/fixtures/v6-appx8_*.json') ?: [];
        if (count($files) !== 6) {
            self::markTestSkipped(
                'The ICT CONNECT 21 sample fixtures (tests/fixtures/v6-appx8_*.json) are not in this copy: '
                    . 'they are not GPL, so release packages leave them out. Run this test from a git clone.'
            );
        }
        $validator = new actor_uuid();
        foreach ($files as $file) {
            $this->assertNull($validator->validate(json_decode(file_get_contents($file))), basename($file));
        }
    }

    /**
     * actor_uuid is always in the chain; unknown names are skipped with a debugging message.
     */
    public function test_registry(): void {
        $validators = registry::get_validators(['nosuchvalidator']);
        $this->assertDebuggingCalled();
        $this->assertCount(1, $validators);
        $this->assertInstanceOf(actor_uuid::class, $validators[0]);

        $validators = registry::get_validators(['actor_uuid', 'actor_uuid']);
        $this->assertCount(1, $validators);
    }

    /**
     * A class that exists but is not a validator is refused, never instantiated.
     */
    public function test_registry_rejects_non_validator_class(): void {
        $validators = registry::get_validators(['\\core\\uuid']);
        $this->assertDebuggingCalled();
        $this->assertCount(1, $validators);
        $this->assertInstanceOf(actor_uuid::class, $validators[0]);
    }
}
