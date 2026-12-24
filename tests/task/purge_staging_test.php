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

namespace tool_eportal_xapi\task;

use tool_eportal_xapi\local\stager;

/**
 * Tests for the purge task.
 *
 * @package    tool_eportal_xapi
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(purge_staging::class)]
final class purge_staging_test extends \advanced_testcase {
    /**
     * Two old statements (one pending, one sent) and one recent sent statement.
     *
     * @return \stdClass[] rows keyed oldpending, oldsent, newsent
     */
    private function make_rows(): array {
        global $DB;
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $old = gmdate('Y-m-d\TH:i:s', time() - 500 * DAYSECS) . '.000+00:00';
        $rows = [
            'oldpending' => $generator->create_statement(['timestamp' => $old]),
            'oldsent' => $generator->create_statement(['timestamp' => $old]),
            'newsent' => $generator->create_statement([]),
        ];
        $DB->set_field('tool_eportal_xapi_stmt', 'forwardstatus', stager::STATUS_SENT, ['id' => $rows['oldsent']->id]);
        $DB->set_field('tool_eportal_xapi_stmt', 'forwardstatus', stager::STATUS_SENT, ['id' => $rows['newsent']->id]);
        // Age is measured from the fetch time: the old ones were fetched 500 days ago.
        foreach (['oldpending', 'oldsent'] as $key) {
            $DB->set_field('tool_eportal_xapi_stmt', 'timefetched', time() - 500 * DAYSECS, ['id' => $rows[$key]->id]);
        }
        return $rows;
    }

    /**
     * Old statements are deleted, except those still waiting to be forwarded.
     */
    public function test_purge_keeps_pending(): void {
        global $DB;
        $this->resetAfterTest();
        $rows = $this->make_rows();
        set_config('retentiondays', 400, 'tool_eportal_xapi');

        $this->expectOutputRegex('/deleted 1 statements/');
        (new purge_staging())->execute();

        $this->assertTrue($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $rows['oldpending']->id]));
        $this->assertFalse($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $rows['oldsent']->id]));
        $this->assertTrue($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $rows['newsent']->id]));
    }

    /**
     * Age is measured from when this site fetched a statement, not from the statement's own
     * timestamp: a statement dated in the future (a misbehaving upstream) is still purged when
     * it was fetched long ago, and an old statement fetched today (a backfill) is kept.
     */
    public function test_purge_uses_fetch_time(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('lrs_enabled', 1, 'tool_eportal_xapi');
        set_config('retentiondays', 400, 'tool_eportal_xapi');
        /** @var \tool_eportal_xapi_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $future = $generator->create_statement(['timestamp' => '2100-01-01T00:00:00.000+00:00']);
        $backfilled = $generator->create_statement(
            ['timestamp' => gmdate('Y-m-d\TH:i:s', time() - 500 * DAYSECS) . '.000+00:00']
        );
        $DB->set_field_select('tool_eportal_xapi_stmt', 'forwardstatus', stager::STATUS_SENT, '1 = 1');
        $DB->set_field('tool_eportal_xapi_stmt', 'timefetched', time() - 500 * DAYSECS, ['id' => $future->id]);

        $this->expectOutputRegex('/deleted 1 statements/');
        (new purge_staging())->execute();

        $this->assertFalse($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $future->id]));
        $this->assertTrue($DB->record_exists('tool_eportal_xapi_stmt', ['id' => $backfilled->id]));
    }

    /**
     * Retention 0 keeps everything.
     */
    public function test_retention_zero_keeps_everything(): void {
        global $DB;
        $this->resetAfterTest();
        $this->make_rows();
        set_config('retentiondays', 0, 'tool_eportal_xapi');

        $this->expectOutputRegex('/retention is off/');
        (new purge_staging())->execute();

        $this->assertSame(3, $DB->count_records('tool_eportal_xapi_stmt'));
    }
}
