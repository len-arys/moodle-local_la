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

namespace local_la\local;

/**
 * Laravel API helper.
 *
 * @package    local_la
 * @copyright  2026 Lenarys, LLC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /** @var string Requested license format. */
    private const LICENSE_FORMAT = 'ed25519-v2';

    /** @var string Base64-encoded Ed25519 public key. */
    private static string $publickey = 'KyoCcOoS/x2DsCDFiWWZdcgI6MKLXsumVgPir31CG2k=';

    /**
     * Get marketplace report list from the active source.
     *
     * @return array
     */
    public static function get_marketplace_reports(): array {
        return self::get_catalogue('report');
    }

    /**
     * Get one full report definition from the active source.
     *
     * @param string $shortname
     * @return array
     */
    public static function get_report_definition(string $shortname): array {
        return self::get_catalogue('report', trim($shortname));
    }

    /**
     * Get marketplace app list from the active source.
     *
     * @return array
     */
    public static function get_marketplace_apps(): array {
        return self::get_catalogue('app');
    }

    /**
     * Get one full app definition from the active source.
     *
     * @param string $shortname
     * @return array
     */
    public static function get_app_definition(string $shortname): array {
        return self::get_catalogue('app', trim($shortname));
    }

    /**
     * Notify the API that a report was installed.
     *
     * @param string $shortname
     * @return void
     */
    public static function report_installed(string $shortname): void {
        self::notify_installed('report', $shortname);
    }

    /**
     * Notify the API that a marketplace app was installed.
     *
     * @param string $shortname
     * @return void
     */
    public static function app_installed(string $shortname): void {
        self::notify_installed('app', $shortname);
    }

    /**
     * Report a marketplace installation.
     *
     * @param string $type
     * @param string $shortname
     */
    private static function notify_installed(string $type, string $shortname): void {
        global $CFG;

        if (!helper::is_api_mode() || $shortname === '') {
            return;
        }

        $state = helper::get_license();
        if ($state['trialended'] || !helper::is_license_active($state) || $state['apiurl'] === '' || $state['license'] === '') {
            return;
        }

        self::post_json(rtrim($state['apiurl'], '/') . '/api/' . $type . '/installed', [
            'license' => $state['license'],
            'url' => $CFG->wwwroot,
            $type => $shortname,
        ]);
    }

    /**
     * Check license with Laravel API and update local cache.
     *
     * @return array
     */
    public static function check_license(): array {
        global $CFG;

        $state = helper::get_license();
        if (!helper::is_api_mode()) {
            return $state + ['error' => get_string('licenseapiselfhosted', 'local_la')];
        }

        if ($state['apiurl'] === '') {
            return $state + ['error' => get_string('licenseapiurlmissing', 'local_la')];
        }

        $response = self::post_json(rtrim($state['apiurl'], '/') . '/api/license/check', [
            'licenseformat' => self::LICENSE_FORMAT,
            'license' => $state['license'],
            'url' => $CFG->wwwroot,
            'moodleversion' => $CFG->release ?? '',
            'pluginversion' => (string) get_config('local_la', 'version'),
        ]);

        return self::apply_license_payload($response);
    }

    /**
     * Load local license JSON and update local cache.
     *
     * @return array
     */
    public static function get_local_license(): array {
        if (helper::is_api_mode()) {
            return helper::get_license();
        }
        return self::apply_license_payload(self::read_license_file('licensefile'));
    }

    /**
     * Read a license from Moodle file storage.
     *
     * @param string $area
     * @return array
     */
    protected static function read_license_file(string $area): array {
        $context = \context_system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'local_la', $area, 0, 'id DESC', false);

        if (empty($files)) {
            return ['error' => get_string('licensefilenotfound', 'local_la')];
        }

        $payload = json_decode(reset($files)->get_content(), true);
        if (!is_array($payload) || isset($payload['error'])) {
            return ['error' => get_string('licensefileinvalid', 'local_la')];
        }

        return $payload;
    }

    /**
     * Get catalogue entries from the selected source.
     *
     * @param string $type Report or app.
     * @param string|null $shortname Null requests the list.
     * @return array
     */
    protected static function get_catalogue(string $type, ?string $shortname = null): array {
        if ($shortname === '') {
            return [];
        }

        $local = !helper::is_api_mode();
        $state = $local ? self::get_local_license() : self::get_api_state();
        $group = $type . 's';
        if ($local || $state['trialended']) {
            $catalogue = $local ? $state : self::free_license();
            $items = self::normalise_definitions($catalogue[$group] ?? []);
            return $shortname === null ? $items : self::find_definition($shortname, $items);
        }
        if (!helper::is_license_active($state) || $state['apiurl'] === '' || $state['license'] === '') {
            return [];
        }

        $url = rtrim($state['apiurl'], '/') . '/api/get_';
        $payload = ['license' => $state['license']];
        if ($shortname === null) {
            $response = self::post_json($url . $group, $payload);
            return self::normalise_definitions($response[$group] ?? $response);
        }

        $response = self::post_json($url . $type, $payload + [$type => $shortname]);
        $definition = is_array($response[$type] ?? null) ? $response[$type] : $response;
        return !empty($definition['shortname']) ? $definition : [];
    }

    /**
     * Get the bundled Free catalogue.
     *
     * @return array
     */
    public static function free_license(): array {
        static $catalogue;
        if ($catalogue === null) {
            $data = self::verify_license(self::read_license_file('freecatalogue'), helper::API_MODE_LOCAL);
            $catalogue = ($data['license'] ?? null) === '' ? $data : [];
        }
        return $catalogue;
    }

    /**
     * Verify a signed license.
     *
     * @param array $envelope
     * @param string $source
     * @return array
     */
    private static function verify_license(array $envelope, string $source): array {
        global $CFG;

        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return ['error' => get_string('licensesodiumrequired', 'local_la')];
        }
        $invalid = ['error' => get_string('licensesignatureinvalid', 'local_la')];
        $payload = $envelope['payload'] ?? null;
        $signature = $envelope['signature'] ?? null;
        if (!is_string($payload) || !is_string($signature)) {
            return $invalid;
        }
        $bytes = base64_decode($payload, true);
        $signature = base64_decode($signature, true);
        if (
            $bytes === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES ||
            !sodium_crypto_sign_verify_detached($signature, $bytes, base64_decode(self::$publickey, true))
        ) {
            return $invalid;
        }

        $data = json_decode($bytes, true);
        if (
            ($data['licenseformat'] ?? null) !== self::LICENSE_FORMAT || ($data['source'] ?? null) !== $source ||
            !is_string($data['license'] ?? null) || $data['license'] !== trim($data['license']) ||
            !is_string($data['site'] ?? null) || !is_string($data['status'] ?? null) ||
            !is_string($data['plan'] ?? null) || trim($data['plan']) === '' || $data['status'] === ''
        ) {
            return $invalid;
        }
        $plans = $data['plans'] ?? null;
        if (
            !is_array($plans) || array_values($plans) !== $plans || end($plans) !== $data['plan'] ||
            array_filter($plans, 'is_string') !== $plans
        ) {
            return $invalid;
        }
        if (
            !array_key_exists('plan_time', $data) ||
            ($data['plan_time'] !== null && self::parse_time($data['plan_time']) <= 0)
        ) {
            return $invalid;
        }
        if ($data['license'] === '') {
            return $source === helper::API_MODE_LOCAL && $data['site'] === '' && $data['plan'] === 'free' &&
                $data['status'] === 'active' && !isset($data['plan_time']) ? $data : $invalid;
        }
        if ($data['site'] !== rtrim($CFG->wwwroot, '/')) {
            return ['error' => get_string('licenseboundelsewhere', 'local_la')];
        }
        if ($source === helper::API_MODE_AUTO) {
            $key = trim((string) get_config('local_la', 'license'));
            if ($key !== '' && $key !== $data['license']) {
                return ['error' => get_string('licenseinvalidrequired', 'local_la')];
            }
        }
        return $data;
    }

    /**
     * Verify and apply a license.
     *
     * @param array $response
     * @return array
     */
    public static function apply_license_payload(array $response): array {
        $source = helper::get_api_mode();
        if (!is_string($response['error'] ?? null)) {
            $response = self::verify_license($response, $source);
        }
        if (isset($response['error'])) {
            return self::clear_license($response['error']);
        }

        $settings = [];
        if ($source === helper::API_MODE_AUTO) {
            $settings['license'] = $response['license'];
        }
        $plan = $response['plan'];
        $status = $response['status'];
        $trialends = self::parse_time($response['trial_ends_at'] ?? null);
        if (helper::is_free_trial($plan, $status) && ($response['license'] === '' || $trialends)) {
            $previous = (int) get_config('local_la', 'freetrialends');
            $trialends = min(array_filter([$previous, $trialends, time() + 30 * DAYSECS]));
            $settings['freetrialends'] = $trialends;
        }
        $settings['licenseinfo'] = json_encode([
            'source' => $source,
            'site' => $response['site'],
            'license' => $response['license'],
            'planname' => (string) ($response['plan_name'] ?? ''),
            'plandescription' => (string) ($response['plan_description'] ?? ''),
            'price' => (string) ($response['price'] ?? ''),
            'currency' => (string) ($response['currency'] ?? ''),
            'billingperiod' => (string) ($response['billing_period'] ?? ''),
            'plugin' => is_array($response['plugin'] ?? null) ? $response['plugin'] : [],
            'nextbilldate' => self::parse_time($response['next_payment_at'] ?? null),
        ]);
        $license = self::cache_license($settings + [
            'licensestatus' => $status,
            'licenseplans' => json_encode($response['plans']),
            'licenseplan' => $plan,
            'licensetrialends' => $trialends,
            'licenseplantime' => $plan === 'free' ? 0 : self::parse_time($response['plan_time']),
            'licensefeatures' => self::encode_features($response['features'] ?? []),
            'aiprompt' => $response['ai_promt'] ?? $response['ai_prompt'] ?? '',
            'aireportsample' => self::encode_ai_report_sample($response['ai_report'] ?? null),
        ]);

        if (!helper::is_license_active($license)) {
            $response = [];
        } else if ($license['trialended']) {
            $response = self::free_license();
        }
        return array_merge($license, [
            'reports' => is_array($response['reports'] ?? null) ? $response['reports'] : [],
            'apps' => is_array($response['apps'] ?? null) ? $response['apps'] : [],
        ]);
    }

    /**
     * Clear cached entitlement state, retaining the license for a later retry.
     *
     * @param string $error
     * @return array
     */
    public static function clear_license(string $error = ''): array {
        return self::cache_license([
            'licenseinfo' => '',
            'licensestatus' => '',
            'licenseplans' => '',
            'licenseplan' => '',
            'licensetrialends' => 0,
            'licenseplantime' => 0,
            'licensefeatures' => '',
            'aiprompt' => '',
            'aireportsample' => '',
        ]) + ['error' => $error];
    }

    /**
     * Save changed license settings.
     *
     * @param array $settings
     * @return array
     */
    private static function cache_license(array $settings): array {
        $current = get_config('local_la');
        $settings['licenselastcheck'] = time();
        foreach ($settings as $name => $value) {
            if (($current->$name ?? null) !== (string) $value) {
                set_config($name, (string) $value, 'local_la');
            }
        }
        return helper::get_license();
    }

    /**
     * Encode feature payload for config storage.
     *
     * @param mixed $features
     * @return string
     */
    protected static function encode_features($features): string {
        if (!is_array($features)) {
            return '';
        }
        if (array_values($features) === $features) {
            $features = array_fill_keys(array_filter($features, 'is_string'), true);
        }

        $json = json_encode($features, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json === false ? '' : $json;
    }

    /**
     * Parse API timestamp.
     *
     * @param mixed $value
     * @return int
     */
    protected static function parse_time($value): int {
        if (empty($value) || (!is_string($value) && !is_int($value))) {
            return 0;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }

        $time = strtotime((string) $value);

        return $time ? (int) $time : 0;
    }

    /**
     * Encode the AI sample report from the license payload.
     *
     * @param mixed $report
     * @return string
     */
    protected static function encode_ai_report_sample($report): string {
        if (!is_array($report)) {
            return '';
        }

        return json_encode($report, JSON_UNESCAPED_SLASHES) ?: '';
    }

    /**
     * Normalise API/local definition arrays keyed by shortname or numeric indexes.
     *
     * @param mixed $definitions
     * @return array
     */
    protected static function normalise_definitions($definitions): array {
        if (!is_array($definitions)) {
            return [];
        }

        $items = [];
        foreach ($definitions as $key => $definition) {
            if (!is_array($definition)) {
                continue;
            }

            if (empty($definition['shortname']) && is_string($key)) {
                $definition['shortname'] = $key;
            }

            if (!empty($definition['shortname'])) {
                $items[] = $definition;
            }
        }

        return $items;
    }

    /**
     * Find one full definition in a source list.
     *
     * @param string $shortname
     * @param array $definitions
     * @return array
     */
    protected static function find_definition(string $shortname, array $definitions): array {
        foreach ($definitions as $definition) {
            if ((string) ($definition['shortname'] ?? '') === $shortname) {
                return $definition;
            }
        }

        return [];
    }

    /**
     * Post JSON to API.
     *
     * @param string $url
     * @param array $payload
     * @return array
     */
    protected static function post_json(string $url, array $payload): array {
        global $CFG;

        require_once($CFG->libdir . '/filelib.php');

        // phpcs:ignore moodle.Files.RequireLogin.Missing -- This loads plugin defaults, not Moodle bootstrap.
        $defaults = require(__DIR__ . '/../../config.php');
        $curlsettings = $defaults['apicurlsettings'] ?? [];
        $configuredsettings = get_config('local_la', 'apicurlsettings');
        if ($configuredsettings !== false && trim($configuredsettings) !== '') {
            $parsedsettings = parse_ini_string($configuredsettings, false, INI_SCANNER_TYPED);
            if (is_array($parsedsettings)) {
                $curlsettings = $parsedsettings;
            }
        }
        $curl = new \curl($curlsettings);
        $result = $curl->post($url, json_encode($payload), [
            'CURLOPT_HTTPHEADER' => ['Content-Type: application/json', 'Accept: application/json'],
            'CURLOPT_TIMEOUT' => 10,
        ]);

        return self::decode_response($curl, (string) $result, $url);
    }

    /**
     * Get API state and register the site when needed.
     *
     * @return array
     */
    protected static function get_api_state(): array {
        $state = helper::get_license();

        if ($state['license'] === '' || $state['status'] === 'inactive') {
            return self::check_license();
        }

        return $state;
    }

    /**
     * Decode API response.
     *
     * @param \curl $curl
     * @param string $result
     * @param string $url
     * @return array
     */
    protected static function decode_response(\curl $curl, string $result, string $url): array {
        $info = $curl->get_info();
        $status = (int) ($info['http_code'] ?? 0);
        if (in_array($status, [401, 409], true)) {
            return ['error' => get_string($status === 401 ? 'licenseinvalidrequired' : 'licenseboundelsewhere', 'local_la')];
        }
        $data = json_decode($result, true);
        if (!$curl->get_errno() && $status >= 200 && $status < 300 && is_array($data)) {
            return $data;
        }

        $error = $curl->get_errno() ? 'cURL error ' . $curl->get_errno() : 'HTTP ' . $status;
        $debug = helper::is_debug_enabled();

        if ($debug) {
            logger::add('api_request_failed', 'api', 0, [
                'url' => self::safe_url($url),
                'status' => $status,
                'curlerrno' => $curl->get_errno(),
            ]);
        }

        return [
            'error' => $debug ? get_string('licensecheckfaileddetail', 'local_la', $error) :
                get_string('licensecheckfailed', 'local_la'),
        ];
    }

    /**
     * Strip query params from URLs before logging.
     *
     * @param string $url
     * @return string
     */
    protected static function safe_url(string $url): string {
        $parts = parse_url($url);
        if (empty($parts['host'])) {
            return $url;
        }

        return ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . ($parts['path'] ?? '');
    }
}
