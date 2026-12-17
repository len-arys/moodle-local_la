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

namespace local_la\local;

use advanced_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/license_signer.php');

/**
 * Tests for license checks and cached entitlements.
 *
 * @package    local_la
 * @copyright  2026 Lenarys, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_la\local\api
 * @covers     \local_la\local\helper
 */
final class license_test extends advanced_testcase {
    use license_signer;

    /**
     * Set up an isolated license configuration.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('api', helper::API_MODE_AUTO, 'local_la');
        unset_config('freetrialends', 'local_la');
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->dirroot . '/local/la/db/install.php');
    }

    /**
     * Verify bundled Free access.
     */
    public function test_bundled_license(): void {
        unset_config('api', 'local_la');
        set_config('license', 'saved-api-key', 'local_la');
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'local_la', 'licensefile', 0);
        xmldb_local_la_install();
        $state = helper::get_license();

        $this->assertSame(helper::API_MODE_LOCAL, $state['apimode']);
        $this->assertSame('Free', $state['planname']);
        $this->assertSame(0, $state['plantime']);
        $this->assertEqualsWithDelta(time() + 30 * DAYSECS, $state['trialends'], 5);
        $this->assertTrue(helper::has_plan('free'));
        $this->assertFalse(helper::has_plan('core'));
        $this->assertTrue(helper::has_feature('calendar'));
        $this->assertTrue(helper::has_feature('drilldown'));
        $this->assertSame('free', api::get_report_definition('users')['plan']);
        $reports = api::get_marketplace_reports();
        $this->assertCount(9, $reports);
        foreach ($reports as $report) {
            $this->assertGreaterThan(0, installer::install_report($report['shortname']));
        }
        $this->assertGreaterThan(0, installer::install_app('lms_overview'));

