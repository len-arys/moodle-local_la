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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace local_la\external;

use advanced_testcase;

/**
 * Tests for calendar API access control.
 *
 * @package    local_la
 * @copyright  2026 Lenarys, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_la\external\calendar
 */
final class calendar_test extends advanced_testcase {
    /**
     * Prepare an active calendar feature.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('licensestatus', 'active', 'local_la');
        set_config('licenseplantime', time() + DAYSECS, 'local_la');
        set_config('licensefeatures', json_encode(['calendar' => true]), 'local_la');
    }

    /**
     * View-only users cannot access broad tracking scopes.
     */
    public function test_user_without_manage_access_cannot_access_broad_scopes(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $denied = 0;

        foreach (['all', 'user', 'course', 'user_course', 'activity', 'user_activity'] as $scope) {
            try {
                calendar::execute('timesec', $scope, (int) $user->id);
            } catch (\required_capability_exception) {
                $denied++;
            }
        }

        $this->assertSame(6, $denied);
    }

    /**
     * Manage capability permits broad tracking scopes.
     */
    public function test_manage_capability_can_access_broad_scope(): void {
        $user = $this->create_manager_user();
        $this->setUser($user);

        $result = calendar::execute('timesec', 'all');

        $this->assertArrayHasKey('html', $result);
    }

    /**
     * Report audience members cannot access report-page calendars by default.
     */
    public function test_report_audience_cannot_access_report_page_scope_by_default(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $reportid = $this->create_report();
        $now = time();
        $DB->insert_record('local_la_report_audience', (object) [
            'reportid' => $reportid,
            'type' => 'user',
            'instanceid' => $user->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $this->setUser($user);

        $this->expectException(\moodle_exception::class);
        calendar::execute(
            'timesec',
            'report_page',
            (int) $user->id,
            0,
            0,
            'month',
            0,
            0,
            0,
            'la_report',
            $reportid
        );
    }

    /**
     * The security setting permits audience report-page calendars.
     */
    public function test_setting_allows_report_audience_report_page_scope(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $reportid = $this->create_report();
        $now = time();
        $DB->insert_record('local_la_report_audience', (object) [
            'reportid' => $reportid,
            'type' => 'user',
            'instanceid' => $user->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        set_config('allowaudiencedrilldown', 1, 'local_la');
        $this->setUser($user);

        $result = calendar::execute(
            'timesec',
            'report_page',
            (int) $user->id,
            0,
            0,
            'month',
            0,
            0,
            0,
            'la_report',
            $reportid
        );

        $this->assertArrayHasKey('html', $result);
    }

    /**
     * Report-page scope still enforces report audience access.
     */
    public function test_non_audience_user_cannot_access_report_page_scope(): void {
        $user = $this->getDataGenerator()->create_user();
        $reportid = $this->create_report();
        $this->setUser($user);

        $this->expectException(\moodle_exception::class);
        calendar::execute(
            'timesec',
            'report_page',
            (int) $user->id,
            0,
            0,
            'month',
            0,
            0,
            0,
            'la_report',
            $reportid
        );
    }

    /**
     * Two active hours on one day must both contribute to the weekly total.
     */
    public function test_week_retains_each_hour(): void {
        global $DB;

        $this->setAdminUser();
        $pageid = $DB->insert_record('local_la_time_page', ['name' => 'course', 'instanceid' => SITEID, 'courseid' => SITEID]);
        $totalid = $DB->insert_record('local_la_time_total', ['userid' => get_admin()->id, 'pageid' => $pageid]);
        $dayid = $DB->insert_record('local_la_time_day', ['totalid' => $totalid, 'daystamp' => make_timestamp(2026, 4, 15)]);
        foreach ([9 => 2, 15 => 3] as $hour => $visits) {
            $DB->insert_record('local_la_time_hour', ['dayid' => $dayid, 'hour' => $hour, 'visits' => $visits]);
        }

        $week = \local_la\local\calendar::get_modal_context('visits', 'all', 0, 0, 0, 'week', 2026, 4, 15);
        $this->assertSame(5, $week['total']);
        $this->assertTrue($week['hours'][9]['cells'][2]['hasactivity']);
        $this->assertTrue($week['hours'][15]['cells'][2]['hasactivity']);
    }

    /**
     * Create a user with management access.
     *
     * @return \stdClass
     */
    private function create_manager_user(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = create_role('Calendar test role', 'calendar_' . random_string(8), '');
        $systemcontext = \context_system::instance();
        assign_capability('local/la:manage', CAP_ALLOW, $roleid, $systemcontext->id, true);
        role_assign($roleid, $user->id, $systemcontext->id);

        return $user;
    }

    /**
     * Create a minimal report.
     *
     * @return int
     */
    private function create_report(): int {
        global $DB;

        $now = time();

        return (int) $DB->insert_record('local_la_report', (object) [
            'name' => 'Calendar access report',
            'shortname' => 'calendar_' . random_string(12),
            'version' => '1.0',
            'plan' => 'core',
            'timesync' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }
}