        set_config('api', helper::API_MODE_AUTO, 'local_la');
        $this->assertSame('saved-api-key', helper::get_license()['license']);
        $this->assertFalse(helper::has_plan('free'));
        $trial = $this->payload('free', 'trialing');
        $trial['license'] = 'saved-api-key';
        $trial['trial_ends_at'] = time() + 40 * DAYSECS;
        $this->assertSame($state['trialends'], api::apply_license_payload($this->sign($trial))['trialends']);
    }

    /**
     * Switching sources preserves the original trial deadline.
     */
    public function test_trial_expiry_is_shared_across_sources(): void {
        global $PAGE;
        $PAGE->set_url('/local/la/report.php');
        // phpcs:ignore moodle.Files.RequireLogin.Missing -- This loads plugin defaults, not Moodle bootstrap.
        $defaults = require(__DIR__ . '/../../config.php');
        $notice = get_string('trialended', 'local_la', s($defaults['contactemail']));
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'local_la', 'licensefile', 0);
        installer::install_default_license();
        $trial = $this->payload('free', 'trialing');
        $trial['features'] = ['calendar', 'drilldown'];
        $trial['trial_ends_at'] = time() + DAYSECS;
        $trial['plan_time'] = $trial['next_payment_at'] = null;
        \curl::mock_response(json_encode($this->sign($trial)));
        $state = api::check_license();
        $this->assertSame(0, $state['plantime']);
        $this->assertSame($trial['trial_ends_at'], $state['trialends']);
        $this->assertSame($trial['trial_ends_at'], (int) get_config('local_la', 'freetrialends'));
        $this->assertTrue(helper::has_plan('free'));
        $this->assertFalse(helper::has_plan('core'));
        $this->assertTrue(helper::has_feature('calendar'));
        $this->assertTrue(helper::has_feature('drilldown'));
        $this->assertStringNotContainsString($notice, \local_la\external\calendar::execute('timesec', 'all')['html']);

        $end = time() - 1;
        set_config('licensetrialends', $end, 'local_la');
        set_config('freetrialends', $end, 'local_la');
        $this->assertTrue(helper::get_license()['trialended']);
        $this->assertCount(9, api::get_marketplace_reports());
        $this->assertGreaterThan(0, installer::install_report('users'));
        $this->assertGreaterThan(0, installer::install_app('lms_overview'));

        foreach (['local', 'api'] as $source) {
            set_config('api', $source, 'local_la');
            if ($source === 'api') {
                \curl::mock_response(json_encode($this->sign($trial)));
                api::check_license();
            } else {
                $this->restore_key();
                api::get_local_license();
            }
            $this->assertSame($end, (int) get_config('local_la', 'freetrialends'));
            $this->assertTrue(helper::has_plan('free'));
            $this->assertFalse(helper::has_plan('core'));
            $this->assertTrue(helper::has_plan('core', 'report', 'users'));
            $this->assertTrue(helper::has_plan('core', 'app', 'lms_overview'));
            $this->assertFalse(helper::has_plan('core', 'report', 'other'));
            $calendar = \local_la\external\calendar::execute('timesec', 'all');
            $drilldown = \local_la\external\report::execute('users');
            foreach ([$calendar, $drilldown] as $modal) {
                $this->assertStringContainsString('alert alert-danger', $modal['html']);
                $this->assertSame(1, substr_count($modal['html'], 'bi-exclamation-triangle'));
                $this->assertStringContainsString('href="mailto:' . $defaults['contactemail'] . '"', $modal['html']);
                $this->assertSame(1, substr_count($modal['html'], $notice));
                $this->assertLessThan(strpos($modal['html'], 'la-report-modal'), strpos($modal['html'], $notice));
            }
        }
        $this->assertSame($trial['license'], get_config('local_la', 'license'));
        api::apply_license_payload($this->sign($this->payload('core', 'active')));
        $this->assertTrue(helper::has_plan('core'));
        $this->assertTrue(helper::has_feature('calendar'));
        $this->assertStringNotContainsString($notice, \local_la\external\calendar::execute('timesec', 'all')['html']);
    }

    /**
     * Verify Free activation after trial expiry.
     */
    public function test_post_trial_free_uses_the_same_catalogue_for_both_sources(): void {
        $data = $this->payload('free', 'active');
        $data['plan_time'] = $data['next_payment_at'] = null;
        $data['trial_ends_at'] = time() - DAYSECS;
        $data['features'] = [];

        foreach ([helper::API_MODE_AUTO, helper::API_MODE_LOCAL] as $source) {
            set_config('api', $source, 'local_la');
            $state = api::apply_license_payload($this->sign($data));
            $this->assertTrue($state['trialended']);
            $this->assertTrue(helper::has_plan('free'));
            $this->assertFalse(helper::has_plan('core'));
            $this->assertTrue(helper::has_feature('calendar'));
            $this->assertTrue(helper::has_feature('drilldown'));
            $this->assertCount(9, $state['reports']);
            $this->assertSame(['lms_overview'], array_column($state['apps'], 'shortname'));
        }
    }

    /**
     * Local files must declare the current format inside the signed payload.
     */
    public function test_local_license_format(): void {
        set_config('api', helper::API_MODE_LOCAL, 'local_la');
        $data = $this->payload('free');
        foreach ([$data, ['license' => '', 'site' => ''] + $data] as $payload) {
            $valid = $this->sign($payload);
            unset($payload['licenseformat']);
            foreach ([$payload, ['licenseformat' => 'ed25519-v1'] + $payload] as $invalid) {
                api::apply_license_payload($valid);
                $this->assertTrue(helper::has_plan('free'));
                $state = api::apply_license_payload($this->sign($invalid));
                $this->assertNotEmpty($state['error']);
                $this->assertFalse(helper::has_plan('free'));
                $this->assertFalse(helper::has_feature('calendar'));
            }
        }
    }

    /**
     * Reuploading a Free license preserves its deadline.
     */
    public function test_reuploaded_free_license(): void {
        set_config('api', helper::API_MODE_LOCAL, 'local_la');
        $storage = get_file_storage();
        $contextid = \context_system::instance()->id;
        installer::install_default_license();
        $license = api::get_local_license();
        $file = $storage->get_file($contextid, 'local_la', 'licensefile', 0, '/', 'default-license.json');
        $json = json_decode($file->get_content(), true);
        $file->delete();
        $storage->create_file_from_string([
            'contextid' => $contextid, 'component' => 'local_la', 'filearea' => 'licensefile',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'uploaded.json',
        ], json_encode($json));

        $uploaded = api::get_local_license();
        $this->assertTrue(helper::has_plan('free'));
        $this->assertSame($license['trialends'], $uploaded['trialends']);
        $this->assertSame($license['reports'], $uploaded['reports']);
    }

    /**
     * Verify replacement files with the same name.
     */
    public function test_replaced_license_requires_key(): void {
        set_config('api', helper::API_MODE_LOCAL, 'local_la');
        $storage = get_file_storage();
        $contextid = \context_system::instance()->id;
        $storage->delete_area_files($contextid, 'local_la', 'licensefile', 0);
        $storage->create_file_from_string([
            'contextid' => $contextid, 'component' => 'local_la', 'filearea' => 'licensefile',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'default-license.json',
        ], json_encode(['license' => '', 'plan' => 'free', 'status' => 'active']));

        installer::install_default_license();
        $this->assertNotEmpty(api::get_local_license()['error']);
        $this->assertFalse(helper::has_plan('free'));
    }

    /**
     * Empty-license registration saves the generated trial identity and dates.
     */
    public function test_first_activation_saves_free_trial(): void {
        $payload = $this->payload('free', 'trialing');
        $payload['trial_ends_at'] = time() + 30 * DAYSECS;
        $payload['next_payment_at'] = null;
        \curl::mock_response(json_encode($this->sign($payload)));

        $state = api::check_license();

        $this->assertSame($payload['license'], get_config('local_la', 'license'));
        $this->assertSame('free', $state['plan']);
        $this->assertSame('Free Trial', $state['planlabel']);
        $this->assertSame('Free Trial', $state['planname']);
        $this->assertSame($payload['trial_ends_at'], $state['trialends']);
        $this->assertTrue(helper::has_plan('free'));
        $this->assertFalse(helper::has_plan('core'));
        $this->assertTrue(helper::has_feature('calendar'));
    }

    /**
     * A paid key replaces a trial and all returned metadata survives cache reads.
     */
    public function test_paid_license_check_caches_state(): void {
        api::apply_license_payload($this->sign($this->payload('free', 'trialing')));
        $payload = $this->payload('core', 'active');
        $payload['license'] = str_repeat('b', 64);
        $payload['trial_ends_at'] = null;
        \curl::mock_response(json_encode($this->sign($payload)));

        set_config('license', $payload['license'], 'local_la');
        $this->assertFalse(helper::has_plan('free'));
        $this->assertFalse(helper::has_feature('calendar'));
        $state = api::check_license();

        $this->assertSame($payload['license'], $state['license']);
        $this->assertSame('core', $state['plan']);
        $this->assertTrue(helper::has_plan('core'));
        $this->assertFalse(helper::has_plan('pro'));
        $cached = helper::get_license();
        $this->assertSame($state, $cached + ['reports' => [], 'apps' => []]);
        $this->assertSame($payload['next_payment_at'], $cached['nextbilldate']);
        $this->assertSame('published', $cached['pluginstatus']);
        $this->assertSame(['License fixes'], $cached['updates']);
    }

    /**
     * A failed request keeps the paid identity for retry, but grants no access.
     */
    public function test_failed_check_retains_key_without_entitlements(): void {
        api::apply_license_payload($this->sign($this->payload()));
        \curl::mock_response('Service unavailable');
        $state = api::check_license();
        $this->assertNotEmpty($state['error']);
        $this->assertSame(str_repeat('a', 64), get_config('local_la', 'license'));
        $this->assertFalse(helper::has_plan('core'));
        $this->assertFalse(helper::has_feature('calendar'));
    }

    /**
     * Invalid API responses clear cached access.
     */
    public function test_untrusted_license_is_rejected(): void {
        $data = $this->payload();
        $valid = $this->sign($data);
        $legacy = $data;
        unset($legacy['licenseformat']);
        $unmarked = $this->sign($legacy);
        $tampered = $this->sign(['plan' => 'max'] + $data);
        $tampered['signature'] = $valid['signature'];
        $invalid = [
            $data,
            $tampered,
            ['signature' => 'bad!'] + $valid,
            ['signature' => base64_encode('short')] + $valid,
            ['signature' => base64_encode(random_bytes(SODIUM_CRYPTO_SIGN_BYTES))] + $valid,
            ['payload' => []] + $valid,
            $this->sign(['site' => 'https://other.example'] + $data),
            $this->sign(['source' => 'local'] + $data),
            $this->sign(['license' => '', 'site' => ''] + $data),
            $this->sign(['license' => str_repeat('b', 64)] + $data),
            $unmarked,
            ['licenseformat' => 'ed25519-v2'] + $unmarked,
            $this->sign(['licenseformat' => 'ed25519-v1'] + $data),
            $this->sign(['licenseformat' => 'unknown'] + $data),
        ];
        foreach ($invalid as $response) {
            api::apply_license_payload($valid);
            $this->assertTrue(helper::has_plan('core'));
            \curl::mock_response(json_encode($response));
            $this->assertNotEmpty(api::check_license()['error']);
            $this->assertFalse(helper::has_plan('core'));
            $this->assertFalse(helper::has_feature('calendar'));
            $this->assertSame($data['license'], get_config('local_la', 'license'));
        }
    }

    /**
     * Verify Local license binding.
     */
    public function test_local_license_binding(): void {
        set_config('api', helper::API_MODE_LOCAL, 'local_la');
        set_config('license', 'saved-api-key', 'local_la');
        $data = $this->payload();
        api::apply_license_payload($this->sign($data));
        $this->assertTrue(helper::has_plan('core'));
        $this->assertSame('saved-api-key', get_config('local_la', 'license'));
        foreach ([['source' => 'api'], ['site' => 'https://other.example'], ['license' => '', 'site' => '']] as $fields) {
            $state = api::apply_license_payload($this->sign($fields + $data));
            $this->assertNotEmpty($state['error']);
            $this->assertFalse(helper::has_plan('core'));
        }
    }

    /**
     * HTTP errors cannot be accepted as successful JSON responses.
     */
    public function test_http_errors_have_clear_messages_and_reject_payloads(): void {
        $method = new \ReflectionMethod(api::class, 'decode_response');
        $method->setAccessible(true);
        $messages = [401 => 'licenseinvalidrequired', 409 => 'licenseboundelsewhere'];
        foreach ([400, 401, 409, 422, 500, 503] as $code) {
            $key = $messages[$code] ?? 'licensecheckfailed';
            $curl = $this->getMockBuilder(\curl::class)->disableOriginalConstructor()
                ->onlyMethods(['get_info', 'get_errno'])->getMock();
            $curl->method('get_info')->willReturn(['http_code' => $code]);
            $curl->method('get_errno')->willReturn(0);
            foreach (['<html>Error</html>', json_encode($this->payload())] as $body) {
                $result = $method->invoke(null, $curl, $body, 'https://api.example.com/api/license/check');
                $this->assertSame(get_string($key, 'local_la'), $result['error']);
                $this->assertArrayNotHasKey('license', $result);
            }
        }
    }

    /**
     * Verify the offline v2 Free trial deadline.
     */
    public function test_v2_free_file_reminder(): void {
        set_config('api', 'local', 'local_la');
        $data = $this->payload('free', 'trialing');
        $data['plan_time'] = time() - DAYSECS;
        $data['trial_ends_at'] = time() + DAYSECS;
        $state = api::apply_license_payload($this->sign($data));
        $this->assertSame($data['trial_ends_at'], $state['trialends']);
        $this->assertFalse($state['trialended']);
        $this->assertTrue(helper::has_plan('free'));

        $data['plan_time'] = null;
        $data['trial_ends_at'] = time();
        $state = api::apply_license_payload($this->sign($data));
        $this->assertTrue($state['trialended']);
        $this->assertCount(9, $state['reports']);
        $this->assertTrue(helper::has_feature('drilldown'));

        $data['status'] = 'disabled';
        api::apply_license_payload($this->sign($data));
        $this->assertFalse(helper::has_plan('free'));
        $this->assertFalse(helper::has_feature('calendar'));
    }

    /**
     * Verify registered Free access without a deadline.
     */
    public function test_registered_free_without_deadline(): void {
        $data = $this->payload('free');
        $data['plan_time'] = $data['next_payment_at'] = null;
        foreach (['api', 'local'] as $source) {
            set_config('api', $source, 'local_la');
            $state = api::apply_license_payload($this->sign($data));
            $this->assertSame(0, $state['trialends']);
            $this->assertFalse($state['trialended']);
            $this->assertTrue(helper::has_plan('free'));
            $this->assertFalse(helper::has_plan('core'));
            $this->assertTrue(helper::has_feature('calendar'));
        }
    }

    /**
     * Verify v2 plan inheritance and expiration.
     */
    public function test_v2_chain_and_expiration(): void {
        $data = $this->payload('custom');
        $data['plans'] = ['free', 'parent', 'custom'];
        $data['plan_time'] = null;
        $data['next_payment_at'] = time() - DAYSECS;
        $data['ai_promt'] = 'Example prompt';
        $data['ai_report'] = ['shortname' => 'example'];
        foreach (['api', 'local'] as $source) {
            set_config('api', $source, 'local_la');
            if ($source === 'local') {
                $data['reports'] = [['shortname' => 'example']];
                $data['apps'] = [['shortname' => 'example_app']];
            }
            $state = api::apply_license_payload($this->sign($data));
            $this->assertSame($data['next_payment_at'], $state['nextbilldate']);
            $this->assertSame($data['plans'], array_keys(helper::get_plans()));
            $this->assertTrue(helper::has_plan('parent'));
            $this->assertTrue(helper::has_plan('custom'));
            $this->assertFalse(helper::has_plan('core'));
            $this->assertTrue(helper::has_feature('calendar'));
            $this->assertSame($data['ai_promt'], helper::get_ai_prompt());
            $this->assertSame($data['ai_report'], json_decode(get_config('local_la', 'aireportsample'), true));

            api::apply_license_payload($this->sign(['plan_time' => time() + DAYSECS] + $data));
            $this->assertTrue(helper::has_plan('custom'));
            set_config('licenseplantime', time(), 'local_la');
            $this->assertFalse(helper::has_plan('custom'));
            $this->assertSame('', helper::get_ai_prompt());

            $trial = ['status' => 'trialing', 'plan' => 'core', 'plans' => ['free', 'core']];
            $denied = [
                ['status' => 'disabled'],
                ['status' => 'cancelled'],
                ['status' => 'past_due'],
                ['status' => 'trialing'],
                $trial + ['plan_time' => time(), 'trial_ends_at' => time() + DAYSECS],
                $trial + ['plan_time' => time() + DAYSECS, 'trial_ends_at' => time()],
            ];
            foreach ($denied as $fields) {
                $state = api::apply_license_payload($this->sign($fields + $data));
                $this->assertSame([], $state['reports']);
                $this->assertSame([], $state['apps']);
                $this->assertFalse($state['trialended']);
                $this->assertFalse(helper::has_plan('free'));
                $this->assertFalse(helper::has_feature('calendar'));
                $this->assertSame('', helper::get_ai_prompt());
            }
        }
    }

    /**
     * Reject incomplete v2 licenses.
     */
    public function test_invalid_v2_payload(): void {
        $data = $this->payload();
        unset($data['plan_time']);
        foreach ([$data, ['plan_time' => 'invalid'] + $data, ['plan_time' => null, 'plans' => ['free']] + $data] as $invalid) {
            $this->assertNotEmpty(api::apply_license_payload($this->sign($invalid))['error']);
            $this->assertFalse(helper::has_plan('free'));
        }
    }

    /**
     * A valid paid license cannot implicitly enable absent features.
     */
    public function test_features_still_come_from_api(): void {
        api::apply_license_payload($this->sign($this->payload()));
        $this->assertTrue(helper::has_feature('calendar'));
        $this->assertFalse(helper::has_feature('priority_support'));
        $payload = $this->payload();
        $payload['features'] = ['calendar' => true, 'priority_support' => false];
        api::apply_license_payload($this->sign($payload));
        $this->assertTrue(helper::has_feature('calendar'));
        $this->assertFalse(helper::has_feature('priority_support'));
    }

    /**
     * Build a license-check response.
     *
     * @param string $plan
     * @param string $status
     * @return array
     */
    private function payload(string $plan = 'core', string $status = 'active'): array {
        return [
            'licenseformat' => 'ed25519-v2',
            'license' => str_repeat('a', 64),
            'plan' => $plan,
            'plan_name' => ucfirst($plan),
            'plans' => $plan === 'free' ? ['free'] : ['free', $plan],
            'status' => $status,
            'plan_time' => $plan === 'free' ? null : time() + DAYSECS,
            'next_payment_at' => time() + DAYSECS,
            'trial_ends_at' => null,
            'features' => ['calendar'],
            'plugin' => [
                'version' => '2099010100',
                'updates' => ['License fixes'],
                'released' => '2026-09-08T12:00:00Z',
                'status' => 'published',
            ],
        ];
    }
}
