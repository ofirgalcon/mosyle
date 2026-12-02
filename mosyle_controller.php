<?php

use Symfony\Component\Yaml\Yaml;

/**
 * mosyle class
 *
 * @package munkireport
 * @author 
 **/
class Mosyle_controller extends Module_controller
{
    /** @var array<string,bool> Orgs already queued for shutdown refresh in this request */
    private static $scheduled_org_refresh = [];

    function __construct()
    {
        // Store module path
        $this->module_path = dirname(__FILE__);
        configAppendFile(__DIR__ . '/config.php', 'mosyle');
    }

    private function can_refresh_mosyle_cache()
    {
        if (isset($GLOBALS['auth']) && $GLOBALS['auth'] === 'report') {
            return true;
        }

        // Only admins can trigger org-level cache refreshes from the UI.
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }

    /**
     * State-changing actions must be POST so core verifyCSRF runs.
     *
     * @return bool
     */
    private function mosyle_require_post()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            return true;
        }
        jsonView(['status' => 'error', 'message' => 'POST required'], 405);
        return false;
    }

    /**
     * Drop PHP's exclusive session lock before slow Mosyle API work.
     *
     * @return void
     */
    private function mosyle_release_session_lock()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * Mark org as Mosyle rate-limited (extends devices TTL to 1 hour).
     *
     * @param string $org
     * @return void
     */
    private function mosyle_mark_rate_limited($org)
    {
        $this->mosyle_cache_store($org . '_rate_limit', '1');
    }

    /**
     * Send the check-in response before a shutdown org refresh keeps running.
     *
     * @return void
     */
    private function mosyle_release_client_request()
    {
        $this->mosyle_release_session_lock();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }

    /**
     * POST to Mosyle with connect/read timeouts so a hung API cannot stall PHP.
     *
     * @param string $url
     * @param array $headers
     * @param string $body
     * @param bool $include_header
     * @return array{0:string|false,1:int,2:int,3:string}
     */
    private function mosyle_curl_post($url, $headers, $body, $include_header = false)
    {
        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curl, CURLOPT_TIMEOUT, 30);
        if ($include_header) {
            curl_setopt($curl, CURLOPT_HEADER, true);
        }
        $result = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $errno = curl_errno($curl);
        $error = curl_error($curl);
        $headerSize = $include_header ? (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE) : 0;

        return [$result, $httpCode, $errno, $error, $headerSize];
    }

    /**
     * Columns requested when listing Macs for the org cache.
     *
     * @return array
     */
    private function mosyle_specific_columns()
    {
        return [
            "serial_number",
            "deviceudid",
            "date_enroll",
            "date_last_beat",
            "date_last_push",
            "username",
            "usertype",
            "enrollment_type",
            "is_supervised",
            "open_direct_device_link",
            "date_info",
            "activation_bypass",
            "AutoSetupAdminAccounts",
            "asset_tag",
            "ManagementStatus",
            "date_checkin",
            "DeviceAttestationStatus",
            "needosupdate",
            "OSUpdateStatus",
            "AvailableOSUpdates",
            "isActivationLockEnabled",
            "useremail",
            "hasvpn",
            "vpn_status",
            "status",
            "lostmode_status",
            "is_muted",
            "is_deleted",
            "device_name",
            "date_lastlogin",
            "date_profiles_info",
        ];
    }

    /**
     * Glob patterns of group names/ids hidden in the listing and client tab.
     *
     * @return array
     */
    private function mosyle_exclude_group_patterns()
    {
        static $patterns = null;
        if ($patterns !== null) {
            return $patterns;
        }
        $patterns = [];
        $cfg = conf('mosyle');
        $path = (is_array($cfg) && !empty($cfg['exclude_groups_path']))
            ? $cfg['exclude_groups_path']
            : module_conf('mosyle_exclude_groups.yml');
        if (!is_string($path) || $path === '' || !is_readable($path)) {
            return $patterns;
        }
        try {
            $parsed = Yaml::parseFile($path);
        } catch (\Exception $e) {
            return $patterns;
        }
        $list = [];
        if (is_array($parsed) && isset($parsed['exclude']) && is_array($parsed['exclude'])) {
            $list = $parsed['exclude'];
        } elseif (is_array($parsed)) {
            $list = $parsed;
        }
        foreach ($list as $item) {
            if (!is_string($item)) {
                continue;
            }
            $item = trim($item);
            if ($item === '' || strpos($item, '#') === 0) {
                continue;
            }
            $patterns[] = $item;
        }
        return $patterns;
    }

    /**
     * True when a group name or id matches an exclude glob (case-insensitive).
     *
     * @param string $pattern
     * @param string $name
     * @param string $id
     * @return bool
     */
    private function mosyle_group_pattern_matches($pattern, $name, $id)
    {
        $flags = defined('FNM_CASEFOLD') ? FNM_CASEFOLD : 0;
        if ($name !== '' && fnmatch($pattern, $name, $flags)) {
            return true;
        }
        if ($id !== '' && fnmatch($pattern, $id, $flags)) {
            return true;
        }
        if ($flags === 0) {
            $p = strtolower($pattern);
            if ($name !== '' && fnmatch($p, strtolower($name))) {
                return true;
            }
            if ($id !== '' && fnmatch($p, strtolower($id))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Drop excluded groups from a device_groups JSON string or array for display.
     *
     * @param mixed $value
     * @return mixed
     */
    private function mosyle_filter_displayed_groups($value)
    {
        $patterns = $this->mosyle_exclude_group_patterns();
        if ($patterns === []) {
            return $value;
        }
        $groups = $value;
        $was_string = is_string($value);
        if ($was_string) {
            if ($value === '' || $value === '[]' || $value === 'null') {
                return $value;
            }
            $decoded = json_decode($value, true);
            if (!is_array($decoded)) {
                return $value;
            }
            $groups = $decoded;
        }
        if (!is_array($groups)) {
            return $value;
        }
        $out = [];
        foreach ($groups as $group) {
            if (!is_array($group)) {
                $out[] = $group;
                continue;
            }
            $name = (string) ($group['name'] ?? '');
            $id = (string) ($group['id'] ?? '');
            $hidden = false;
            foreach ($patterns as $pattern) {
                if ($this->mosyle_group_pattern_matches($pattern, $name, $id)) {
                    $hidden = true;
                    break;
                }
            }
            if (!$hidden) {
                $out[] = $group;
            }
        }
        if ($was_string) {
            $encoded = json_encode(array_values($out));
            return $encoded === false ? $value : $encoded;
        }
        return array_values($out);
    }

    /**
     * Login to Mosyle for one org and return the bearer token.
     *
     * @param string $org
     * @return array
     */
    private function mosyle_login_org($org)
    {
        $token = getenv(strtoupper($org) . "_API");
        $username = getenv(strtoupper($org) . "_EMAIL");
        $password = getenv(strtoupper($org) . "_PASS");
        if (!$token || !$username || !$password) {
            return ['ok' => false, 'message' => 'Missing Mosyle credentials'];
        }

        $request = json_encode([
            "email" => $username,
            "password" => $password
        ]);
        $headers = [
            "accessToken: $token",
            'Content-Type: application/json'
        ];
        list($response, $httpCode, $errno, $error, $headerSize) = $this->mosyle_curl_post(
            'https://businessapi.mosyle.com/v1/login',
            $headers,
            $request,
            true
        );

        if ($response === false) {
            return ['ok' => false, 'message' => 'Login failed: ' . ($error ?: 'curl error ' . $errno)];
        }

        if ($httpCode !== 200) {
            return ['ok' => false, 'message' => 'Login failed: HTTP ' . $httpCode];
        }

        // Prefer CURLINFO_HEADER_SIZE so 100 Continue / proxy header blocks do not hide Authorization.
        $raw = (string) $response;
        $raw_headers = ($headerSize > 0 && $headerSize <= strlen($raw))
            ? substr($raw, 0, $headerSize)
            : $raw;
        $bearerToken = null;
        foreach (preg_split("/\r\n|\n|\r/", $raw_headers) as $header) {
            if (stripos($header, 'authorization:') === 0
                && preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
                $bearerToken = $matches[1];
                break;
            }
        }
        if (empty($bearerToken)) {
            return ['ok' => false, 'message' => 'Login failed: missing bearer token'];
        }

        return ['ok' => true, 'bearer' => $bearerToken, 'token' => $token];
    }

    /**
     * Fetch one page of Mac devices from Mosyle.
     *
     * @param string $token
     * @param string $bearer
     * @param int $page
     * @param int $page_size
     * @return array
     */
    private function mosyle_list_mac_page($token, $bearer, $page, $page_size = 100)
    {
        $payload = json_encode([
            "operation" => "list",
            "options" => [
                "os" => "mac",
                "page" => $page,
                "page_size" => $page_size,
                "specific_columns" => $this->mosyle_specific_columns()
            ]
        ]);
        $headers = [
            'Content-Type: application/json',
            "accessToken: $token",
            'Authorization: Bearer ' . $bearer
        ];

        $rate_limit_retries = 0;
        while (true) {
            list($result, $httpCode, $curlErrno, $curlError) = $this->mosyle_curl_post(
                'https://businessapi.mosyle.com/v1/devices',
                $headers,
                $payload
            );

            if ($result === false) {
                return ['ok' => false, 'message' => 'Mosyle API request failed: ' . ($curlError ?: 'curl error ' . $curlErrno)];
            }

            if ($httpCode === 429) {
                if ($rate_limit_retries < 1) {
                    $rate_limit_retries++;
                    sleep(2);
                    continue;
                }
                return ['ok' => false, 'rate_limited' => true, 'message' => 'Mosyle API rate limit reached'];
            }

            if ($httpCode === 401) {
                return ['ok' => false, 'auth_expired' => true, 'message' => 'Mosyle authentication expired'];
            }

            if ($httpCode !== 200) {
                return ['ok' => false, 'message' => "Mosyle API HTTP $httpCode"];
            }

            $decoded = json_decode($result, true);
            if (empty($decoded['status']) || $decoded['status'] !== 'OK') {
                $status = $decoded['status'] ?? 'Error';
                return ['ok' => false, 'message' => "Mosyle API returned status: $status"];
            }

            $response_row = $decoded['response'][0] ?? [];
            $devices = $response_row['devices'] ?? [];
            if (!is_array($devices)) {
                $devices = [];
            }

            return [
                'ok' => true,
                'devices' => $devices,
                'rows' => isset($response_row['rows']) ? (int) $response_row['rows'] : 0,
                'page_size' => isset($response_row['page_size']) ? (int) $response_row['page_size'] : 0,
            ];
        }
    }

    /**
     * List Mac device groups for an org (Business / non-security by default).
     *
     * @param string $token
     * @param string $bearer
     * @param int|null $is_security_group 0 = non-security only, 1 = all, null = omit filter (API default 0)
     * @return array{ok:bool,groups?:array,message?:string,rate_limited?:bool,raw_rows?:int}
     */
    private function mosyle_list_all_business_mac_groups($token, $bearer, $is_security_group = 0)
    {
        return $this->mosyle_list_device_groups_for_os($token, $bearer, 'mac', $is_security_group);
    }

    /**
     * List device groups for one OS.
     *
     * @param string $token
     * @param string $bearer
     * @param string $os
     * @param int|null $is_security_group
     * @return array{ok:bool,groups?:array,message?:string,rate_limited?:bool,raw_rows?:int}
     */
    private function mosyle_list_device_groups_for_os($token, $bearer, $os, $is_security_group = 0)
    {
        $groups = [];
        $page = 1;
        $page_size = 50;

        while ($page <= 100) {
            $options = [
                'os' => $os,
                'page' => $page,
                'page_size' => $page_size,
            ];
            if ($is_security_group !== null) {
                $options['is_security_group'] = (int) $is_security_group;
            }
            $payload = json_encode([
                'operation' => 'list_devicegroup',
                'options' => $options,
            ]);
            $headers = [
                'Content-Type: application/json',
                "accessToken: $token",
                'Authorization: Bearer ' . $bearer,
            ];
            list($result, $httpCode, $curlErrno, $curlError) = $this->mosyle_curl_post(
                'https://businessapi.mosyle.com/v1/devicegroups',
                $headers,
                $payload
            );

            if ($result === false) {
                return ['ok' => false, 'message' => 'Mosyle groups list failed: ' . ($curlError ?: 'curl error ' . $curlErrno)];
            }
            if ($httpCode === 429) {
                return ['ok' => false, 'rate_limited' => true, 'message' => 'Mosyle API rate limit reached'];
            }
            if ($httpCode === 401) {
                return ['ok' => false, 'auth_expired' => true, 'message' => 'Mosyle authentication expired'];
            }
            if ($httpCode !== 200) {
                return ['ok' => false, 'message' => "Mosyle groups list HTTP $httpCode: " . substr((string) $result, 0, 300)];
            }

            $decoded = json_decode($result, true);
            if (empty($decoded['status']) || $decoded['status'] !== 'OK') {
                $status = $decoded['status'] ?? 'Error';
                return ['ok' => false, 'message' => "Mosyle groups list status: $status"];
            }

            $response = $decoded['response'] ?? null;
            // Docs show response as array of page objects; some tenants may return an object.
            if (is_array($response) && isset($response['devicegroups'])) {
                $response_row = $response;
            } elseif (is_array($response) && isset($response[0]) && is_array($response[0])) {
                $response_row = $response[0];
            } else {
                $response_row = is_array($response) ? $response : [];
            }
            if (($response_row['status'] ?? '') === 'MISSING_DATA') {
                return ['ok' => false, 'message' => $response_row['info'] ?? 'Missing data for groups list'];
            }

            // API docs use devicegroups; accept aliases + device_count naming variants.
            $batch = $response_row['devicegroups']
                ?? $response_row['device_groups']
                ?? $response_row['groups']
                ?? [];
            if (!is_array($batch)) {
                $batch = [];
            }
            foreach ($batch as $group) {
                $id = isset($group['id']) ? (string) $group['id'] : (isset($group['iddevicegroup']) ? (string) $group['iddevicegroup'] : '');
                $name = isset($group['name']) ? (string) $group['name'] : '';
                if ($id !== '') {
                    $groups[] = [
                        'id' => $id,
                        'name' => $name,
                        'device_numbers' => $group['device_numbers'] ?? $group['device_count'] ?? null,
                    ];
                }
            }

            $got = count($batch);
            $rows_count = isset($response_row['rows_count']) ? (int) $response_row['rows_count'] : 0;
            $api_page_size = isset($response_row['page_size']) ? (int) $response_row['page_size'] : $page_size;
            if ($got === 0) {
                break;
            }
            if ($rows_count > 0 && count($groups) >= $rows_count) {
                break;
            }
            if ($got < $api_page_size) {
                break;
            }
            $page++;
        }

        return ['ok' => true, 'groups' => $groups, 'raw_rows' => count($groups)];
    }

    /**
     * get_info for one device group — returns UDIDs.
     *
     * @param string $token
     * @param string $bearer
     * @param string $iddevicegroup
     * @return array{ok:bool,name?:string,udids?:array,message?:string,rate_limited?:bool}
     */
    private function mosyle_get_devicegroup_info($token, $bearer, $iddevicegroup)
    {
        $payload = json_encode([
            'operation' => 'get_info',
            'options' => [
                'iddevicegroup' => (string) $iddevicegroup,
            ],
        ]);
        $headers = [
            'Content-Type: application/json',
            "accessToken: $token",
            'Authorization: Bearer ' . $bearer,
        ];
        list($result, $httpCode, $curlErrno, $curlError) = $this->mosyle_curl_post(
            'https://businessapi.mosyle.com/v1/devicegroups',
            $headers,
            $payload
        );

        if ($result === false) {
            return ['ok' => false, 'message' => 'Mosyle get_info failed: ' . ($curlError ?: 'curl error ' . $curlErrno)];
        }
        if ($httpCode === 429) {
            return ['ok' => false, 'rate_limited' => true, 'message' => 'Mosyle API rate limit reached'];
        }
        if ($httpCode === 401) {
            return ['ok' => false, 'auth_expired' => true, 'message' => 'Mosyle authentication expired'];
        }
        if ($httpCode !== 200) {
            return ['ok' => false, 'message' => "Mosyle get_info HTTP $httpCode"];
        }

        $decoded = json_decode($result, true);
        if (empty($decoded['status']) || $decoded['status'] !== 'OK') {
            $status = $decoded['status'] ?? 'Error';
            return ['ok' => false, 'message' => "Mosyle get_info status: $status"];
        }

        $devicegroup = $decoded['response']['devicegroup'] ?? null;
        if (!is_array($devicegroup)) {
            // Some responses nest under response[0]
            $devicegroup = $decoded['response'][0]['devicegroup'] ?? [];
        }
        if (($decoded['response']['status'] ?? '') === 'MISSING_DATA'
            || ($decoded['response'][0]['status'] ?? '') === 'MISSING_DATA') {
            return ['ok' => false, 'message' => 'Missing iddevicegroup'];
        }

        $udids = $devicegroup['udids'] ?? [];
        if (!is_array($udids)) {
            $udids = [];
        }

        return [
            'ok' => true,
            'name' => isset($devicegroup['name']) ? (string) $devicegroup['name'] : '',
            'udids' => $udids,
        ];
    }

    /**
     * Stamp device_groups JSON onto each device using a udid → groups map.
     *
     * @param array $devices
     * @param array $udid_map
     * @return array
     */
    private function mosyle_apply_groups_to_devices(array $devices, array $udid_map)
    {
        foreach ($devices as &$device) {
            $udid = isset($device['deviceudid']) ? strtoupper((string) $device['deviceudid']) : '';
            if ($udid === '' || empty($udid_map[$udid]) || !is_array($udid_map[$udid])) {
                $device['device_groups'] = [];
                continue;
            }
            $ids = [];
            foreach ($udid_map[$udid] as $entry) {
                if (is_array($entry)) {
                    $id = (string) ($entry['id'] ?? '');
                } else {
                    $id = (string) $entry;
                }
                if ($id !== '') {
                    $ids[] = $id;
                }
            }
            $device['device_groups'] = array_values(array_unique($ids));
        }
        unset($device);
        return $devices;
    }

    /**
     * Add group membership onto a UDID map for one group.
     *
     * @param array $udid_map
     * @param string $group_id
     * @param string $group_name
     * @param array $udids
     * @return array
     */
    private function mosyle_accumulate_group_membership(array $udid_map, $group_id, $group_name, array $udids)
    {
        $gid = (string) $group_id;
        if ($gid === '') {
            return $udid_map;
        }
        foreach ($udids as $udid) {
            $udid = strtoupper((string) $udid);
            if ($udid === '') {
                continue;
            }
            if (!isset($udid_map[$udid])) {
                $udid_map[$udid] = [];
            }
            $udid_map[$udid][] = $gid;
        }
        return $udid_map;
    }

    /**
     * Append one group-info batch onto cached devices (no full reverse-index rewrite).
     *
     * @param string $org
     * @param array $udid_to_gids
     * @param array $catalog
     * @param bool $clear_absent after a full groups scan, Macs missing from the map get []
     * @return true|string true or an error message
     */
    private function mosyle_merge_groups_into_client_data($org, array $udid_to_gids, array $catalog, $clear_absent = false)
    {
        if ($udid_to_gids === [] && !$clear_absent) {
            return true;
        }
        $cacheRow = $this->mosyle_cache_latest($org . '_client_data');
        $payload = ($cacheRow && is_string($cacheRow->value))
            ? $this->mosyle_json_decode($cacheRow->value)
            : null;
        if (!is_array($payload) || ($payload['status'] ?? '') !== 'OK'
            || !isset($payload['response'][0]['devices']) || !is_array($payload['response'][0]['devices'])) {
            if ($this->mosyle_rebuild_client_data_from_pages($org)) {
                $cacheRow = $this->mosyle_cache_latest($org . '_client_data');
                $payload = ($cacheRow && is_string($cacheRow->value))
                    ? $this->mosyle_json_decode($cacheRow->value)
                    : null;
            }
        }
        if (!is_array($payload) || ($payload['status'] ?? '') !== 'OK') {
            return $this->mosyle_client_data_unread_reason($cacheRow->value ?? null);
        }
        if (!isset($payload['response'][0]['devices']) || !is_array($payload['response'][0]['devices'])) {
            return 'Device cache has no devices';
        }
        if (!isset($payload['group_catalog']) || !is_array($payload['group_catalog'])) {
            $payload['group_catalog'] = [];
        }
        foreach ($catalog as $id => $name) {
            $payload['group_catalog'][(string) $id] = (string) $name;
        }
        foreach ($payload['response'][0]['devices'] as &$device) {
            $udid = isset($device['deviceudid']) ? strtoupper((string) $device['deviceudid']) : '';
            if ($udid === '' || empty($udid_to_gids[$udid]) || !is_array($udid_to_gids[$udid])) {
                if ($clear_absent) {
                    $device['device_groups'] = [];
                }
                continue;
            }
            $ids = [];
            if (!$clear_absent && !empty($device['device_groups'])) {
                $ids = $this->mosyle_compact_group_ids($device['device_groups'], $payload['group_catalog']);
            }
            foreach ($udid_to_gids[$udid] as $gid) {
                $gid = (string) $gid;
                if ($gid !== '') {
                    $ids[] = $gid;
                }
            }
            $device['device_groups'] = array_values(array_unique($ids));
        }
        unset($device);
        $json = $this->mosyle_json_encode($payload);
        if ($json === false) {
            return 'Failed to encode grouped device cache';
        }
        if (strlen($json) > $this->mosyle_cache_value_max_bytes()) {
            return 'Grouped device cache exceeds the 16MB cache column';
        }
        $ts = ($cacheRow && $cacheRow->timestamp) ? (int) $cacheRow->timestamp : time();
        if (!$this->mosyle_cache_store($org . '_client_data', $json, $ts)) {
            return 'Failed to write grouped device cache';
        }
        if (!$this->mosyle_client_data_stored_ok($org, strlen($json))) {
            return 'Grouped device cache did not store';
        }
        return true;
    }

    /**
     * Drop in-progress paged-fetch state for an org.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_clear_paged_fetch($org)
    {
        $this->mosyle_clear_fetch_bearer($org);
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_fetch_work')
            ->delete();
        $this->mosyle_clear_fetch_pages($org);
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_groups_work')
            ->delete();
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_fetch_lock')
            ->delete();
        $this->mosyle_clear_fetch_activity($org);
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_devices_saved')
            ->delete();
    }

    /**
     * Drop per-page device blobs for an in-progress Admin Fetch.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_clear_fetch_pages($org)
    {
        $prefix = $org . '_fetch_page_';
        // LIKE may over-match when org contains "_"; keep only exact prefix rows.
        $rows = munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', 'like', $prefix . '%')
            ->get(['id', 'property']);
        $ids = [];
        foreach ($rows as $row) {
            if (strpos((string) $row->property, $prefix) === 0) {
                $ids[] = $row->id;
            }
        }
        if ($ids !== []) {
            munkireport\models\Cache::whereIn('id', $ids)->delete();
        }
    }

    /**
     * Record Admin Fetch start time for an org (page 1).
     *
     * @param string $org
     * @return void
     */
    private function mosyle_mark_fetch_started($org)
    {
        $this->mosyle_cache_store($org . '_fetch_started', (string) time());
    }

    /**
     * Persist elapsed Admin Fetch duration for an org and clear the start marker.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_record_fetch_duration($org)
    {
        $started_row = $this->mosyle_cache_latest($org . '_fetch_started', ['value']);
        $started = $started_row ? $started_row->value : null;

        if ($started !== null && $started !== '') {
            $this->mosyle_store_fetch_duration($org, time() - (int) $started);
        }

        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_fetch_started')
            ->delete();
        $this->mosyle_clear_fetch_activity($org);
    }

    /**
     * Short 2–3 word Admin Fetch phase for the live duration cell.
     *
     * @param string $org
     * @param string $label
     * @return void
     */
    private function mosyle_set_fetch_activity($org, $label)
    {
        $label = trim((string) $label);
        if ($label === '') {
            return;
        }
        $this->mosyle_cache_store($org . '_fetch_activity', $label);
    }

    /**
     * Drop the live Admin Fetch activity label.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_clear_fetch_activity($org)
    {
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_fetch_activity')
            ->delete();
    }

    /**
     * Format seconds as a short human duration (e.g. 45s, 2m 10s).
     *
     * @param int $seconds
     * @return string
     */
    private function mosyle_format_duration($seconds)
    {
        $seconds = max(0, (int) $seconds);
        if ($seconds < 60) {
            return $seconds . 's';
        }
        $hours = (int) floor($seconds / 3600);
        $minutes = (int) floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;
        if ($hours > 0) {
            return $hours . 'h ' . $minutes . 'm ' . $secs . 's';
        }
        return $minutes . 'm ' . $secs . 's';
    }

    /**
     * JSON-encode cache payloads. Substitutes invalid UTF-8 so group names cannot
     * make json_encode() return false (which used to store a broken cache row).
     *
     * @param mixed $data
     * @return string|false
     */
    private function mosyle_json_encode($data)
    {
        $json = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            error_log('Mosyle json_encode failed: ' . json_last_error_msg());
            return false;
        }
        return $json;
    }

    private function mosyle_json_decode($json)
    {
        if (!is_string($json) || $json === '') {
            return null;
        }
        $decoded = json_decode($json, true, 512, JSON_INVALID_UTF8_IGNORE);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * cache.value is MEDIUMTEXT (16,777,215 bytes). Truncated JSON will not decode.
     *
     * @return int
     */
    private function mosyle_cache_value_max_bytes()
    {
        return 16777215;
    }

    /**
     * Latest cache row for a mosyle property (cache.module+property is not unique).
     *
     * @param string $property
     * @param array $columns
     * @return object|null
     */
    private function mosyle_cache_latest($property, array $columns = ['*'])
    {
        return munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $property)
            ->orderBy('id', 'desc')
            ->first($columns);
    }

    /**
     * Per-serial cooldown between live Mosyle API pulls from the client tab.
     *
     * @return int
     */
    private function mosyle_live_pull_cooldown_seconds()
    {
        return 60;
    }

    /**
     * Cache property for a device's last live pull.
     *
     * @param string $serial
     * @return string
     */
    private function mosyle_live_pull_cooldown_property($serial)
    {
        return 'live_pull_' . $serial;
    }

    /**
     * Atomically start a live-pull cooldown window for this serial.
     * Returns retry_after seconds when the window is still active (not acquired).
     *
     * @param string $serial
     * @return array{ok:bool,retry_after:int}
     */
    private function mosyle_live_pull_try_acquire($serial)
    {
        $property = $this->mosyle_live_pull_cooldown_property($serial);
        $cooldown = $this->mosyle_live_pull_cooldown_seconds();
        $now = time();
        $cutoff = $now - $cooldown;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $row = $this->mosyle_cache_latest($property, ['id', 'value', 'timestamp']);
            if ($row) {
                $ts = (int) $row->timestamp;
                if ($ts > $cutoff) {
                    $wait = $cooldown - ($now - $ts);
                    return ['ok' => false, 'retry_after' => $wait > 0 ? $wait : 1];
                }

                $token = bin2hex(random_bytes(8));
                $updated = munkireport\models\Cache::where('module', 'mosyle')
                    ->where('id', $row->id)
                    ->where('timestamp', '<=', $cutoff)
                    ->update(['value' => $token, 'timestamp' => $now]);
                if ($updated > 0) {
                    munkireport\models\Cache::where('module', 'mosyle')
                        ->where('property', $property)
                        ->where('id', '!=', $row->id)
                        ->delete();
                    return ['ok' => true, 'retry_after' => 0];
                }
                continue;
            }

            // First write: create then elect lowest id (cache.module+property is not unique).
            $token = bin2hex(random_bytes(8));
            try {
                munkireport\models\Cache::create([
                    'module' => 'mosyle',
                    'property' => $property,
                    'value' => $token,
                    'timestamp' => $now,
                ]);
            } catch (\Exception $e) {
                continue;
            }

            $winner = munkireport\models\Cache::where('module', 'mosyle')
                ->where('property', $property)
                ->orderBy('id', 'asc')
                ->first();
            if (!$winner || (string) $winner->value !== $token) {
                munkireport\models\Cache::where('module', 'mosyle')
                    ->where('property', $property)
                    ->where('value', $token)
                    ->delete();
                continue;
            }

            return ['ok' => true, 'retry_after' => 0];
        }

        return ['ok' => false, 'retry_after' => $cooldown];
    }

    /**
     * Drop the live-pull cooldown so a transient API failure can be retried.
     *
     * @param string $serial
     * @return void
     */
    private function mosyle_live_pull_cooldown_clear($serial)
    {
        $property = $this->mosyle_live_pull_cooldown_property($serial);
        $row = $this->mosyle_cache_latest($property, ['id']);
        if ($row) {
            munkireport\models\Cache::where('module', 'mosyle')
                ->where('id', $row->id)
                ->update(['value' => '0', 'timestamp' => 0]);
        }
    }

    /**
     * Write one mosyle cache value; drop duplicate rows for the same property.
     *
     * @param string $property
     * @param string $value
     * @param int|null $timestamp
     * @return bool
     */
    private function mosyle_cache_store($property, $value, $timestamp = null)
    {
        $ts = $timestamp ?? time();
        // Load ids only — never hydrate mediumtext blobs just to update them.
        $rows = munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $property)
            ->orderBy('id', 'asc')
            ->get(['id']);
        if ($rows->isEmpty()) {
            try {
                munkireport\models\Cache::create([
                    'module' => 'mosyle',
                    'property' => $property,
                    'value' => $value,
                    'timestamp' => $ts,
                ]);
            } catch (\Exception $e) {
                error_log('Mosyle cache store failed for ' . $property . ': ' . $e->getMessage());
                return false;
            }
            return true;
        }
        $keep = $rows->pop();
        try {
            munkireport\models\Cache::where('module', 'mosyle')
                ->where('id', $keep->id)
                ->update(['value' => $value, 'timestamp' => $ts]);
            $extra_ids = $rows->pluck('id')->all();
            if ($extra_ids !== []) {
                munkireport\models\Cache::whereIn('id', $extra_ids)->delete();
            }
        } catch (\Exception $e) {
            error_log('Mosyle cache store failed for ' . $property . ': ' . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * Persist org device/group totals for the admin table (tiny JSON, not the payload).
     *
     * @param string $org
     * @param int|null $device_count
     * @param int|null $group_count
     * @return void
     */
    private function mosyle_store_inventory_counts($org, $device_count = null, $group_count = null)
    {
        if ($device_count === null && $group_count === null) {
            return;
        }
        $row = $this->mosyle_cache_latest($org . '_inventory', ['value']);
        $data = $row ? $this->mosyle_json_decode($row->value) : null;
        if (!is_array($data)) {
            $data = [];
        }
        if ($device_count !== null) {
            $data['devices'] = (int) $device_count;
        }
        if ($group_count !== null) {
            $data['groups'] = (int) $group_count;
        }
        $json = $this->mosyle_json_encode($data);
        if ($json === false) {
            return;
        }
        $this->mosyle_cache_store($org . '_inventory', $json);
    }

    /**
     * True if {org}_client_data was written after this Admin Fetch started.
     * Used so a missing fetch_work row cannot skip ahead to groups without a save.
     *
     * @param string $org
     * @return bool
     */
    private function mosyle_client_data_saved_this_fetch($org)
    {
        $flag = $this->mosyle_cache_latest($org . '_devices_saved', ['value']);
        return $flag && (string) $flag->value === '1';
    }

    /**
     * Remember that this Admin Fetch wrote devices (Last Update stays until groups finish).
     *
     * @param string $org
     * @return void
     */
    private function mosyle_mark_devices_saved($org)
    {
        $this->mosyle_cache_store($org . '_devices_saved', '1');
        $this->mosyle_store_devices_fetched($org);
    }

    /**
     * Set {org}_client_data.timestamp without rewriting the payload.
     *
     * @param string $org
     * @param int $timestamp
     * @return void
     */
    private function mosyle_touch_client_data($org, $timestamp)
    {
        $row = $this->mosyle_cache_latest($org . '_client_data', ['id']);
        if (!$row) {
            return;
        }
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('id', $row->id)
            ->update(['timestamp' => (int) $timestamp]);
    }

    /**
     * Prefix of {org}_client_data for admin status (do not load the full blob).
     *
     * @param string $org
     * @return object|null
     */
    private function mosyle_client_data_meta($org)
    {
        $driver = munkireport\models\Cache::query()->getConnection()->getDriverName();
        $prefixSql = ($driver === 'sqlite') ? 'substr(value, 1, 80)' : 'LEFT(value, 80)';
        return munkireport\models\Cache::query()
            ->where('module', 'mosyle')
            ->where('property', $org . '_client_data')
            ->orderBy('id', 'desc')
            ->select('timestamp')
            ->selectRaw($prefixSql . ' as value_prefix')
            ->first();
    }

    /**
     * id → name map from a list_devicegroup batch.
     *
     * @param array $groups
     * @return array
     */
    private function mosyle_group_catalog(array $groups)
    {
        $catalog = [];
        foreach ($groups as $group) {
            $id = isset($group['id']) ? (string) $group['id'] : '';
            if ($id === '') {
                continue;
            }
            $catalog[$id] = isset($group['name']) ? (string) $group['name'] : '';
        }
        return $catalog;
    }

    /**
     * Persist fetch duration (if started) and clear in-progress Admin Fetch state.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_finish_admin_fetch($org)
    {
        $this->mosyle_record_fetch_duration($org);
        $this->mosyle_clear_paged_fetch($org);
    }

    /**
     * Mark Admin Fetch in progress so auto-refresh cannot overwrite the org cache.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_set_fetch_lock($org)
    {
        $this->mosyle_cache_store($org . '_fetch_lock', '1');
    }

    /**
     * Clear only device fetch work; keep bearer for the groups phase.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_clear_device_fetch_work($org)
    {
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_fetch_work')
            ->delete();
        // Keep fetch_page_* until the org finishes so groups can rebuild
        // client_data if the combined JSON was truncated on write.
    }

    /**
     * Last Admin Fetch outcome for the status column (OK or an error line).
     * Kept after locks are cleared so a failed run cannot look like OK.
     *
     * @param string $org
     * @param string $message
     * @return void
     */
    private function mosyle_set_fetch_result($org, $message)
    {
        $message = trim((string) $message);
        if ($message === '') {
            $message = 'Fetch failed';
        }
        $this->mosyle_cache_store($org . '_fetch_result', $message);
    }

    /**
     * Record a failed Admin Fetch, persist duration, and drop in-progress state.
     *
     * @param string $org
     * @param string $message
     * @return void
     */
    private function mosyle_fail_admin_fetch($org, $message)
    {
        $this->mosyle_set_fetch_result($org, $message);
        $this->mosyle_finish_admin_fetch($org);
    }

    /**
     * Record a successful Admin Fetch and drop in-progress state.
     *
     * @param string $org
     * @return void
     */
    private function mosyle_succeed_admin_fetch($org)
    {
        $now = time();
        $this->mosyle_touch_client_data($org, $now);
        $this->mosyle_cache_store($org . '_fetch_completed', (string) $now, $now);
        $this->mosyle_store_groups_fetched($org, $now);
        $this->mosyle_set_fetch_result($org, 'OK');
        $this->mosyle_finish_admin_fetch($org);
    }

    /**
     * Devices-list TTL: 30 minutes, or 1 hour while rate-limited.
     *
     * @param string $org
     * @return int
     */
    private function mosyle_devices_cache_timeout($org)
    {
        $rate_limit_info = $this->mosyle_cache_latest($org . '_rate_limit', ['value']);
        return ($rate_limit_info && $rate_limit_info->value) ? 3600 : 1800;
    }

    /**
     * Groups membership TTL (6 hours).
     *
     * @return int
     */
    private function mosyle_groups_cache_timeout()
    {
        return 21600;
    }

    /**
     * @param string $org
     * @param int|null $timestamp
     * @return void
     */
    private function mosyle_store_devices_fetched($org, $timestamp = null)
    {
        $ts = $timestamp !== null ? (int) $timestamp : time();
        $this->mosyle_cache_store($org . '_devices_fetched', (string) $ts, $ts);
    }

    /**
     * @param string $org
     * @param int|null $timestamp
     * @return void
     */
    private function mosyle_store_groups_fetched($org, $timestamp = null)
    {
        $ts = $timestamp !== null ? (int) $timestamp : time();
        $this->mosyle_cache_store($org . '_groups_fetched', (string) $ts, $ts);
    }

    /**
     * Unix time of last successful devices list, or null.
     * Falls back to client_data.timestamp when the stamp is missing.
     *
     * @param string $org
     * @return int|null
     */
    private function mosyle_devices_fetched_ts($org)
    {
        $row = $this->mosyle_cache_latest($org . '_devices_fetched', ['value', 'timestamp']);
        if ($row && $row->value !== null && $row->value !== '') {
            return (int) $row->value;
        }
        if ($row && $row->timestamp) {
            return (int) $row->timestamp;
        }
        $meta = $this->mosyle_client_data_meta($org);
        if ($meta && !empty($meta->timestamp)) {
            return (int) $meta->timestamp;
        }
        return null;
    }

    /**
     * Unix time of last successful groups scan, or null.
     *
     * @param string $org
     * @return int|null
     */
    private function mosyle_groups_fetched_ts($org)
    {
        $row = $this->mosyle_cache_latest($org . '_groups_fetched', ['value', 'timestamp']);
        if ($row && $row->value !== null && $row->value !== '') {
            return (int) $row->value;
        }
        if ($row && $row->timestamp) {
            return (int) $row->timestamp;
        }
        return null;
    }

    /**
     * @param string $org
     * @return bool
     */
    private function mosyle_devices_stale($org)
    {
        $ts = $this->mosyle_devices_fetched_ts($org);
        if ($ts === null) {
            return true;
        }
        return time() > ($ts + $this->mosyle_devices_cache_timeout($org));
    }

    /**
     * @param string $org
     * @return bool
     */
    private function mosyle_groups_stale($org)
    {
        $ts = $this->mosyle_groups_fetched_ts($org);
        if ($ts === null) {
            return true;
        }
        return time() > ($ts + $this->mosyle_groups_cache_timeout());
    }

    /**
     * Normalize serials for cache index / merge comparisons.
     *
     * @param string $serial
     * @return string
     */
    private function mosyle_normalize_serial($serial)
    {
        return strtoupper(trim((string) $serial));
    }

    /**
     * True while Admin paged device or groups fetch work exists for this org.
     * Stale locks/work older than 2 hours are ignored so a crashed fetch cannot
     * block auto-refresh forever. Check-in refresh_lock is not included — that
     * would make admin page retries treat a background pull as an admin session.
     *
     * @param string $org
     * @return bool
     */
    private function mosyle_org_fetch_in_progress($org)
    {
        $max_age = 7200;
        $now = time();
        $props = [$org . '_fetch_lock', $org . '_fetch_work', $org . '_groups_work'];
        foreach ($props as $property) {
            $row = $this->mosyle_cache_latest($property, ['id', 'timestamp']);
            if ($row && ($now - (int) $row->timestamp) < $max_age) {
                return true;
            }
        }
        return false;
    }

    /**
     * Acquire a short-lived same-org refresh lock. Returns an owner token, or
     * false if another fetch already holds it.
     *
     * @param string $org
     * @return string|false
     */
    private function mosyle_try_acquire_refresh_lock($org)
    {
        $property = $org . '_refresh_lock';
        $now = time();
        // Long enough for large-org device+groups background refresh (e.g. Economist).
        $max_age = 900;

        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $property)
            ->where('timestamp', '<', $now - $max_age)
            ->delete();

        $existing = munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $property)
            ->first();
        if ($existing) {
            return false;
        }

        $token = bin2hex(random_bytes(8));
        munkireport\models\Cache::create([
            'module' => 'mosyle',
            'property' => $property,
            'value' => $token,
            'timestamp' => $now,
        ]);

        $winner = munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $property)
            ->orderBy('id', 'asc')
            ->first();
        if (!$winner || (string) $winner->value !== $token) {
            munkireport\models\Cache::where('module', 'mosyle')
                ->where('property', $property)
                ->where('value', $token)
                ->delete();
            return false;
        }

        return $token;
    }

    /**
     * @param string $org
     * @param string $token
     * @return void
     */
    private function mosyle_release_refresh_lock($org, $token)
    {
        if ($token === '') {
            return;
        }
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_refresh_lock')
            ->where('value', $token)
            ->delete();
    }

    /**
     * Keep a held refresh lock from looking stale during a long device list.
     *
     * @param string $org
     * @param string $token
     * @return void
     */
    private function mosyle_touch_refresh_lock($org, $token)
    {
        if ($token === '') {
            return;
        }
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_refresh_lock')
            ->where('value', $token)
            ->update(['timestamp' => time()]);
    }

    /**
     * Persist last fetch duration for the admin table (admin or background).
     *
     * @param string $org
     * @param int $seconds
     * @return void
     */
    private function mosyle_store_fetch_duration($org, $seconds)
    {
        $this->mosyle_cache_store($org . '_fetch_duration', (string) max(0, (int) $seconds));
    }

    /**
     * Persist short-lived fetch bearer in cache only.
     * Session is closed before paging API work, so $_SESSION writes would be discarded.
     *
     * @param string $org
     * @param string $bearer
     * @return void
     */
    private function mosyle_store_fetch_bearer($org, $bearer)
    {
        // Purged after 20 minutes / on finish/fail. Plaintext at rest for multi-request paging.
        $this->mosyle_cache_store($org . '_fetch_bearer', (string) $bearer);
    }

    /**
     * @param string $org
     * @return string|null
     */
    private function mosyle_get_fetch_bearer($org)
    {
        $cached = $this->mosyle_cache_latest($org . '_fetch_bearer', ['value', 'timestamp']);
        if (!$cached || !is_string($cached->value) || $cached->value === '') {
            return null;
        }
        // Bearer tokens last about 24h at Mosyle. Drop ours after 20 minutes
        // so an abandoned Admin Fetch does not keep a usable token in cache.
        if ((time() - (int) $cached->timestamp) > 1200) {
            $this->mosyle_clear_fetch_bearer($org);
            return null;
        }
        return $cached->value;
    }

    /**
     * @param string $org
     * @return void
     */
    private function mosyle_clear_fetch_bearer($org)
    {
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_fetch_bearer')
            ->delete();
    }

    private function mosyle_load_client_payload($org)
    {
        $row = $this->mosyle_cache_latest($org . '_client_data', ['value']);
        if (!$row || !is_string($row->value) || $row->value === '') {
            return null;
        }
        return $this->mosyle_json_decode($row->value);
    }

    /**
     * Reduce device_groups to id strings and collect names into $catalog.
     *
     * @param mixed $groups
     * @param array $catalog
     * @return array
     */
    private function mosyle_compact_group_ids($groups, array &$catalog)
    {
        if (!is_array($groups)) {
            return [];
        }
        $ids = [];
        foreach ($groups as $g) {
            if (is_array($g)) {
                $id = (string) ($g['id'] ?? '');
                $name = (string) ($g['name'] ?? '');
                if ($id === '') {
                    continue;
                }
                $ids[] = $id;
                if ($name !== '' && !isset($catalog[$id])) {
                    $catalog[$id] = $name;
                }
                continue;
            }
            $id = (string) $g;
            if ($id !== '') {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Decode a Mosyle field that may already be an array or a JSON string.
     *
     * @param mixed $value
     * @return array
     */
    private function mosyle_as_array($value)
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * True when OSUpdateStatus is a DDM object, not a classic MDM status list.
     *
     * @param array $data
     * @return bool
     */
    private function mosyle_os_update_status_is_ddm(array $data)
    {
        if ($data === [] || array_key_exists(0, $data)) {
            return false;
        }
        foreach (['InstallState', 'PendingVersion', 'FailureReason', 'InstallReason', 'SoftwareUpdateDeviceID'] as $key) {
            if (array_key_exists($key, $data)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Keep only listing/tab keys from bulky OSUpdateStatus payloads.
     * Classic MDM is a list of {Status, ProductKey}; DDM is one object.
     * Names/version are copied from AvailableOSUpdates by ProductKey.
     *
     * @param mixed $value
     * @param mixed $available AvailableOSUpdates payload for name lookup
     * @return array
     */
    private function mosyle_slim_os_update_status($value, $available = null)
    {
        $data = $this->mosyle_as_array($value);
        if ($this->mosyle_os_update_status_is_ddm($data)) {
            $row = [];
            if (isset($data['InstallState']) && $data['InstallState'] !== '') {
                $row['InstallState'] = $data['InstallState'];
            }
            if (!empty($data['PendingVersion'])) {
                $row['PendingVersion'] = $data['PendingVersion'];
            }
            if (!empty($data['FailureReason'])) {
                $row['FailureReason'] = $data['FailureReason'];
            }
            return $row;
        }
        $avail = [];
        foreach ($this->mosyle_as_array($available) as $update) {
            if (!is_array($update)) {
                continue;
            }
            $pk = $update['ProductKey'] ?? $update['productKey'] ?? '';
            if ($pk !== '') {
                $avail[$pk] = $update;
            }
        }
        $out = [];
        foreach ($data as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = [];
            if (isset($item['Status']) || isset($item['status'])) {
                $row['Status'] = $item['Status'] ?? $item['status'];
            }
            $pk = $item['ProductKey'] ?? $item['productKey'] ?? '';
            if ($pk !== '') {
                $row['ProductKey'] = $pk;
                if (isset($avail[$pk])) {
                    if (!empty($avail[$pk]['HumanReadableName'])) {
                        $row['HumanReadableName'] = $avail[$pk]['HumanReadableName'];
                    }
                    if (!empty($avail[$pk]['Version'])) {
                        $row['Version'] = $avail[$pk]['Version'];
                    }
                } else {
                    $fromKey = $this->mosyle_name_from_product_key($pk);
                    if ($fromKey) {
                        $row['HumanReadableName'] = $fromKey['HumanReadableName'];
                        $row['Version'] = $fromKey['Version'];
                    }
                }
            }
            if (isset($item['DownloadPercentComplete']) && $item['DownloadPercentComplete'] !== '') {
                $row['DownloadPercentComplete'] = $item['DownloadPercentComplete'];
            }
            if ($row !== []) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * Derive a display name from Apple ProductKey when AvailableOSUpdates has no match.
     * MSU_UPDATE_{build}_patch_{version}_{major|minor} → macOS [codename] {version}
     *
     * @param string $productKey
     * @return array{HumanReadableName: string, Version: string}|null
     */
    private function mosyle_name_from_product_key($productKey)
    {
        if (!is_string($productKey) || $productKey === '') {
            return null;
        }
        if (!preg_match('/^MSU_UPDATE_[^_]+_patch_([\d.]+)_(major|minor)$/i', $productKey, $m)) {
            return null;
        }
        $version = $m[1];
        $displayVersion = $version;
        if (strtolower($m[2]) === 'major' && preg_match('/^(\d+)\.0$/', $version, $vm)) {
            $displayVersion = $vm[1];
        }
        $major = (int) explode('.', $version)[0];
        $names = [
            11 => 'Big Sur',
            12 => 'Monterey',
            13 => 'Ventura',
            14 => 'Sonoma',
            15 => 'Sequoia',
            26 => 'Tahoe',
        ];
        $name = isset($names[$major])
            ? 'macOS ' . $names[$major] . ' ' . $displayVersion
            : 'macOS ' . $displayVersion;
        return [
            'HumanReadableName' => $name,
            'Version' => $version,
        ];
    }

    /**
     * Keep only listing/tab keys from bulky AvailableOSUpdates objects.
     *
     * @param mixed $value
     * @return array
     */
    private function mosyle_slim_available_os_updates($value)
    {
        $out = [];
        foreach ($this->mosyle_as_array($value) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $row = [];
            if (!empty($item['HumanReadableName'])) {
                $row['HumanReadableName'] = $item['HumanReadableName'];
            }
            if (!empty($item['Version'])) {
                $row['Version'] = $item['Version'];
            }
            if (!empty($item['ProductKey'])) {
                $row['ProductKey'] = $item['ProductKey'];
            }
            if (!empty($item['IsCritical'])) {
                $row['IsCritical'] = $item['IsCritical'];
            }
            if ($row !== []) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * Keep the four ManagementStatus flags the model reads.
     *
     * @param mixed $value
     * @return array
     */
    private function mosyle_slim_management_status($value)
    {
        $data = $this->mosyle_as_array($value);
        $out = [];
        foreach (['EnrolledViaDEP', 'IsActivationLockManageable', 'IsUserEnrollment', 'UserApprovedEnrollment'] as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            }
        }
        return $out;
    }

    /**
     * Keep ADE admin shortName only.
     *
     * @param mixed $value
     * @return array
     */
    private function mosyle_slim_ade_admin($value)
    {
        $out = [];
        foreach ($this->mosyle_as_array($value) as $item) {
            if (is_array($item) && isset($item['shortName']) && $item['shortName'] !== '') {
                $out[] = ['shortName' => $item['shortName']];
            }
        }
        return $out;
    }

    /**
     * Drop unused Mosyle keys and shrink nested update blobs before cache write.
     *
     * @param array $device
     * @return array
     */
    private function mosyle_slim_cached_device(array $device)
    {
        $keep = array_flip($this->mosyle_specific_columns());
        $keep['device_groups'] = true;
        $out = [];
        foreach ($device as $key => $value) {
            if (!isset($keep[$key])) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            if ($key === 'OSUpdateStatus') {
                $slim = $this->mosyle_slim_os_update_status($value, $device['AvailableOSUpdates'] ?? null);
                if ($slim !== []) {
                    $out[$key] = $slim;
                }
                continue;
            }
            if ($key === 'AvailableOSUpdates') {
                $slim = $this->mosyle_slim_available_os_updates($value);
                if ($slim !== []) {
                    $out[$key] = $slim;
                }
                continue;
            }
            if ($key === 'ManagementStatus') {
                $slim = $this->mosyle_slim_management_status($value);
                if ($slim !== []) {
                    $out[$key] = $slim;
                }
                continue;
            }
            if ($key === 'AutoSetupAdminAccounts') {
                $slim = $this->mosyle_slim_ade_admin($value);
                if ($slim !== []) {
                    $out[$key] = $slim;
                }
                continue;
            }
            $out[$key] = $value;
        }
        return $out;
    }

    /**
     * @param array $devices
     * @return array
     */
    private function mosyle_slim_cached_devices(array $devices)
    {
        $out = [];
        foreach ($devices as $device) {
            if (is_array($device)) {
                $out[] = $this->mosyle_slim_cached_device($device);
            }
        }
        return $out;
    }

    /**
     * Why a client_data blob cannot be used for group merge.
     *
     * @param mixed $raw
     * @return string
     */
    private function mosyle_client_data_unread_reason($raw)
    {
        if (!is_string($raw) || $raw === '') {
            return 'Device cache is empty';
        }
        $len = strlen($raw);
        $decoded = $this->mosyle_json_decode($raw);
        if (!is_array($decoded)) {
            $err = function_exists('json_last_error_msg') ? json_last_error_msg() : 'invalid JSON';
            $cut = ($len >= 16000000) || ($len > 0 && substr(rtrim($raw), -1) !== '}');
            if ($cut) {
                return "Device cache is unreadable ({$len} bytes, truncated JSON)";
            }
            return "Device cache is unreadable ({$len} bytes, {$err})";
        }
        $status = (string) ($decoded['status'] ?? 'missing');
        if ($status !== 'OK') {
            return "Device cache is unreadable (status {$status})";
        }
        return 'Device cache is unreadable';
    }

    /**
     * Confirm the stored client_data row matches what we wrote, without decoding it.
     *
     * @param string $org
     * @param int $expectedBytes
     * @return bool
     */
    private function mosyle_client_data_stored_ok($org, $expectedBytes)
    {
        $driver = munkireport\models\Cache::query()->getConnection()->getDriverName();
        // SQLite LENGTH(text) is characters; cast to blob so we match PHP strlen (bytes).
        $lengthExpr = ($driver === 'sqlite') ? 'length(cast(value as blob))' : 'LENGTH(value)';
        $prefixExpr = ($driver === 'sqlite') ? 'substr(value, 1, 40)' : 'LEFT(value, 40)';
        $row = munkireport\models\Cache::query()
            ->where('module', 'mosyle')
            ->where('property', $org . '_client_data')
            ->orderBy('id', 'desc')
            ->selectRaw($lengthExpr . ' as value_length, ' . $prefixExpr . ' as value_prefix')
            ->first();
        if (!$row) {
            return false;
        }
        $prefix = (string) ($row->value_prefix ?? '');
        $looksOk = (strpos($prefix, '"status":"OK"') !== false)
            || (strpos($prefix, '"status": "OK"') !== false);
        if (!$looksOk) {
            return false;
        }
        return (int) $row->value_length === (int) $expectedBytes;
    }

    /**
     * Rebuild {org}_client_data from Admin Fetch page blobs if they are still cached.
     *
     * @param string $org
     * @return bool
     */
    private function mosyle_rebuild_client_data_from_pages($org)
    {
        $prefix = $org . '_fetch_page_';
        // LIKE may over-match when org contains "_"; keep only exact prefix rows.
        $properties = munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', 'like', $prefix . '%')
            ->pluck('property');
        $properties = $properties instanceof \Illuminate\Support\Collection
            ? $properties->all()
            : (array) $properties;
        $page_nums = [];
        foreach ($properties as $property) {
            $property = (string) $property;
            if (strpos($property, $prefix) !== 0) {
                continue;
            }
            if (preg_match('/_fetch_page_(\d+)$/', $property, $match)) {
                $page_nums[] = (int) $match[1];
            }
        }
        if ($page_nums === []) {
            return false;
        }
        $all = $this->mosyle_collect_fetch_pages($org, (int) max($page_nums));
        if ($all === null) {
            return false;
        }
        return $this->mosyle_save_client_data($org, $all, false, false);
    }

    /**
     * Prior device_groups from org cache, keyed by normalized serial and UDID.
     *
     * @param string $org
     * @return array{0:array,1:array,2:array} serial map, udid map, catalog
     */
    private function mosyle_load_prior_groups_maps($org)
    {
        $by_serial = [];
        $by_udid = [];
        $catalog = [];
        $decoded = $this->mosyle_load_client_payload($org);
        $devices = (is_array($decoded)
            && isset($decoded['response'][0]['devices'])
            && is_array($decoded['response'][0]['devices']))
            ? $decoded['response'][0]['devices']
            : [];
        foreach ($devices as $device) {
            if (!is_array($device) || !array_key_exists('device_groups', $device)) {
                continue;
            }
            $groups = $device['device_groups'];
            $sn = $this->mosyle_normalize_serial($device['serial_number'] ?? '');
            if ($sn !== '') {
                $by_serial[$sn] = $groups;
            }
            $udid = isset($device['deviceudid']) ? strtoupper((string) $device['deviceudid']) : '';
            if ($udid !== '') {
                $by_udid[$udid] = $groups;
            }
            $this->mosyle_compact_group_ids($groups, $catalog);
        }
        if (is_array($decoded)
            && !empty($decoded['group_catalog'])
            && is_array($decoded['group_catalog'])) {
            $catalog = $decoded['group_catalog'] + $catalog;
        }
        return [$by_serial, $by_udid, $catalog];
    }

    /**
     * Restore last full-sync membership onto a devices-only list.
     * The devices list API is not the source of truth for groups — drop any
     * list-API device_groups (including empty arrays) and copy prior values.
     *
     * @param array $devices
     * @param array $prior_groups_by_serial
     * @param array $prior_groups_by_udid
     * @return array
     */
    private function mosyle_merge_preserved_groups(array $devices, array $prior_groups_by_serial, array $prior_groups_by_udid = [])
    {
        foreach ($devices as &$device) {
            if (!is_array($device)) {
                continue;
            }
            unset($device['device_groups']);
            $sn = $this->mosyle_normalize_serial($device['serial_number'] ?? '');
            $udid = isset($device['deviceudid']) ? strtoupper((string) $device['deviceudid']) : '';
            if ($sn !== '' && array_key_exists($sn, $prior_groups_by_serial)) {
                $device['device_groups'] = $prior_groups_by_serial[$sn];
            } elseif ($udid !== '' && array_key_exists($udid, $prior_groups_by_udid)) {
                $device['device_groups'] = $prior_groups_by_udid[$udid];
            }
        }
        unset($device);
        return $devices;
    }

    /**
     * Write merged org device list to the Mosyle cache table.
     * Devices-only refreshes copy prior membership and group_catalog forward.
     *
     * @param string $org
     * @param array $devices
     * @param bool $preserve_groups copy prior membership (check-in / 30m devices
     *        sync). Admin Fetch skips this so the last device page does not
     *        re-decode a huge blob; groups phase then rewrites membership.
     * @param bool $touch_timestamp bump cache.timestamp (false during Admin Fetch until groups finish)
     * @return bool
     */
    private function mosyle_save_client_data($org, $devices, $preserve_groups = true, $touch_timestamp = true)
    {
        $catalog = [];
        if ($preserve_groups) {
            list($prior_groups, $prior_by_udid, $catalog) = $this->mosyle_load_prior_groups_maps($org);
            $devices = $this->mosyle_merge_preserved_groups($devices, $prior_groups, $prior_by_udid);
        }
        $devices = $this->mosyle_slim_cached_devices($devices);
        $payload = [
            'status' => 'OK',
            'response' => [['devices' => $devices]],
        ];
        if ($catalog !== []) {
            $payload['group_catalog'] = $catalog;
        }
        $cache_value = $this->mosyle_json_encode($payload);
        if ($cache_value === false) {
            error_log("Mosyle client_data encode failed for $org");
            return false;
        }
        if (strlen($cache_value) > $this->mosyle_cache_value_max_bytes()) {
            error_log('Mosyle client_data for ' . $org . ' is ' . strlen($cache_value)
                . ' bytes; cache.value max is ' . $this->mosyle_cache_value_max_bytes());
            return false;
        }
        $ts = time();
        if (!$touch_timestamp) {
            $prior = $this->mosyle_cache_latest($org . '_client_data', ['timestamp']);
            if ($prior && $prior->timestamp) {
                $ts = (int) $prior->timestamp;
            }
        }
        if (!$this->mosyle_cache_store($org . '_client_data', $cache_value, $ts)) {
            return false;
        }
        if (!$this->mosyle_client_data_stored_ok($org, strlen($cache_value))) {
            error_log('Mosyle client_data verify failed for ' . $org);
            return false;
        }
        munkireport\models\Cache::where('module', 'mosyle')
            ->where('property', $org . '_rate_limit')
            ->delete();
        $this->mosyle_store_inventory_counts($org, count($devices), null);
        if ($touch_timestamp) {
            $this->mosyle_store_devices_fetched($org, $ts);
        }
        // Cache is already saved. A failure here must not fail the device fetch.
        $this->mosyle_refresh_sync_status_from_devices($devices);
        return true;
    }

    /**
     * Copy last beat onto existing rows and recompute sync status.
     * Serials with no mosyle row are left for the next check-in.
     *
     * @param array $devices
     * @return void
     */
    private function mosyle_refresh_sync_status_from_devices(array $devices)
    {
        try {
            $model = new Mosyle_model();
            $model->refreshSyncFromDeviceList($devices);
        } catch (\Throwable $e) {
            error_log('Mosyle sync status refresh failed: ' . $e->getMessage());
        }
    }

    /**
     * Persist tiny Admin Fetch device-page metadata (not the device list).
     *
     * @param string $org
     * @param int|null $total_rows
     * @param int $page_size
     * @param int $last_page
     * @param int $device_count
     * @return bool
     */
    private function mosyle_persist_fetch_meta($org, $total_rows, $page_size, $last_page, $device_count)
    {
        $value = $this->mosyle_json_encode([
            'total_rows' => $total_rows,
            'page_size' => $page_size,
            'last_page' => (int) $last_page,
            'device_count' => (int) $device_count,
        ]);
        if ($value === false) {
            return false;
        }
        return $this->mosyle_cache_store($org . '_fetch_work', $value);
    }

    /**
     * Persist one device page so large orgs never rewrite the full list mid-fetch.
     *
     * @param string $org
     * @param int $page
     * @param array $devices
     * @return bool
     */
    private function mosyle_persist_fetch_page_devices($org, $page, array $devices)
    {
        $value = $this->mosyle_json_encode(['devices' => array_values($this->mosyle_slim_cached_devices($devices))]);
        if ($value === false) {
            return false;
        }
        return $this->mosyle_cache_store($org . '_fetch_page_' . (int) $page, $value);
    }

    /**
     * Devices from one cached Admin Fetch page, or null if missing/unreadable.
     *
     * @param string $org
     * @param int $page
     * @return array|null
     */
    private function mosyle_load_fetch_page_devices($org, $page)
    {
        $row = $this->mosyle_cache_latest($org . '_fetch_page_' . (int) $page, ['value']);
        $decoded = $row ? $this->mosyle_json_decode($row->value) : null;
        if (!is_array($decoded) || !isset($decoded['devices']) || !is_array($decoded['devices'])) {
            return null;
        }
        return $decoded['devices'];
    }

    /**
     * Concatenate cached device pages 1..$last_page. Null if any page is missing.
     *
     * @param string $org
     * @param int $last_page
     * @return array|null
     */
    private function mosyle_collect_fetch_pages($org, $last_page)
    {
        $all = [];
        $last_page = (int) $last_page;
        for ($p = 1; $p <= $last_page; $p++) {
            $devices = $this->mosyle_load_fetch_page_devices($org, $p);
            if ($devices === null) {
                return null;
            }
            foreach ($devices as $device) {
                $all[] = $device;
            }
        }
        return $all;
    }

    /**
     * Persist in-progress groups list, processed count, and compact membership.
     *
     * @param string $org
     * @param array $groups
     * @param int $processed
     * @param array|null $membership udid → group id strings
     * @param array|null $catalog group id → name
     * @return bool
     */
    private function mosyle_persist_groups_work($org, array $groups, $processed, ?array $membership = null, ?array $catalog = null)
    {
        if ($membership === null || $catalog === null) {
            $existing_row = $this->mosyle_cache_latest($org . '_groups_work', ['value']);
            $existing = $existing_row ? $this->mosyle_json_decode($existing_row->value) : null;
            if (is_array($existing)) {
                if ($membership === null && isset($existing['membership']) && is_array($existing['membership'])) {
                    $membership = $existing['membership'];
                }
                if ($catalog === null && isset($existing['catalog']) && is_array($existing['catalog'])) {
                    $catalog = $existing['catalog'];
                }
            }
        }
        $payload = [
            'groups' => $groups,
            'processed' => (int) $processed,
        ];
        if (is_array($membership) && $membership !== []) {
            $payload['membership'] = $membership;
        }
        if (is_array($catalog) && $catalog !== []) {
            $payload['catalog'] = $catalog;
        }
        $value = $this->mosyle_json_encode($payload);
        if ($value === false) {
            return false;
        }
        if (!$this->mosyle_cache_store($org . '_groups_work', $value)) {
            return false;
        }
        $this->mosyle_store_inventory_counts($org, null, count($groups));
        return true;
    }

    /**
     * Compact membership + catalog stored on groups_work.
     *
     * @param array $work
     * @return array{0:array,1:array}
     */
    private function mosyle_groups_work_maps(array $work)
    {
        $membership = (isset($work['membership']) && is_array($work['membership'])) ? $work['membership'] : [];
        $catalog = (isset($work['catalog']) && is_array($work['catalog'])) ? $work['catalog'] : [];
        return [$membership, $catalog];
    }

    /**
     * Fold one get_info batch into the compact udid → group-id map.
     *
     * @param array $membership
     * @param array $catalog
     * @param array $batch_map
     * @param array $batch_catalog
     * @return array{0:array,1:array}
     */
    private function mosyle_fold_group_membership(array $membership, array $catalog, array $batch_map, array $batch_catalog)
    {
        foreach ($batch_catalog as $id => $name) {
            $catalog[(string) $id] = (string) $name;
        }
        foreach ($batch_map as $udid => $gids) {
            $udid = strtoupper((string) $udid);
            if ($udid === '' || !is_array($gids)) {
                continue;
            }
            if (!isset($membership[$udid]) || !is_array($membership[$udid])) {
                $membership[$udid] = [];
            }
            foreach ($gids as $gid) {
                $gid = (string) $gid;
                if ($gid !== '') {
                    $membership[$udid][] = $gid;
                }
            }
            $membership[$udid] = array_values(array_unique($membership[$udid]));
        }
        return [$membership, $catalog];
    }

    /**
     * Write accumulated group membership onto client_data once.
     *
     * @param string $org
     * @param array $membership
     * @param array $catalog
     * @return true|string
     */
    private function mosyle_save_accumulated_groups($org, array $membership, array $catalog)
    {
        $merged = $this->mosyle_merge_groups_into_client_data($org, $membership, $catalog, true);
        if ($merged !== true) {
            return is_string($merged) ? $merged : 'Failed to save group membership to cache';
        }
        $this->mosyle_store_groups_fetched($org);
        return true;
    }

    /**
     * @param int|null $total_rows
     * @param int $page_size
     * @return int|null
     */
    private function mosyle_device_pages($total_rows, $page_size)
    {
        if ($total_rows && $page_size) {
            return (int) ceil($total_rows / $page_size);
        }
        return null;
    }

    /**
     * Fetch a single Mosyle device page so the admin UI can update progress per page.
     *
     * @param string $org
     * @param int $page
     * @return array
     */
    private function update_mosyle_cache_paged($org, $page)
    {
        set_time_limit(120);

        $enabled = array_values(array_filter(array_map('trim', explode(",", (string) getenv('MOSYLE_ENABLED_ORGS')))));
        if (!in_array($org, $enabled, true)) {
            return [
                'status' => 'error',
                'message' => 'Unknown organization',
                'org' => $org,
                'page' => $page,
                'pages' => null,
                'device_count' => 0,
                'total' => null,
                'done' => true,
            ];
        }

        $page_size = 100;
        $device_count = 0;
        $total_rows = null;
        $effective_page_size = $page_size;
        $token = getenv(strtoupper($org) . "_API");

        if ($page <= 1) {
            // Do not start Admin Fetch over a check-in/background refresh.
            $bg_lock = $this->mosyle_cache_latest($org . '_refresh_lock', ['timestamp']);
            if ($bg_lock && (time() - (int) $bg_lock->timestamp) < 900) {
                return [
                    'status' => 'error',
                    'message' => 'Background refresh in progress; try again shortly',
                    'org' => $org,
                    'page' => $page,
                    'pages' => null,
                    'device_count' => 0,
                    'total' => null,
                    'done' => false,
                    'retryable' => true,
                ];
            }
            // Do not wipe another Admin Fetch that is still in progress.
            // retryable=false so the UI does not abort_mosyle_fetch and kill the other tab.
            if ($this->mosyle_org_fetch_in_progress($org)) {
                return [
                    'status' => 'error',
                    'message' => 'Admin fetch already in progress; try again shortly',
                    'org' => $org,
                    'page' => $page,
                    'pages' => null,
                    'device_count' => 0,
                    'total' => null,
                    'done' => false,
                    'retryable' => false,
                    'already_in_progress' => true,
                ];
            }
            // Close out any abandoned in-progress timer, then start fresh.
            $this->mosyle_record_fetch_duration($org);
            $this->mosyle_clear_paged_fetch($org);
            $this->mosyle_set_fetch_lock($org);
            $this->mosyle_set_fetch_activity($org, 'Signing in');
            $login = $this->mosyle_login_org($org);
            if (empty($login['ok'])) {
                $msg = $login['message'] ?? 'Login failed';
                $this->mosyle_fail_admin_fetch($org, $msg);
                return [
                    'status' => 'error',
                    'message' => $msg,
                    'org' => $org,
                    'page' => $page,
                    'pages' => null,
                    'device_count' => 0,
                    'total' => null,
                    'done' => true,
                ];
            }
            $this->mosyle_store_fetch_bearer($org, $login['bearer']);
            $this->mosyle_mark_fetch_started($org);
            $token = $login['token'];
            $bearer = $login['bearer'];
            $this->mosyle_set_fetch_activity($org, 'Listing devices');
        } else {
            $work_row = $this->mosyle_cache_latest($org . '_fetch_work', ['value']);
            $work = $work_row ? $this->mosyle_json_decode($work_row->value) : null;
            $meta_ok = is_array($work) && array_key_exists('last_page', $work);
            if (!$meta_ok) {
                // Last device page already saved (work cleared, lock/groups still running).
                if ($this->mosyle_org_fetch_in_progress($org)
                    && $this->mosyle_client_data_saved_this_fetch($org)) {
                    $this->mosyle_set_fetch_lock($org);
                    $this->mosyle_set_fetch_activity($org, 'Listing groups');
                    return [
                        'status' => 'success',
                        'message' => "Mosyle device cache updated for $org",
                        'org' => $org,
                        'page' => $page,
                        'pages' => $page,
                        'device_count' => 0,
                        'total' => null,
                        'done' => true,
                        'next_phase' => 'groups',
                    ];
                }
                $msg = $work_row
                    ? 'Device fetch work is unreadable; last update was not saved'
                    : 'Fetch session expired';
                $this->mosyle_fail_admin_fetch($org, $msg);
                return [
                    'status' => 'error',
                    'message' => $msg,
                    'org' => $org,
                    'page' => $page,
                    'pages' => null,
                    'device_count' => 0,
                    'total' => null,
                    'done' => true,
                ];
            }
            $total_rows = isset($work['total_rows']) ? $work['total_rows'] : null;
            $effective_page_size = !empty($work['page_size']) ? (int) $work['page_size'] : $page_size;
            $last_page = (int) $work['last_page'];
            $device_count = (int) ($work['device_count'] ?? 0);
            if ($last_page >= $page) {
                // This page was already stored; do not fetch/append again.
                $this->mosyle_set_fetch_lock($org);
                return [
                    'status' => 'success',
                    'message' => 'Page fetched',
                    'org' => $org,
                    'page' => $page,
                    'pages' => $this->mosyle_device_pages($total_rows, $effective_page_size),
                    'device_count' => $device_count,
                    'total' => $total_rows,
                    'done' => false,
                    'next_phase' => null,
                ];
            }
            $bearer = $this->mosyle_get_fetch_bearer($org);
            if (!$bearer) {
                $login = $this->mosyle_login_org($org);
                if (empty($login['ok'])) {
                    $msg = $login['message'] ?? 'Login failed';
                    $this->mosyle_fail_admin_fetch($org, $msg);
                    return [
                        'status' => 'error',
                        'message' => $msg,
                        'org' => $org,
                        'page' => $page,
                        'pages' => null,
                        'device_count' => $device_count,
                        'total' => $total_rows,
                        'done' => true,
                    ];
                }
                $this->mosyle_store_fetch_bearer($org, $login['bearer']);
                $token = $login['token'];
                $bearer = $login['bearer'];
            }
            $this->mosyle_set_fetch_activity($org, 'Listing devices');
        }

        $listed = $this->mosyle_list_mac_page($token, $bearer, $page, $page_size);
        if (empty($listed['ok'])) {
            if (!empty($listed['auth_expired'])) {
                $this->mosyle_clear_fetch_bearer($org);
                $login = $this->mosyle_login_org($org);
                if (!empty($login['ok'])) {
                    $this->mosyle_store_fetch_bearer($org, $login['bearer']);
                    $token = $login['token'];
                    $bearer = $login['bearer'];
                    $listed = $this->mosyle_list_mac_page($token, $bearer, $page, $page_size);
                }
            }
        }
        if (empty($listed['ok'])) {
            if (!empty($listed['rate_limited'])) {
                error_log("Mosyle API rate limit hit for org: $org - extending cache timeout to 1 hour");
                $this->mosyle_mark_rate_limited($org);
                $this->mosyle_set_fetch_activity($org, 'Rate limited');
                return [
                    'status' => 'error',
                    'message' => $listed['message'] ?? 'Mosyle API rate limit reached',
                    'org' => $org,
                    'page' => $page,
                    'pages' => null,
                    'device_count' => $device_count,
                    'total' => $total_rows,
                    'done' => false,
                    'retryable' => true,
                    'rate_limited' => true,
                ];
            }
            if (!empty($listed['auth_expired'])) {
                $this->mosyle_clear_fetch_bearer($org);
            }
            $msg = $listed['message'] ?? 'Mosyle API error';
            $this->mosyle_fail_admin_fetch($org, $msg);
            return [
                'status' => 'error',
                'message' => $msg,
                'org' => $org,
                'page' => $page,
                'pages' => null,
                'device_count' => $device_count,
                'total' => $total_rows,
                'done' => true,
            ];
        }

        $page_devices = is_array($listed['devices']) ? $listed['devices'] : [];
        if (!empty($listed['rows'])) {
            $total_rows = (int) $listed['rows'];
        }
        if (!empty($listed['page_size'])) {
            $effective_page_size = (int) $listed['page_size'];
        }

        $got = count($page_devices);
        $device_count += $got;
        $done = ($got === 0)
            || ($total_rows !== null && $device_count >= (int) $total_rows)
            || ($got < $effective_page_size);

        $pages = $this->mosyle_device_pages($total_rows, $effective_page_size);

        if (!$this->mosyle_persist_fetch_page_devices($org, $page, $page_devices)
            || !$this->mosyle_persist_fetch_meta($org, $total_rows, $effective_page_size, $page, $device_count)) {
            $msg = "Failed to store device page $page for $org";
            $this->mosyle_fail_admin_fetch($org, $msg);
            return [
                'status' => 'error',
                'message' => $msg,
                'org' => $org,
                'page' => $page,
                'pages' => $pages,
                'device_count' => $device_count,
                'total' => $total_rows,
                'done' => true,
            ];
        }

        if ($done) {
            $this->mosyle_set_fetch_activity($org, 'Saving devices');
            $all_devices = $this->mosyle_collect_fetch_pages($org, $page);
            if ($all_devices === null) {
                $msg = 'Device fetch work is unreadable; last update was not saved';
                $this->mosyle_fail_admin_fetch($org, $msg);
                return [
                    'status' => 'error',
                    'message' => $msg,
                    'org' => $org,
                    'page' => $page,
                    'pages' => $pages,
                    'device_count' => $device_count,
                    'total' => $total_rows,
                    'done' => true,
                ];
            }
            if (!$this->mosyle_save_client_data($org, $all_devices, false, false)) {
                $msg = "Failed to save Mosyle device cache for $org";
                $this->mosyle_fail_admin_fetch($org, $msg);
                return [
                    'status' => 'error',
                    'message' => $msg,
                    'org' => $org,
                    'page' => $page,
                    'pages' => $pages,
                    'device_count' => count($all_devices),
                    'total' => $total_rows,
                    'done' => true,
                ];
            }
            $this->mosyle_mark_devices_saved($org);
            // Keep bearer for groups phase; only drop device page work.
            $this->mosyle_clear_device_fetch_work($org);
            $this->mosyle_set_fetch_activity($org, 'Listing groups');
        }

        return [
            'status' => 'success',
            'message' => $done ? "Mosyle device cache updated for $org" : 'Page fetched',
            'org' => $org,
            'page' => $page,
            'pages' => $pages,
            'device_count' => $device_count,
            'total' => $total_rows,
            'done' => $done,
            'next_phase' => $done ? 'groups' : null,
        ];
    }

    /**
     * Enabled Mosyle org names from MOSYLE_ENABLED_ORGS (trimmed, non-empty).
     *
     * @return string[]
     */
    private function mosyle_enabled_orgs()
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) getenv('MOSYLE_ENABLED_ORGS')))));
    }

    /**
     * Business unit name for a serial, or null if unmapped / not in a BU.
     *
     * @param string $serial
     * @return string|null
     */
    private function lookup_bu_name_for_serial($serial)
    {
        $machine = new Mosyle_model();
        $sql = "SELECT bu2.value
                FROM reportdata rd
                JOIN machine_group mg ON rd.machine_group = mg.groupid
                JOIN business_unit bu ON bu.value = mg.groupid
                JOIN business_unit bu2 ON bu.unitid = bu2.unitid
                WHERE rd.serial_number = ? AND mg.property='name' AND bu.property = 'machine_group' AND bu2.property = 'name'";

        $result = $machine->query($sql, [$serial]);
        if (!$result || !isset($result[0]->value) || !$result[0]->value) {
            return null;
        }

        return (string) $result[0]->value;
    }

    /**
     * Resolve which Mosyle org cache/credentials to use for a serial.
     *
     * Priority (does not override valid multi-org BU mappings):
     * 1. Business unit name, when it exactly matches an entry in MOSYLE_ENABLED_ORGS
     * 2. Sole enabled org, only when exactly one org is configured (fallback when
     *    there is no BU, or the BU name is not a Mosyle-enabled org name)
     * 3. Otherwise null — multi-org setups still require a matching BU name
     *
     * @param string $serial
     * @return string|null
     */
    public function resolve_org_for_serial($serial = '')
    {
        // Model/controller in-process only — not a browser HTTP action.
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? [];
        $caller_class = $caller['class'] ?? '';
        if ($caller_class !== 'Mosyle_model' && $caller_class !== 'Mosyle_controller') {
            jsonView(['status' => 'error', 'message' => 'Not available'], 404);
            return null;
        }

        $serial = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $serial);
        if ($serial === '') {
            return null;
        }

        $enabled = $this->mosyle_enabled_orgs();
        if ($enabled === []) {
            return null;
        }

        $bu_name = $this->lookup_bu_name_for_serial($serial);
        if ($bu_name !== null && in_array($bu_name, $enabled, true)) {
            return $bu_name;
        }

        if (count($enabled) === 1) {
            return $enabled[0];
        }

        return null;
    }

    private function fetch_live_device_data($org, $serial)
    {
        $login = $this->mosyle_login_org($org);
        if (empty($login['ok'])) {
            return ['status' => 'error', 'message' => $login['message'] ?? 'Mosyle login failed'];
        }

        $payload = json_encode([
            "operation" => "list",
            "options" => [
                "os" => "mac",
                "serial_numbers" => [$serial],
                "specific_columns" => $this->mosyle_specific_columns()
            ]
        ]);
        $headers = [
            'Content-Type: application/json',
            "accessToken: " . $login['token'],
            'Authorization: Bearer ' . $login['bearer']
        ];
        list($result, $httpCode, $errno, $error) = $this->mosyle_curl_post(
            'https://businessapi.mosyle.com/v1/devices',
            $headers,
            $payload
        );
        if ($result === false) {
            return [
                'status' => 'error',
                'message' => 'Mosyle API request failed: ' . ($error ?: 'curl error ' . $errno),
            ];
        }

        if ($httpCode === 429) {
            // One serial only. Do not set the org rate-limit flag; that pauses the fleet refresh.
            return ['status' => 'error', 'message' => 'Mosyle API rate limit reached'];
        }

        if ($httpCode !== 200) {
            return ['status' => 'error', 'message' => "Mosyle API HTTP $httpCode"];
        }

        $decoded = json_decode($result, true);
        if (!is_array($decoded) || ($decoded['status'] ?? 'Error') !== 'OK') {
            $status = is_array($decoded) ? ($decoded['status'] ?? 'Error') : 'Error';
            return ['status' => 'error', 'message' => "Mosyle API returned status: $status"];
        }

        $responseStatus = $decoded['response'][0]['status'] ?? '';
        if ($responseStatus === 'DEVICES_NOTFOUND') {
            return ['status' => 'success', 'message' => 'Device not found in Mosyle', 'devices' => []];
        }

        $devices = $decoded['response'][0]['devices'] ?? [];

        return [
            'status' => 'success',
            'message' => 'Live device data fetched',
            'devices' => $devices,
        ];
    }

    private function merge_live_device_into_cache($org, $serial, $liveDevices)
    {
        if (!is_array($liveDevices)) {
            return false;
        }
        // A full fetch owns the cache blob. Skip rather than overwrite its groups.
        if ($this->mosyle_org_fetch_in_progress($org)) {
            return false;
        }
        $lock = $this->mosyle_cache_latest($org . '_refresh_lock', ['timestamp']);
        if ($lock && (time() - (int) $lock->timestamp) < 900) {
            return false;
        }

        $cacheProperty = $org . '_client_data';
        $cacheRow = $this->mosyle_cache_latest($cacheProperty);
        if (!$cacheRow || !is_string($cacheRow->value)) {
            return false;
        }

        $payload = $this->mosyle_json_decode($cacheRow->value);
        if (!is_array($payload) || ($payload['status'] ?? '') !== 'OK') {
            return false;
        }

        if (!isset($payload['response'][0]['devices']) || !is_array($payload['response'][0]['devices'])) {
            return false;
        }

        $serial_n = $this->mosyle_normalize_serial($serial);

        // Remove stale copy of this serial from org cache; keep device_groups for live merge.
        $filtered = [];
        $previous_groups = null;
        foreach ($payload['response'][0]['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            if ($this->mosyle_normalize_serial($device['serial_number'] ?? '') === $serial_n) {
                if (array_key_exists('device_groups', $device)) {
                    $previous_groups = $device['device_groups'];
                }
                continue;
            }
            $filtered[] = $device;
        }

        // Merge fresh live data for this serial when present; preserve groups from last org Fetch.
        foreach ($liveDevices as $device) {
            if (!is_array($device)) {
                continue;
            }
            if ($this->mosyle_normalize_serial($device['serial_number'] ?? '') === $serial_n) {
                $device = $this->mosyle_slim_cached_device($device);
                if ($previous_groups !== null) {
                    $device['device_groups'] = $previous_groups;
                }
                $filtered[] = $device;
                break;
            }
        }

        $payload['response'][0]['devices'] = $filtered;

        $json = $this->mosyle_json_encode($payload);
        if ($json === false) {
            return false;
        }
        if (strlen($json) > $this->mosyle_cache_value_max_bytes()) {
            error_log('Mosyle live merge for ' . $org . ' exceeds the cache column');
            return false;
        }
        $ts = $cacheRow->timestamp ? (int) $cacheRow->timestamp : time();
        return $this->mosyle_cache_store($cacheProperty, $json, $ts);
    }
	
    /**
     * Get mosyle information for serial_number
     *
     * @param string $serial serial number
     **/
    public function get_data($serial_number = '')
    {
        if (!authorized_for_serial($serial_number)) {
            jsonView(['error' => 'Unauthorized access to device data'], 403);
            return;
        }
        
        $model = new Mosyle_model($serial_number);
        $rs = $model->rs;
        $rs['device_groups'] = $this->mosyle_filter_displayed_groups($rs['device_groups'] ?? null);
        // Bypass codes unlock a Mac. Only admins and managers may read them.
        $role = $_SESSION['role'] ?? '';
        if ($role !== 'admin' && $role !== 'manager') {
            unset($rs['activation_bypass']);
        }
        jsonView($rs);
    }

    /**
     * JS snippet: window.mosyleExcludeGroups from mosyle_exclude_groups.yml
     **/
    public function exclude_groups_js()
    {
        if (!$this->authorized()) {
            die('Authenticate first.');
        }
        header('Content-Type: application/javascript; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        $json = json_encode(
            $this->mosyle_exclude_group_patterns(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($json === false) {
            $json = '[]';
        }
        echo 'window.mosyleExcludeGroups = ' . $json . ";\n";
    }

    public function get_list($column = '')
    {
        // Check if user has access to Mosyle data
        if (!isset($_SESSION['machine_groups']) || empty($_SESSION['machine_groups'])) {
            jsonView(['error' => 'Unauthorized access to Mosyle data'], 403);
            return;
        }
        
        // Sanitize input
        $column = preg_replace("/[^A-Za-z0-9_\-]+/", '', $column);
        
        // Category columns used by widgets. get_list returns every distinct value,
        // so secrets and free-text fields (bypass codes, links, users) stay off this list.
        $allowed_columns = [
            'in_mosyle',
            'IsActivationLockManageable',
        ];
        
        if (!in_array($column, $allowed_columns)) {
            jsonView(['error' => "Column '$column' not allowed"]);
            return;
        }
    
        $model = new Mosyle_model;
    
        // Use parameterized query construction - safe since column is whitelisted
        // Add business unit/group filtering using get_machine_group_filter()
        if ($column === 'in_mosyle') {
            // Special handling for in_mosyle to properly count devices not in Mosyle
            $query = "
                SELECT 
                    CASE 
                        WHEN `mosyle`.`in_mosyle` = 1 THEN '1'
                        ELSE '0'
                    END AS label, 
                    COUNT(*) AS count 
                FROM 
                    `reportdata`
                LEFT JOIN 
                    `mosyle` ON reportdata.serial_number = mosyle.serial_number 
                " . get_machine_group_filter('WHERE', 'reportdata') . "
                GROUP BY 
                    label
                ORDER BY 
                    count DESC
            ";
        } else if ($column === 'IsActivationLockManageable') {
            // Special handling for IsActivationLockManageable to properly count all devices
            $query = "
                SELECT 
                    CASE 
                        WHEN `mosyle`.`IsActivationLockManageable` = 1 THEN '1'
                        ELSE '0'
                    END AS label, 
                    COUNT(*) AS count 
                FROM 
                    `reportdata`
                LEFT JOIN 
                    `mosyle` ON reportdata.serial_number = mosyle.serial_number 
                " . get_machine_group_filter('WHERE', 'reportdata') . "
                GROUP BY 
                    label
                ORDER BY 
                    count DESC
            ";
        } else {
            // For other columns, use the original logic
            $query = "
                SELECT 
                    COALESCE(`mosyle`.`$column`, 'NULL') AS label, 
                    COUNT(*) AS count 
                FROM 
                    `mosyle`
                JOIN 
                    `reportdata` ON mosyle.serial_number = reportdata.serial_number 
                " . get_machine_group_filter('WHERE', 'reportdata') . "
                GROUP BY 
                    label
                ORDER BY 
                    count DESC
            ";
        }
    
        $results = $model->query($query);
        jsonView($results);
    }

    public function admin()
    {
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            jsonError('You need to be admin', 403);
        }

        $obj = new View();
        $obj->view('mosyle_admin', [], $this->module_path.'/views/');
    }

    /**
     * Active (non-archived) MunkiReport clients for a Mosyle org.
     * Multi-org: clients in the business unit named like $org (same as Process Devices).
     * Single-org: all active clients (BU matching is optional).
     *
     * @param string $org
     * @return int
     */
    private function mosyle_active_client_count_for_org($org)
    {
        $org = preg_replace('/[^A-Za-z0-9_\-]+/', '', (string) $org);
        if ($org === '') {
            return 0;
        }

        $enabled = $this->mosyle_enabled_orgs();
        if (count($enabled) === 1) {
            return (int) Reportdata_model::where('archive_status', 0)->count();
        }

        $machine = new Mosyle_model();
        $sql = "SELECT COUNT(DISTINCT rd.serial_number) AS cnt
                FROM business_unit bu
                JOIN business_unit bu2 ON bu2.unitid = bu.unitid
                JOIN machine_group mg ON mg.groupid = bu2.value
                JOIN reportdata rd ON rd.machine_group = mg.groupid
                WHERE bu.property = 'name'
                  AND bu.value = ?
                  AND bu2.property = 'machine_group'
                  AND mg.property = 'name'
                  AND rd.archive_status = '0'";
        $rows = $machine->query($sql, [$org]);
        if (!$rows || !isset($rows[0]->cnt)) {
            return 0;
        }

        return (int) $rows[0]->cnt;
    }

    /**
     * Latest mosyle cache rows for many properties in one query (highest id wins).
     *
     * @param array $properties
     * @param array $columns
     * @return array<string,object>
     */
    private function mosyle_cache_latest_many(array $properties, array $columns = ['id', 'property', 'value', 'timestamp'])
    {
        $properties = array_values(array_unique(array_filter(array_map('strval', $properties))));
        if ($properties === []) {
            return [];
        }
        if (!in_array('property', $columns, true)) {
            $columns[] = 'property';
        }
        $rows = munkireport\models\Cache::where('module', 'mosyle')
            ->whereIn('property', $properties)
            ->orderBy('id', 'desc')
            ->get($columns);
        $out = [];
        foreach ($rows as $row) {
            $prop = (string) $row->property;
            if (!isset($out[$prop])) {
                $out[$prop] = $row;
            }
        }
        return $out;
    }

    public function get_admin_data()
    {
        // Check if user has admin access
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            jsonView(['error' => 'Admin access required'], 403);
            return;
        }
        
        $mosyle_enabled_orgs = getenv('MOSYLE_ENABLED_ORGS');
        $mosyle_enabled_orgs_array = array_values(array_filter(array_map('trim', explode(",", (string) $mosyle_enabled_orgs))));
        // Admin table: A–Z by org name (env order is not meaningful for the UI)
        usort($mosyle_enabled_orgs_array, 'strcasecmp');
        $orgs = [];
        if(!$mosyle_enabled_orgs_array){
            $html = "<p>No organisations are enabled for Mosyle integration. Please check the documentation and amend your .env file accordingly.</p>";
        }
        else {
            $html = '<table class="table table-striped table-condensed" id="mosyle_admin_status"><tbody><tr>'
                . '<th><label class="mosyle-org-select-label"><input type="checkbox" id="mosyle-org-select-all" checked> Mosyle-enabled Org</label></th>'
                . '<th class="text-right">Report Clients</th><th class="text-right">MDM Clients</th><th class="text-right">Groups</th>'
                . '<th>Devices updated</th><th>Groups updated</th><th>Fetch Duration</th><th>Last Update Status</th></tr>';
            // Small metadata only — never hydrate _fetch_work / _groups_work MEDIUMTEXT here.
            $preload_props = [];
            $lock_props = [];
            foreach ($mosyle_enabled_orgs_array as $org) {
                foreach ([
                    '_fetch_completed',
                    '_fetch_duration',
                    '_fetch_started',
                    '_fetch_activity',
                    '_fetch_result',
                    '_inventory',
                    '_devices_fetched',
                    '_groups_fetched',
                ] as $suffix) {
                    $preload_props[] = $org . $suffix;
                }
                foreach (['_fetch_lock', '_fetch_work', '_groups_work'] as $suffix) {
                    $lock_props[] = $org . $suffix;
                }
            }
            $cache_by_prop = $this->mosyle_cache_latest_many($preload_props);
            $lock_by_prop = $this->mosyle_cache_latest_many(
                $lock_props,
                ['id', 'property', 'timestamp']
            );
            foreach($mosyle_enabled_orgs_array as $org){
                $orgs[] = $org;
                $meta = $this->mosyle_client_data_meta($org);
                $completed_row = $cache_by_prop[$org . '_fetch_completed'] ?? null;
                $duration_row = $cache_by_prop[$org . '_fetch_duration'] ?? null;
                $started_row = $cache_by_prop[$org . '_fetch_started'] ?? null;
                $activity_row = $cache_by_prop[$org . '_fetch_activity'] ?? null;
                $result_row = $cache_by_prop[$org . '_fetch_result'] ?? null;
                $duration_raw = $duration_row ? $duration_row->value : null;
                $started_raw = $started_row ? $started_row->value : null;
                $activity_raw = $activity_row ? trim((string) $activity_row->value) : '';
                $fetch_result = $result_row ? trim((string) $result_row->value) : '';
                $prefix = $meta ? (string) ($meta->value_prefix ?? '') : '';
                // Admin Fetch completion stamp (for status / failure comparison only).
                $admin_completed = null;
                if ($completed_row && $completed_row->value !== null && $completed_row->value !== '') {
                    $admin_completed = (int) $completed_row->value;
                } elseif ($completed_row && $completed_row->timestamp) {
                    $admin_completed = (int) $completed_row->timestamp;
                }
                $devices_ts = null;
                $devices_row = $cache_by_prop[$org . '_devices_fetched'] ?? null;
                if ($devices_row && $devices_row->value !== null && $devices_row->value !== '') {
                    $devices_ts = (int) $devices_row->value;
                } elseif ($devices_row && $devices_row->timestamp) {
                    $devices_ts = (int) $devices_row->timestamp;
                } elseif ($meta && !empty($meta->timestamp)) {
                    $devices_ts = (int) $meta->timestamp;
                }
                $groups_ts = null;
                $groups_row = $cache_by_prop[$org . '_groups_fetched'] ?? null;
                if ($groups_row && $groups_row->value !== null && $groups_row->value !== '') {
                    $groups_ts = (int) $groups_row->value;
                } elseif ($groups_row && $groups_row->timestamp) {
                    $groups_ts = (int) $groups_row->timestamp;
                }
                $has_creds = getenv(strtoupper($org) . '_API')
                    && getenv(strtoupper($org) . '_EMAIL')
                    && getenv(strtoupper($org) . '_PASS');
                // Gate on lock/work TTL — a crashed tab must not spin forever on _fetch_started alone.
                $max_age = 7200;
                $now = time();
                $fetch_in_progress = false;
                $lock_ts = null;
                foreach (['_fetch_lock', '_fetch_work', '_groups_work'] as $suffix) {
                    $lock_row = $lock_by_prop[$org . $suffix] ?? null;
                    if ($lock_row && ($now - (int) $lock_row->timestamp) < $max_age) {
                        $fetch_in_progress = true;
                        $ts = (int) $lock_row->timestamp;
                        if ($lock_ts === null || $ts < $lock_ts) {
                            $lock_ts = $ts;
                        }
                    }
                }
                if (!$fetch_in_progress && $started_raw !== null && $started_raw !== '') {
                    munkireport\models\Cache::where('module', 'mosyle')
                        ->where('property', $org . '_fetch_started')
                        ->delete();
                    $this->mosyle_clear_fetch_activity($org);
                    $started_raw = null;
                    $activity_raw = '';
                }
                if ($fetch_in_progress) {
                    $status = 'In progress';
                } elseif (!$meta) {
                    $status = $has_creds ? 'No cache yet' : 'Error - check settings in .env';
                } elseif ($fetch_result !== ''
                    && $fetch_result !== 'OK'
                    && (!$admin_completed || (int) $result_row->timestamp >= (int) $admin_completed)) {
                    // Last Admin Fetch failed after the cached payload; do not show OK from stale cache.
                    $status = $fetch_result;
                } elseif (preg_match('/"status"\s*:\s*"OK"/', $prefix)) {
                    $status = 'OK';
                } else {
                    $status = 'Invalid cache payload';
                }
                if ($status === 'In progress') {
                    $alertHTML = "<i class='text-info fa fa-spinner fa-spin' aria-hidden='true'></i>&nbsp;&nbsp;";
                } elseif ($status !== 'OK') {
                    $alertHTML = "<i class='text-warning fa fa-warning'></i>&nbsp;&nbsp;";
                } else {
                    $alertHTML = "<i class='text-success fa fa-check-circle'></i>&nbsp;&nbsp;";
                }
                $devices_updated_html = $devices_ts
                    ? '<td class="mosyle-reltime" data-ts="' . (int) $devices_ts . '">'
                        . htmlspecialchars(date('Y-m-d H:i:s', $devices_ts), ENT_QUOTES, 'UTF-8')
                        . '</td>'
                    : '<td>Never</td>';
                $groups_updated_html = $groups_ts
                    ? '<td class="mosyle-reltime" data-ts="' . (int) $groups_ts . '">'
                        . htmlspecialchars(date('Y-m-d H:i:s', $groups_ts), ENT_QUOTES, 'UTF-8')
                        . '</td>'
                    : '<td>Never</td>';
                $org_attr = htmlspecialchars($org, ENT_QUOTES, 'UTF-8');
                $clients_label = (string) $this->mosyle_active_client_count_for_org($org);
                $inv_row = $cache_by_prop[$org . '_inventory'] ?? null;
                $inv = $inv_row ? $this->mosyle_json_decode($inv_row->value) : null;
                $devices_label = (is_array($inv) && isset($inv['devices'])) ? (string) (int) $inv['devices'] : '—';
                $groups_label = (is_array($inv) && isset($inv['groups'])) ? (string) (int) $inv['groups'] : '—';
                // While groups are listing/fetching, show pending instead of a stale dash.
                if ($fetch_in_progress
                    && $groups_label === '—'
                    && $activity_raw !== ''
                    && stripos($activity_raw, 'group') !== false) {
                    $groups_label = '…';
                }
                $started_attr = ' class="mosyle-duration-cell" data-mosyle-org="' . $org_attr . '"';
                if ($fetch_in_progress) {
                    $started_ts = (int) $started_raw;
                    if ($started_ts <= 0) {
                        $started_ts = ($lock_ts && $lock_ts > 0) ? $lock_ts : $now;
                    }
                    $duration_label = $this->mosyle_format_duration(time() - $started_ts);
                    $started_attr .= ' data-mosyle-started="' . $started_ts . '"';
                    $duration_html = '<div class="progress mosyle-org-progress">'
                        . '<div class="progress-bar progress-bar-success progress-bar-striped active mosyle-org-progress-bar" role="progressbar" aria-valuenow="5" aria-valuemin="0" aria-valuemax="100" style="width:5%;"></div>'
                        . '<span class="mosyle-org-progress-label">'
                        . htmlspecialchars($duration_label, ENT_QUOTES, 'UTF-8');
                    if ($activity_raw !== '') {
                        $duration_html .= ' · ' . htmlspecialchars($activity_raw, ENT_QUOTES, 'UTF-8');
                    }
                    $duration_html .= '</span></div>';
                } elseif ($duration_raw !== null && $duration_raw !== '') {
                    $duration_html = htmlspecialchars($this->mosyle_format_duration((int) $duration_raw), ENT_QUOTES, 'UTF-8');
                } else {
                    $duration_html = '—';
                }
                $html .= '<tr data-mosyle-org-row="' . $org_attr . '"><td>'
                    . '<label class="mosyle-org-select-label">'
                    . '<input type="checkbox" class="mosyle-org-select" value="' . $org_attr . '" checked> '
                    . $org_attr
                    . '</label>'
                    . '</td><td class="text-right">' . htmlspecialchars($clients_label, ENT_QUOTES, 'UTF-8')
                    . '</td><td class="text-right">' . htmlspecialchars($devices_label, ENT_QUOTES, 'UTF-8')
                    . '</td><td class="text-right">' . htmlspecialchars($groups_label, ENT_QUOTES, 'UTF-8')
                    . '</td>' . $devices_updated_html
                    . $groups_updated_html
                    . '<td' . $started_attr . '>' . $duration_html
                    . '</td><td>' . $alertHTML . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
        }
        $out = array('html' => $html, 'orgs' => $orgs);
        jsonView($out);
    }

    /**
     * Admin paged Mosyle cache fetch: one device page per request.
     *
     * @param string $org
     * @param int|string $page
     * @return void
     */
    public function update_mosyle_cache_page($org = '', $page = 1)
    {
        if (!$this->mosyle_require_post()) {
            return;
        }
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            jsonView(['status' => 'error', 'message' => 'Admin access required', 'done' => true], 403);
            return;
        }

        $org = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $org);
        if ($org === '') {
            jsonView(['status' => 'error', 'message' => 'Invalid organization', 'done' => true]);
            return;
        }

        $this->mosyle_release_session_lock();
        jsonView($this->update_mosyle_cache_paged($org, max(1, (int) $page)));
    }

    /**
     * Admin: paged Business device-group reverse index after device fetch.
     *
     * index 0 lists groups; index >= 1 processes get_info batches.
     *
     * @param string $org
     * @param int|string $index
     * @return void
     */
    public function update_mosyle_groups_page($org = '', $index = 0)
    {
        if (!$this->mosyle_require_post()) {
            return;
        }
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            jsonView(['status' => 'error', 'message' => 'Admin access required', 'done' => true], 403);
            return;
        }

        $org = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $org);
        if ($org === '') {
            jsonView(['status' => 'error', 'message' => 'Invalid organization', 'done' => true]);
            return;
        }

        $this->mosyle_release_session_lock();
        jsonView($this->update_mosyle_groups_paged($org, max(0, (int) $index)));
    }

    /**
     * Admin: drop in-progress fetch lock/work for one org after the UI gives up.
     *
     * @param string $org
     * @return void
     */
    public function abort_mosyle_fetch($org = '')
    {
        if (!$this->mosyle_require_post()) {
            return;
        }
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            jsonView(['status' => 'error', 'message' => 'Admin access required'], 403);
            return;
        }

        $org = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $org);
        if ($org === '') {
            jsonView(['status' => 'error', 'message' => 'Invalid organization']);
            return;
        }

        $this->mosyle_finish_admin_fetch($org);
        jsonView(['status' => 'success', 'message' => 'Fetch state cleared', 'org' => $org]);
    }

    /**
     * Reverse-index Business Mac device groups into the org device cache.
     *
     * @param string $org
     * @param int $index
     * @return array
     */
    private function update_mosyle_groups_paged($org, $index)
    {
        set_time_limit(180);
        $batch_size = 5;

        $enabled = array_values(array_filter(array_map('trim', explode(",", (string) getenv('MOSYLE_ENABLED_ORGS')))));
        if (!in_array($org, $enabled, true)) {
            return [
                'status' => 'error',
                'message' => 'Unknown organization',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => 0,
                'group_total' => 0,
                'next_index' => 0,
                'done' => true,
            ];
        }

        $token = getenv(strtoupper($org) . "_API");
        $bearer = $this->mosyle_get_fetch_bearer($org);
        if (!$bearer) {
            $login = $this->mosyle_login_org($org);
            if (empty($login['ok'])) {
                $this->mosyle_fail_admin_fetch($org, $login['message'] ?? 'Login failed');
                return [
                    'status' => 'error',
                    'message' => $login['message'] ?? 'Login failed',
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => 0,
                    'group_total' => 0,
                    'next_index' => 0,
                    'done' => true,
                ];
            }
            $this->mosyle_store_fetch_bearer($org, $login['bearer']);
            $token = $login['token'];
            $bearer = $login['bearer'];
        }

        if ($index <= 0) {
            $this->mosyle_set_fetch_activity($org, 'Listing groups');
            $existing_row = $this->mosyle_cache_latest($org . '_groups_work', ['value']);
            $existing = $existing_row ? $this->mosyle_json_decode($existing_row->value) : null;
            if (is_array($existing) && !empty($existing['groups']) && is_array($existing['groups'])) {
                return [
                    'status' => 'success',
                    'message' => 'Device groups listed',
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => 0,
                    'group_total' => count($existing['groups']),
                    'next_index' => 1,
                    'batch_size' => $batch_size,
                    'done' => false,
                ];
            }

            $listed = $this->mosyle_list_all_business_mac_groups($token, $bearer, 0);
            if (empty($listed['ok']) && !empty($listed['auth_expired'] ?? false)) {
                $this->mosyle_clear_fetch_bearer($org);
                $login = $this->mosyle_login_org($org);
                if (!empty($login['ok'])) {
                    $this->mosyle_store_fetch_bearer($org, $login['bearer']);
                    $token = $login['token'];
                    $bearer = $login['bearer'];
                    $listed = $this->mosyle_list_all_business_mac_groups($token, $bearer, 0);
                }
            }
            if (empty($listed['ok'])) {
                if (!empty($listed['rate_limited'])) {
                    $this->mosyle_mark_rate_limited($org);
                    // Keep device cache + allow retry of groups list without wiping membership.
                    $this->mosyle_set_fetch_activity($org, 'Rate limited');
                    return [
                        'status' => 'error',
                        'message' => $listed['message'] ?? 'Mosyle API rate limit reached',
                        'org' => $org,
                        'phase' => 'groups',
                        'group_index' => 0,
                        'group_total' => 0,
                        'next_index' => 0,
                        'done' => false,
                        'retryable' => true,
                        'rate_limited' => true,
                    ];
                }
                if (!empty($listed['auth_expired'])) {
                    $this->mosyle_clear_fetch_bearer($org);
                }
                $this->mosyle_fail_admin_fetch($org, $listed['message'] ?? 'Failed to list device groups');
                return [
                    'status' => 'error',
                    'message' => $listed['message'] ?? 'Failed to list device groups',
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => 0,
                    'group_total' => 0,
                    'next_index' => 0,
                    'done' => true,
                ];
            }

            $groups = $listed['groups'];
            if (count($groups) === 0) {
                // Do not finalize with [] — that would wipe existing membership on a
                // transient empty list. Leave prior device_groups untouched.
                $this->mosyle_store_inventory_counts($org, null, 0);
                $this->mosyle_succeed_admin_fetch($org);
                return [
                    'status' => 'success',
                    'message' => "No device groups returned by Mosyle API for $org (os=mac, Business filter); left existing membership unchanged",
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => 0,
                    'group_total' => 0,
                    'next_index' => 0,
                    'done' => true,
                ];
            }

            if (!$this->mosyle_persist_groups_work($org, $groups, 0)) {
                $this->mosyle_fail_admin_fetch($org, 'Failed to save groups work to cache');
                return [
                    'status' => 'error',
                    'message' => 'Failed to save groups work to cache',
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => 0,
                    'group_total' => count($groups),
                    'next_index' => 0,
                    'done' => true,
                ];
            }

            return [
                'status' => 'success',
                'message' => 'Device groups listed',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => 0,
                'group_total' => count($groups),
                'next_index' => 1,
                'batch_size' => $batch_size,
                'done' => false,
            ];
        }

        $work_row = $this->mosyle_cache_latest($org . '_groups_work', ['value']);
        $work = $work_row ? $this->mosyle_json_decode($work_row->value) : null;
        if (!is_array($work) || !isset($work['groups']) || !is_array($work['groups'])) {
            // Last groups batch already finalized and cleared. Timed-out retry is a no-op.
            if (!$this->mosyle_org_fetch_in_progress($org)) {
                return [
                    'status' => 'success',
                    'message' => "Mosyle groups updated for $org",
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => 0,
                    'group_total' => 0,
                    'next_index' => $index,
                    'done' => true,
                ];
            }
            $this->mosyle_fail_admin_fetch($org, 'Groups fetch session expired');
            return [
                'status' => 'error',
                'message' => 'Groups fetch session expired',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => 0,
                'group_total' => 0,
                'next_index' => 0,
                'done' => true,
            ];
        }

        $groups = $work['groups'];
        $already = (int) ($work['processed'] ?? 0);

        $batch_start = ($index - 1) * $batch_size;
        // Out-of-order / skipped index must not jump processed past unfetched groups.
        if ($batch_start > $already) {
            $needed = (int) floor($already / $batch_size) + 1;
            return [
                'status' => 'success',
                'message' => 'Resuming from saved group progress',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $already,
                'group_total' => count($groups),
                'next_index' => max(1, $needed),
                'done' => false,
            ];
        }
        // Resume mid-batch after a partial failure without re-fetching completed groups.
        $batch_end = $batch_start + $batch_size;
        if ($already > $batch_start && $already < $batch_end) {
            $start = $already;
            $slice = array_slice($groups, $start, $batch_end - $start);
        } else {
            $start = $batch_start;
            $slice = array_slice($groups, $start, $batch_size);
        }

        if ($already >= count($groups)) {
            list($membership, $catalog) = $this->mosyle_groups_work_maps($work);
            $this->mosyle_set_fetch_activity($org, 'Saving groups');
            $saved = $this->mosyle_save_accumulated_groups($org, $membership, $catalog);
            if ($saved !== true) {
                return [
                    'status' => 'error',
                    'message' => $saved,
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => $already,
                    'group_total' => count($groups),
                    'next_index' => $index,
                    'done' => false,
                    'retryable' => true,
                ];
            }
            $this->mosyle_succeed_admin_fetch($org);
            return [
                'status' => 'success',
                'message' => "Mosyle groups updated for $org",
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $already,
                'group_total' => count($groups),
                'next_index' => $index,
                'done' => true,
            ];
        }

        if ($slice !== [] && $already >= ($start + count($slice))) {
            return [
                'status' => 'success',
                'message' => 'Group membership page fetched',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $already,
                'group_total' => count($groups),
                'next_index' => $index + 1,
                'done' => false,
            ];
        }

        if ($slice === []) {
            $needed = (int) floor($already / $batch_size) + 1;
            return [
                'status' => 'success',
                'message' => 'Group membership page fetched',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $already,
                'group_total' => count($groups),
                'next_index' => max(1, $needed),
                'done' => false,
            ];
        }

        $this->mosyle_set_fetch_activity($org, 'Fetching groups');
        $batch_failures = [];
        $batch_map = [];
        $batch_catalog = [];
        $fetched_in_batch = 0;
        $auth_expired = false;
        $rate_limited = false;
        $rate_message = '';
        foreach ($slice as $group) {
            $info = $this->mosyle_get_devicegroup_info($token, $bearer, $group['id']);
            if (empty($info['ok']) && !empty($info['auth_expired'])) {
                $this->mosyle_clear_fetch_bearer($org);
                $login = $this->mosyle_login_org($org);
                if (!empty($login['ok'])) {
                    $this->mosyle_store_fetch_bearer($org, $login['bearer']);
                    $token = $login['token'];
                    $bearer = $login['bearer'];
                    $info = $this->mosyle_get_devicegroup_info($token, $bearer, $group['id']);
                }
            }
            if (empty($info['ok'])) {
                if (!empty($info['rate_limited'])) {
                    $rate_limited = true;
                    $rate_message = $info['message'] ?? 'Mosyle API rate limit reached';
                    break;
                }
                if (!empty($info['auth_expired'])) {
                    $auth_expired = true;
                    $this->mosyle_clear_fetch_bearer($org);
                }
                $batch_failures[] = (string) ($group['id'] ?? '');
                break;
            }
            $name = $info['name'] !== '' ? $info['name'] : ($group['name'] ?? '');
            $gid = (string) ($group['id'] ?? '');
            if ($gid !== '') {
                $batch_catalog[$gid] = $name;
            }
            $batch_map = $this->mosyle_accumulate_group_membership(
                $batch_map,
                $gid,
                $name,
                $info['udids']
            );
            $fetched_in_batch++;
        }

        // Keep successful groups from this batch even when later ones fail/429.
        $persisted = true;
        $membership = null;
        $catalog = null;
        if ($fetched_in_batch > 0) {
            list($membership, $catalog) = $this->mosyle_groups_work_maps($work);
            list($membership, $catalog) = $this->mosyle_fold_group_membership(
                $membership,
                $catalog,
                $batch_map,
                $batch_catalog
            );
            $already = min($start + $fetched_in_batch, count($groups));
            $persisted = $this->mosyle_persist_groups_work($org, $groups, $already, $membership, $catalog);
            $work['processed'] = $already;
            $work['membership'] = $membership;
            $work['catalog'] = $catalog;
        }

        if ($rate_limited) {
            $this->mosyle_mark_rate_limited($org);
            $this->mosyle_set_fetch_activity($org, 'Rate limited');
            return [
                'status' => 'error',
                'message' => $rate_message,
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $already,
                'group_total' => count($groups),
                'next_index' => $index,
                'done' => false,
                'retryable' => true,
                'rate_limited' => true,
            ];
        }

        if ($batch_failures !== []) {
            return [
                'status' => 'error',
                'message' => $auth_expired
                    ? 'Mosyle authentication expired'
                    : ('Failed to load group info for: ' . implode(', ', $batch_failures)),
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $already,
                'group_total' => count($groups),
                'next_index' => $index,
                'done' => false,
                'retryable' => true,
                'failed_ids' => $batch_failures,
            ];
        }

        $processed = min($start + count($slice), count($groups));
        if ($fetched_in_batch === 0) {
            list($membership, $catalog) = $this->mosyle_groups_work_maps($work);
            $persisted = $this->mosyle_persist_groups_work($org, $groups, $processed, $membership, $catalog);
        } else {
            $processed = $already;
        }
        if (!$persisted) {
            return [
                'status' => 'error',
                'message' => 'Failed to save group membership to cache',
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $start,
                'group_total' => count($groups),
                'next_index' => $index,
                'done' => false,
                'retryable' => true,
            ];
        }
        if ($membership === null || $catalog === null) {
            list($membership, $catalog) = $this->mosyle_groups_work_maps($work);
        }
        if ($processed >= count($groups)) {
            $this->mosyle_set_fetch_activity($org, 'Saving groups');
            $saved = $this->mosyle_save_accumulated_groups($org, $membership, $catalog);
            if ($saved !== true) {
                return [
                    'status' => 'error',
                    'message' => $saved,
                    'org' => $org,
                    'phase' => 'groups',
                    'group_index' => $processed,
                    'group_total' => count($groups),
                    'next_index' => $index,
                    'done' => false,
                    'retryable' => true,
                ];
            }
            $this->mosyle_succeed_admin_fetch($org);
            return [
                'status' => 'success',
                'message' => "Mosyle groups updated for $org",
                'org' => $org,
                'phase' => 'groups',
                'group_index' => $processed,
                'group_total' => count($groups),
                'next_index' => $index,
                'done' => true,
            ];
        }

        $this->mosyle_set_fetch_activity($org, 'Fetching groups');

        return [
            'status' => 'success',
            'message' => 'Group membership page fetched',
            'org' => $org,
            'phase' => 'groups',
            'group_index' => $processed,
            'group_total' => count($groups),
            'next_index' => $index + 1,
            'batch_size' => $batch_size,
            'done' => false,
        ];
    }

    /**
     * Sync Mac device list for one org into client_data (devices-only / partial).
     * Always copies prior device_groups + group_catalog; does not call the groups API.
     * Caller owns refresh_lock when $refresh_token is non-empty.
     *
     * @param string $org
     * @param string $refresh_token
     * @return array{status:string,message:string,device_count:int}
     */
    private function mosyle_refresh_org_devices($org, $refresh_token = '')
    {
        $login = $this->mosyle_login_org($org);
        if (empty($login['ok'])) {
            return [
                'status' => 'Error',
                'message' => $login['message'] ?? 'Missing Mosyle credentials',
                'device_count' => 0,
            ];
        }
        $token = $login['token'];
        $bearerToken = $login['bearer'];

        $page_size = 100;
        $all_devices = [];
        $page = 1;
        $total_rows = null;
        $status = 'OK';
        $status_message = 'Cache updated';

        do {
            if ($refresh_token !== '') {
                $this->mosyle_touch_refresh_lock($org, $refresh_token);
            }

            $listed = $this->mosyle_list_mac_page($token, $bearerToken, $page, $page_size);
            if (empty($listed['ok'])) {
                if (!empty($listed['auth_expired'])) {
                    $this->mosyle_clear_fetch_bearer($org);
                    $login = $this->mosyle_login_org($org);
                    if (!empty($login['ok'])) {
                        $token = $login['token'];
                        $bearerToken = $login['bearer'];
                        $listed = $this->mosyle_list_mac_page($token, $bearerToken, $page, $page_size);
                    }
                }
            }
            if (empty($listed['ok'])) {
                if (!empty($listed['rate_limited'])) {
                    error_log("Mosyle API rate limit hit for org: $org - extending cache timeout to 1 hour");
                    $this->mosyle_mark_rate_limited($org);
                    $status = 'RateLimited';
                    $status_message = $listed['message'] ?? 'Mosyle API rate limit reached';
                } else {
                    $status = 'Error';
                    $status_message = $listed['message'] ?? 'Mosyle API error';
                    error_log("Mosyle API error for org $org page $page: $status_message");
                }
                break;
            }

            $devices = $listed['devices'] ?? [];
            if (!is_array($devices)) {
                $devices = [];
            }
            foreach ($this->mosyle_slim_cached_devices($devices) as $device) {
                $all_devices[] = $device;
            }
            $got = count($devices);
            $rows = (int) ($listed['rows'] ?? 0);
            $api_page_size = (int) ($listed['page_size'] ?? 0);
            if ($total_rows === null && $rows > 0) {
                $total_rows = $rows;
            }
            $effective_page_size = ($api_page_size > 0) ? $api_page_size : $page_size;

            if ($got === 0) {
                break;
            }
            if ($total_rows !== null && count($all_devices) >= $total_rows) {
                break;
            }
            if ($got < $effective_page_size) {
                break;
            }
            $page++;
        } while ($page <= 500);

        if ($status === 'OK') {
            // Per-page slim already reduced peak RAM; save_client_data slims again (idempotent).
            if (!$this->mosyle_save_client_data($org, $all_devices)) {
                return [
                    'status' => 'Error',
                    'message' => "Failed to save Mosyle device cache for $org",
                    'device_count' => count($all_devices),
                ];
            }
        }

        return [
            'status' => $status,
            'message' => $status_message,
            'device_count' => count($all_devices),
        ];
    }

    /**
     * Sync Business Mac device-group membership into client_data (one shot).
     *
     * @param string $org
     * @param string $refresh_token
     * @return array{status:string,message:string,group_count:int}
     */
    private function mosyle_refresh_org_groups($org, $refresh_token = '')
    {
        $batch_size = 5;
        $login = $this->mosyle_login_org($org);
        if (empty($login['ok'])) {
            return [
                'status' => 'Error',
                'message' => $login['message'] ?? 'Login failed',
                'group_count' => 0,
            ];
        }
        $token = getenv(strtoupper($org) . "_API");
        $bearer = $login['bearer'] ?? '';
        if (!$token || $bearer === '') {
            return ['status' => 'Error', 'message' => 'Missing Mosyle credentials or bearer', 'group_count' => 0];
        }

        if ($refresh_token !== '') {
            $this->mosyle_touch_refresh_lock($org, $refresh_token);
        }

        $listed = $this->mosyle_list_all_business_mac_groups($token, $bearer, 0);
        if (empty($listed['ok']) && !empty($listed['auth_expired'])) {
            $login = $this->mosyle_login_org($org);
            if (!empty($login['ok'])) {
                $bearer = $login['bearer'];
                $token = $login['token'] ?: $token;
                $listed = $this->mosyle_list_all_business_mac_groups($token, $bearer, 0);
            }
        }
        if (empty($listed['ok'])) {
            if (!empty($listed['rate_limited'])) {
                $this->mosyle_mark_rate_limited($org);
                return [
                    'status' => 'RateLimited',
                    'message' => $listed['message'] ?? 'Mosyle API rate limit reached',
                    'group_count' => 0,
                ];
            }
            return [
                'status' => 'Error',
                'message' => $listed['message'] ?? 'Failed to list device groups',
                'group_count' => 0,
            ];
        }

        $groups = $listed['groups'] ?? [];
        if (!is_array($groups) || count($groups) === 0) {
            $this->mosyle_store_inventory_counts($org, null, 0);
            $this->mosyle_store_groups_fetched($org);
            return [
                'status' => 'OK',
                'message' => 'No device groups returned; left existing membership unchanged',
                'group_count' => 0,
            ];
        }

        $membership = [];
        $catalog = [];
        $total = count($groups);
        for ($start = 0; $start < $total; $start += $batch_size) {
            if ($refresh_token !== '') {
                $this->mosyle_touch_refresh_lock($org, $refresh_token);
            }
            $slice = array_slice($groups, $start, $batch_size);
            $batch_map = [];
            $batch_catalog = [];
            foreach ($slice as $group) {
                $info = $this->mosyle_get_devicegroup_info($token, $bearer, $group['id']);
                if (empty($info['ok']) && !empty($info['auth_expired'])) {
                    $login = $this->mosyle_login_org($org);
                    if (!empty($login['ok'])) {
                        $bearer = $login['bearer'];
                        $token = $login['token'] ?: $token;
                        $info = $this->mosyle_get_devicegroup_info($token, $bearer, $group['id']);
                    }
                }
                if (empty($info['ok'])) {
                    if (!empty($info['rate_limited'])) {
                        $this->mosyle_mark_rate_limited($org);
                        return [
                            'status' => 'RateLimited',
                            'message' => $info['message'] ?? 'Mosyle API rate limit reached',
                            'group_count' => $total,
                        ];
                    }
                    return [
                        'status' => 'Error',
                        'message' => 'Failed to load group info for: ' . (string) ($group['id'] ?? ''),
                        'group_count' => $total,
                    ];
                }
                $name = $info['name'] !== '' ? $info['name'] : ($group['name'] ?? '');
                $gid = (string) ($group['id'] ?? '');
                if ($gid !== '') {
                    $batch_catalog[$gid] = $name;
                }
                $batch_map = $this->mosyle_accumulate_group_membership(
                    $batch_map,
                    $gid,
                    $name,
                    $info['udids']
                );
            }
            list($membership, $catalog) = $this->mosyle_fold_group_membership(
                $membership,
                $catalog,
                $batch_map,
                $batch_catalog
            );
        }

        // Same size/truncation checks as Admin Fetch groups finalize.
        $saved = $this->mosyle_merge_groups_into_client_data($org, $membership, $catalog, true);
        if ($saved !== true) {
            return [
                'status' => 'Error',
                'message' => is_string($saved) ? $saved : 'Failed to save group membership to cache',
                'group_count' => $total,
            ];
        }
        $this->mosyle_store_inventory_counts($org, null, $total);
        $this->mosyle_store_groups_fetched($org);

        return [
            'status' => 'OK',
            'message' => 'Groups updated',
            'group_count' => $total,
        ];
    }

    /**
     * Background (post-request) org refresh: devices and/or groups.
     * Private so it is not exposed as a /module/mosyle HTTP action.
     *
     * @param string $org
     * @param string $refresh_token
     * @param bool $need_devices
     * @param bool $need_groups
     * @return void
     */
    private function run_org_cache_refresh_background($org, $refresh_token, $need_devices = true, $need_groups = false)
    {
        $this->mosyle_release_client_request();

        $org = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $org);
        if ($org === '' || $refresh_token === '') {
            return;
        }

        // Confirm we still own the lock, and that Admin Fetch did not start.
        $lock = $this->mosyle_cache_latest($org . '_refresh_lock', ['value']);
        if (!$lock || (string) $lock->value !== (string) $refresh_token) {
            return;
        }
        if ($this->mosyle_org_fetch_in_progress($org)) {
            $this->mosyle_release_refresh_lock($org, $refresh_token);
            return;
        }

        set_time_limit(600);
        ignore_user_abort(true);
        $fetch_started = time();
        $record_duration = false;

        try {
            if ($need_devices) {
                $record_duration = true;
                $dev = $this->mosyle_refresh_org_devices($org, $refresh_token);
                if (($dev['status'] ?? '') !== 'OK') {
                    error_log('Mosyle background devices refresh for ' . $org . ': '
                        . ($dev['message'] ?? $dev['status'] ?? 'failed'));
                    // Still attempt groups if requested and devices only rate-limited/errored
                    // with an existing cache — groups can proceed independently when devices skipped.
                }
            }

            if ($need_groups) {
                $record_duration = true;
                // Re-check staleness in case Admin Fetch finished groups while we waited.
                if ($this->mosyle_groups_stale($org)) {
                    $grp = $this->mosyle_refresh_org_groups($org, $refresh_token);
                    if (($grp['status'] ?? '') !== 'OK') {
                        error_log('Mosyle background groups refresh for ' . $org . ': '
                            . ($grp['message'] ?? $grp['status'] ?? 'failed'));
                    }
                }
            }
        } finally {
            if ($record_duration) {
                $this->mosyle_store_fetch_duration($org, time() - $fetch_started);
            }
            $this->mosyle_release_refresh_lock($org, $refresh_token);
        }
    }

    /**
     * Check-in / process: refresh org cache without blocking the client when possible.
     * - No cache yet: synchronous devices fetch (needed to match the serial).
     * - Stale devices and/or groups: schedule shutdown refresh; caller uses current cache.
     *
     * @param string $org
     * @return bool True if device cache was refreshed synchronously (caller should drop in-request payload cache)
     */
    public function schedule_org_cache_refresh($org)
    {
        // Model::process() calls this in-process. A browser hit of the same URL must not start a fetch.
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? [];
        if (($caller['class'] ?? '') !== 'Mosyle_model') {
            jsonView(['status' => 'error', 'message' => 'Not available'], 404);
            return false;
        }
        if (!$this->can_refresh_mosyle_cache()) {
            return false;
        }

        $org = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $org);
        if ($org === '') {
            return false;
        }

        $enabled = $this->mosyle_enabled_orgs();
        if (!in_array($org, $enabled, true)) {
            return false;
        }

        $has_cache = (bool) $this->mosyle_cache_latest($org . '_client_data', ['id']);
        $need_devices = !$has_cache || $this->mosyle_devices_stale($org);
        $need_groups = $this->mosyle_groups_stale($org);

        if (!$need_devices && !$need_groups) {
            return false;
        }

        // Cold start: must have device cache before matching this client.
        if (!$has_cache) {
            if ($this->mosyle_org_fetch_in_progress($org)) {
                return false;
            }
            $token = $this->mosyle_try_acquire_refresh_lock($org);
            if ($token === false) {
                return false;
            }
            $started = time();
            $dev = ['status' => 'Error'];
            try {
                set_time_limit(120);
                $dev = $this->mosyle_refresh_org_devices($org, $token);
            } finally {
                $this->mosyle_store_fetch_duration($org, time() - $started);
                $this->mosyle_release_refresh_lock($org, $token);
            }
            // Only queue groups when devices landed — otherwise merge has no cache.
            if (($dev['status'] ?? '') === 'OK' && $this->mosyle_groups_stale($org)) {
                $this->mosyle_queue_shutdown_refresh($org, false, true);
            }
            return (($dev['status'] ?? '') === 'OK');
        }

        if ($this->mosyle_org_fetch_in_progress($org)) {
            return false;
        }

        $this->mosyle_queue_shutdown_refresh($org, $need_devices, $need_groups);
        return false;
    }

    /**
     * Acquire refresh lock and register a shutdown runner (once per org per request).
     *
     * @param string $org
     * @param bool $need_devices
     * @param bool $need_groups
     * @return void
     */
    private function mosyle_queue_shutdown_refresh($org, $need_devices, $need_groups)
    {
        if (!$need_devices && !$need_groups) {
            return;
        }
        if (!empty(self::$scheduled_org_refresh[$org])) {
            return;
        }

        $token = $this->mosyle_try_acquire_refresh_lock($org);
        if ($token === false) {
            return;
        }

        self::$scheduled_org_refresh[$org] = true;
        ignore_user_abort(true);
        register_shutdown_function(function () use ($org, $token, $need_devices, $need_groups) {
            $this->run_org_cache_refresh_background($org, $token, $need_devices, $need_groups);
        });
    }

    public function update_mosyle_cache($oneOrg = null)
    {
        // Always require POST — URL path args must not skip CSRF (no $return_result flag).
        // Single-device refreshes are handled by recheck_mosyle().
        if (!$this->mosyle_require_post()) {
            return null;
        }
        if (!$this->can_refresh_mosyle_cache()) {
            jsonView(['status' => 'error', 'message' => 'Admin access required', 'orgs' => []], 403);
            return null;
        }

        if ($oneOrg !== null && $oneOrg !== '') {
            $oneOrg = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $oneOrg);
            if ($oneOrg === '') {
                jsonView(['status' => 'error', 'message' => 'Invalid organization', 'orgs' => []]);
                return null;
            }
        }

        $this->mosyle_release_session_lock();
        set_time_limit(120);

        $orgs = array_values(array_filter(array_map('trim', explode(",", (string) getenv('MOSYLE_ENABLED_ORGS')))));
        $results = [];
        $org_index = 0;
        $org_count = count($orgs);

        foreach($orgs as $org){
            if ($oneOrg !== null && $oneOrg !== '' && $oneOrg != $org) {
                continue;
            }

            // Do not overwrite cache while another same-org fetch is running.
            if ($this->mosyle_org_fetch_in_progress($org)) {
                $results[$org] = [
                    'status' => 'Skipped',
                    'message' => 'Fetch already in progress; left existing cache unchanged',
                    'device_count' => 0,
                ];
                continue;
            }

            $t = strtoupper($org) . "_API";
            $u = strtoupper($org) . "_EMAIL";
            $p = strtoupper($org) . "_PASS";
            $token = getenv("$t");
            $username = getenv("$u");
            $password = getenv("$p");

            if (!$token || !$username || !$password) {
                $results[$org] = ['status' => 'Error', 'message' => 'Missing Mosyle credentials'];
                continue;
            }

            $refresh_token = $this->mosyle_try_acquire_refresh_lock($org);
            if ($refresh_token === false) {
                $results[$org] = [
                    'status' => 'Skipped',
                    'message' => 'Fetch already in progress; left existing cache unchanged',
                    'device_count' => 0,
                ];
                continue;
            }

            $fetch_started = time();
            try {
                // Device list only here (~30m partial). Prior device_groups are copied
                // forward; membership is rewritten only by Admin Fetch / 6h groups sync.
                $results[$org] = $this->mosyle_refresh_org_devices($org, $refresh_token);
            } finally {
                $this->mosyle_store_fetch_duration($org, time() - $fetch_started);
                $this->mosyle_release_refresh_lock($org, $refresh_token);
            }

            $org_index++;
            if ($oneOrg === null || $oneOrg === '') {
                if ($org_index < $org_count) {
                    usleep(250000);
                }
            }
        }

        $response = [
            'status' => 'success',
            'message' => 'Mosyle cache updated',
            'orgs' => $results,
        ];

        if ($oneOrg !== null && $oneOrg !== '') {
            $orgResult = $results[$oneOrg] ?? null;
            $orgStatus = $orgResult['status'] ?? 'Error';
            if (!$orgResult || ($orgStatus !== 'OK' && $orgStatus !== 'Skipped')) {
                $response['status'] = 'error';
                $response['message'] = $orgResult['message'] ?? 'Failed to refresh requested organization';
            } else {
                $response['message'] = $orgStatus === 'Skipped'
                    ? ($orgResult['message'] ?? "Mosyle cache left unchanged for $oneOrg")
                    : "Mosyle cache updated for $oneOrg";
            }
        } else {
            foreach ($results as $orgResult) {
                $orgStatus = $orgResult['status'] ?? 'Error';
                if ($orgStatus !== 'OK' && $orgStatus !== 'Skipped') {
                    $response['status'] = 'error';
                    $response['message'] = 'One or more organizations failed to refresh';
                    break;
                }
            }
        }

        jsonView($response);
        return $response;
    }

    public function process_mosyle_data($incoming_serial = '')
    {
        // Check if user has admin access OR if this is a client check-in
        if ((!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') && 
            (!isset($GLOBALS['auth']) || $GLOBALS['auth'] !== 'report')) {
            jsonView(['error' => 'Admin access required'], 403);
            return;
        }
        
        // Check if we are returning a list of all serials or processing a serial
        // Returns either a list of all serial numbers in MunkiReport OR
        // a JSON of what serial number was just ran with the status of the run

        // Remove non-serial number characters
        $incoming_serial = preg_replace("/[^A-Za-z0-9_\-]/", '', $incoming_serial);
        $method = $_SERVER['REQUEST_METHOD'] ?? '';

        // Bulk POST body (no URL serial). Single-serial POST uses the path below.
        if ($method === 'POST' && $incoming_serial === '') {
            if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
                jsonView(['error' => 'Admin access required'], 403);
                return;
            }
            // Long match loop does not need the session lock; release so parallel
            // admin GETs (status table) cannot block this request or vice versa.
            $this->mosyle_release_session_lock();
            $raw_serials = $_POST['serials'] ?? [];
            if (is_string($raw_serials)) {
                $decoded = json_decode($raw_serials, true);
                $serials = is_array($decoded) ? $decoded : [];
            } elseif (is_array($raw_serials)) {
                $serials = $raw_serials;
            } else {
                $serials = [];
            }
            $serials = array_values(array_filter(array_map('strval', $serials)));
            $serials = array_slice($serials, 0, 50);
            if (!$serials) {
                jsonView(['status' => 0, 'results' => [], 'error' => 'No serials']);
                return;
            }
            set_time_limit(120);

            $results = [];
            foreach ($serials as $serial) {
                $results[] = $this->process_one_mosyle_serial($serial);
            }
            // DEBUG notices would prepend HTML and break jQuery's JSON parser.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            jsonView(['status' => 1, 'results' => $results]);
            return;
        }

        if ( $incoming_serial == ''){
            if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
                jsonView(['error' => 'Admin access required'], 403);
                return;
            }
            // Get serial numbers for selected Mosyle-enabled orgs (or all if none specified)
            $machine = new Mosyle_model();
            $orgs_array = $this->mosyle_enabled_orgs();
            // Sanitize each org value to prevent SQL injection
            $orgs_array = array_values(array_filter(array_map(function ($org) {
                return preg_replace('/[^A-Za-z0-9_\-]+/', '', $org);
            }, $orgs_array)));

            if (isset($_GET['orgs'])) {
                $requested = array_values(array_filter(array_map(function ($org) {
                    return preg_replace('/[^A-Za-z0-9_\-]+/', '', trim((string) $org));
                }, explode(',', (string) $_GET['orgs']))));
                $enabled_lookup = array_fill_keys($orgs_array, true);
                $orgs_array = [];
                foreach ($requested as $org) {
                    if ($org !== '' && isset($enabled_lookup[$org])) {
                        $orgs_array[] = $org;
                    }
                }
                $orgs_array = array_values(array_unique($orgs_array));
            }

            if (empty($orgs_array)) {
                // Filtered request with nothing valid → empty work list.
                // Unfiltered with no .env orgs → keep the explicit error.
                if (isset($_GET['orgs'])) {
                    jsonView([]);
                } else {
                    jsonView(['error' => 'No valid organizations configured']);
                }
                return;
            }

            $out = [];

            // Multi-org (and single-org when BU names match): serials in BUs named like enabled orgs
            $placeholders = str_repeat('?,', count($orgs_array) - 1) . '?';
            $sql = "SELECT rd.serial_number, bu2.value
                    FROM business_unit bu
                    JOIN business_unit bu2 ON bu2.unitid = bu.unitid
                    JOIN machine_group mg ON mg.groupid = bu2.value
                    JOIN reportdata rd ON rd.machine_group = mg.groupid
                    WHERE bu.property = 'name' AND bu.value IN ($placeholders) AND bu2.property = 'machine_group' AND mg.property = 'name' AND rd.archive_status = '0'";

            foreach ($machine->query($sql, $orgs_array) as $serialobj) {
                $out[] = $serialobj->serial_number;
            }

            // Single-org fallback only when the deployment has one enabled org (not one UI filter).
            // Covers machines with no BU / BU name that does not match the Mosyle org key.
            // Multi-org keeps BU-only listing so org mappings stay explicit.
            if (count($this->mosyle_enabled_orgs()) === 1 && count($orgs_array) === 1) {
                $org = $orgs_array[0];
                $cache_row = $this->mosyle_cache_latest($org . '_client_data', ['value']);
                $cache = ($cache_row && is_string($cache_row->value))
                    ? json_decode($cache_row->value, true)
                    : null;
                $devices = [];
                if (is_array($cache) && isset($cache['response'][0]['devices']) && is_array($cache['response'][0]['devices'])) {
                    $devices = $cache['response'][0]['devices'];
                }
                $cached_serials = [];
                foreach ($devices as $device) {
                    $sn = isset($device['serial_number']) ? (string) $device['serial_number'] : '';
                    if ($sn !== '') {
                        $cached_serials[] = $sn;
                    }
                }
                $cached_serials = array_values(array_unique($cached_serials));
                foreach (array_chunk($cached_serials, 500) as $chunk) {
                    if ($chunk === []) {
                        continue;
                    }
                    $serial_placeholders = str_repeat('?,', count($chunk) - 1) . '?';
                    $active_sql = "SELECT rd.serial_number
                                   FROM reportdata rd
                                   WHERE rd.archive_status = '0' AND rd.serial_number IN ($serial_placeholders)";
                    foreach ($machine->query($active_sql, $chunk) as $serialobj) {
                        $out[] = $serialobj->serial_number;
                    }
                }
            }

            $out = array_values(array_unique($out));

            // Send result
            jsonView($out);
            return;
        }

        // State-changing single-serial process must be POST (CSRF via authorized()).
        if ($method !== 'POST') {
            jsonView(['error' => 'POST required'], 405);
            return;
        }
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            if (!isset($GLOBALS['auth']) || $GLOBALS['auth'] !== 'report') {
                jsonView(['error' => 'Admin access required'], 403);
                return;
            }
        }
        $this->mosyle_release_session_lock();
        jsonView($this->process_one_mosyle_serial($incoming_serial));
    }

    /**
     * Rematch one serial against cached Mosyle org data.
     *
     * @param string $serial
     * @return array
     */
    private function process_one_mosyle_serial($serial)
    {
        $serial = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $serial);
        if ($serial === '') {
            return ['serial' => '', 'process_status' => 'Skipping machine, does not exist'];
        }

        if (!authorized_for_serial($serial)) {
            return ['serial' => $serial, 'process_status' => 'Not authorized'];
        }

        $org = $this->resolve_org_for_serial($serial);
        if (!$org) {
            return ['serial' => $serial, 'process_status' => 'Organization not found for serial'];
        }

        $machine = new Mosyle_model($serial);
        $result = $machine->process('', [
            'serial_number' => $serial,
            'org' => $org,
        ], [
            'skip_cache_refresh' => true,
            'source' => 'cache',
        ]);

        $message = $result['message'] ?? 'Error';
        if (($result['status'] ?? '') === 'success') {
            return ['serial' => $serial, 'process_status' => $message];
        }

        return ['serial' => $serial, 'process_status' => $message];
    }

    public function recheck_mosyle($serial = '')
    {
        if (!$this->mosyle_require_post()) {
            return;
        }
        $serial = preg_replace("/[^A-Za-z0-9_\-]/", '', (string) $serial);
        if (!$serial) {
            jsonView(['status' => 'error', 'message' => 'Invalid serial number format'], 400);
            return;
        }

        require_authorized_serial($serial);

        $org = $this->resolve_org_for_serial($serial);
        if (!$org) {
            jsonView(['status' => 'error', 'message' => 'Organization not found for serial'], 404);
            return;
        }

        $this->mosyle_release_session_lock();

        $force_live = isset($_GET['force_live']) && $_GET['force_live'] === '1';
        $liveDevices = null;
        if ($force_live) {
            $acquire = $this->mosyle_live_pull_try_acquire($serial);
            if (empty($acquire['ok'])) {
                $cooldown_remaining = (int) ($acquire['retry_after'] ?? $this->mosyle_live_pull_cooldown_seconds());
                jsonView([
                    'status' => 'error',
                    'message' => "Wait {$cooldown_remaining}s before another live Mosyle pull for this Mac.",
                    'source' => 'live_api',
                    'org' => $org,
                    'retry_after' => $cooldown_remaining,
                    'cooldown_seconds' => $this->mosyle_live_pull_cooldown_seconds(),
                ], 429);
                return;
            }

            $liveFetchResult = $this->fetch_live_device_data($org, $serial);
            if (($liveFetchResult['status'] ?? 'error') !== 'success') {
                // Release so a transient Mosyle error can be retried immediately.
                $this->mosyle_live_pull_cooldown_clear($serial);
                jsonView([
                    'status' => 'error',
                    'message' => $liveFetchResult['message'] ?? 'Failed to fetch live Mosyle data',
                    'source' => 'live_api',
                    'org' => $org,
                ], 502);
                return;
            }
            $liveDevices = $liveFetchResult['devices'] ?? [];
            $this->merge_live_device_into_cache($org, $serial, $liveDevices);
        }

        $data = [
            'serial_number' => $serial,
            'org' => $org,
        ];

        $mosyle = new Mosyle_model($serial);
        $processResult = $mosyle->process('', $data, [
            'skip_cache_refresh' => $force_live,
            'source' => $force_live ? 'live_api' : 'cache',
            'live_devices' => $liveDevices,
        ]);

        if (($processResult['status'] ?? 'error') !== 'success') {
            jsonView([
                'status' => 'error',
                'message' => $processResult['message'] ?? 'Failed to process Mosyle data',
                'source' => $force_live ? 'live_api' : 'cache',
                'org' => $org,
                'details' => $processResult,
            ], 500);
            return;
        }

        $payload = [
            'status' => 'success',
            'message' => $force_live ? 'Pulled live Mosyle API data and refreshed this device' : 'Refreshed Mosyle data from cache',
            'source' => $force_live ? 'live_api' : 'cache',
            'org' => $org,
            'details' => $processResult,
        ];
        if ($force_live) {
            $payload['retry_after'] = $this->mosyle_live_pull_cooldown_seconds();
            $payload['cooldown_seconds'] = $this->mosyle_live_pull_cooldown_seconds();
        }
        jsonView($payload);
    }

    /**
     * REST API for retrieving sync status data for widget
     * @author tuxudo (adapted for Mosyle)
     *
     **/
     public function get_sync_status()
     {
         $this->mosyle_widget_json_counts(
             "SELECT COUNT( CASE WHEN sync_status = 'out_of_sync' THEN 1 END) AS 'out_of_sync',
                     COUNT( CASE WHEN sync_status = 'in_sync' THEN 1 END) AS 'in_sync'"
             . $this->mosyle_widget_from_where()
         );
     }

    /**
     * Last Mosyle agent beat buckets for the report widget.
     **/
    public function get_last_beat()
    {
        $now = (int) time();
        $week = $now - 604800;
        $month = $now - 2592000;
        $this->mosyle_widget_json_counts(
            "SELECT COUNT(CASE WHEN last_beat > 0 AND last_beat <= $month THEN 1 END) AS 'over_1_month',
                    COUNT(CASE WHEN last_beat > $month AND last_beat <= $week THEN 1 END) AS 'over_1_week',
                    COUNT(CASE WHEN last_beat > $week THEN 1 END) AS 'this_week',
                    COUNT(CASE WHEN last_beat IS NULL OR last_beat = 0 THEN 1 END) AS 'unknown'"
            . $this->mosyle_widget_from_where()
        );
    }

    /**
     * Last successful Mosyle command buckets (same windows as last_beat).
     **/
    public function get_last_command()
    {
        $now = (int) time();
        $week = $now - 604800;
        $month = $now - 2592000;
        $this->mosyle_widget_json_counts(
            "SELECT COUNT(CASE WHEN MacCommandsSuccessDate > 0 AND MacCommandsSuccessDate <= $month THEN 1 END) AS 'over_1_month',
                    COUNT(CASE WHEN MacCommandsSuccessDate > $month AND MacCommandsSuccessDate <= $week THEN 1 END) AS 'over_1_week',
                    COUNT(CASE WHEN MacCommandsSuccessDate > $week THEN 1 END) AS 'this_week',
                    COUNT(CASE WHEN MacCommandsSuccessDate IS NULL OR MacCommandsSuccessDate = 0 THEN 1 END) AS 'unknown'"
            . $this->mosyle_widget_from_where()
        );
    }

    /**
     * Scroll widget counts for allowlisted Mosyle string columns.
     * Returns [{label, count}, ...]; empty/null labels are omitted.
     **/
    public function get_scroll_widget($column = '')
    {
        if (!$this->mosyle_widget_authorized()) {
            jsonView(['error' => 'Unauthorized access to Mosyle data'], 403);
            return;
        }

        $column = preg_replace('/[^A-Za-z0-9_\-]+/', '', (string) $column);

        // Column => extra AND clause (without leading AND). Empty = no extra filter.
        $allowed = [
            'mosyle_enrollment_type' => 'mosyle.in_mosyle = 1',
            'school_name' => '',
            'mdm_agent_ver' => '',
            'mdm_agent_app_ver' => '',
            'security_app_ver' => '',
            'av_app_ver' => '',
            'agent_status' => 'mosyle.in_mosyle = 1',
        ];

        if (!array_key_exists($column, $allowed)) {
            jsonView(['error' => "Column '$column' not allowed"]);
            return;
        }

        $emptyFilter = "`mosyle`.`$column` IS NOT NULL AND `mosyle`.`$column` != ''";
        $extra = trim((string) $allowed[$column]);
        if ($extra !== '') {
            $extra .= ' AND ' . $emptyFilter;
        } else {
            $extra = $emptyFilter;
        }

        $sql = "SELECT `mosyle`.`$column` AS label, COUNT(*) AS count"
            . $this->mosyle_widget_from_where($extra)
            . " GROUP BY `mosyle`.`$column` ORDER BY count DESC";

        $out = [];
        $queryobj = new Mosyle_model();
        $results = $queryobj->query($sql);
        if ($results) {
            foreach ($results as $row) {
                $label = isset($row->label) ? trim((string) $row->label) : '';
                if ($label === '') {
                    continue;
                }
                $out[] = [
                    'label' => $label,
                    'count' => intval($row->count ?? 0),
                ];
            }
        }
        jsonView($out);
    }

    /**
     * Mosyle needosupdate buckets for the report widget.
     **/
    public function get_needosupdate()
    {
        $this->mosyle_widget_json_counts(
            "SELECT COUNT(CASE WHEN needosupdate IS NOT NULL AND needosupdate != ''
                    AND needosupdate NOT IN ('0', 'false', 'False', 'no') THEN 1 END) AS 'needs_update',
                    COUNT(CASE WHEN needosupdate IS NULL OR needosupdate = ''
                    OR needosupdate IN ('0', 'false', 'False', 'no') THEN 1 END) AS 'current'"
            . $this->mosyle_widget_from_where('mosyle.in_mosyle = 1')
        );
    }

    /**
     * Activation Lock enabled buckets for the report widget.
     **/
    public function get_activation_lock_enabled()
    {
        $this->mosyle_widget_json_counts(
            "SELECT COUNT(CASE WHEN isActivationLockEnabled = 0 THEN 1 END) AS '0',
                    COUNT(CASE WHEN isActivationLockEnabled = 1 THEN 1 END) AS '1'"
            . $this->mosyle_widget_from_where('mosyle.in_mosyle = 1')
        );
    }

    /**
     * VPN connection status buckets for the report widget.
     **/
    public function get_vpn_connected()
    {
        $this->mosyle_widget_json_counts(
            "SELECT COUNT(CASE WHEN LOWER(vpn_status) = 'disconnected' THEN 1 END) AS 'disconnected',
                    COUNT(CASE WHEN LOWER(vpn_status) = 'connecting' THEN 1 END) AS 'connecting',
                    COUNT(CASE WHEN LOWER(vpn_status) = 'connected' THEN 1 END) AS 'connected'"
            . $this->mosyle_widget_from_where('mosyle.in_mosyle = 1')
        );
    }

    /**
     * Business device group membership counts for the report scroll widget.
     * Honors mosyle_exclude_groups.yml. A Mac in several groups is counted in each.
     **/
    public function get_device_groups()
    {
        if (!$this->mosyle_widget_authorized()) {
            jsonView(['error' => 'Unauthorized access to Mosyle data'], 403);
            return;
        }

        $sql = "SELECT mosyle.device_groups"
            . $this->mosyle_widget_from_where(
                "mosyle.device_groups IS NOT NULL AND mosyle.device_groups != '' AND mosyle.device_groups != '[]'"
            );

        $counts = [];
        $queryobj = new Mosyle_model();
        $results = $queryobj->query($sql);
        if ($results) {
            foreach ($results as $row) {
                $filtered = $this->mosyle_filter_displayed_groups($row->device_groups ?? null);
                $groups = $filtered;
                if (is_string($filtered)) {
                    if ($filtered === '' || $filtered === '[]' || $filtered === 'null') {
                        continue;
                    }
                    $decoded = json_decode($filtered, true);
                    if (!is_array($decoded)) {
                        continue;
                    }
                    $groups = $decoded;
                }
                if (!is_array($groups)) {
                    continue;
                }
                $seen = [];
                foreach ($groups as $group) {
                    if (!is_array($group)) {
                        continue;
                    }
                    $name = trim((string) ($group['name'] ?? ''));
                    if ($name === '' || isset($seen[$name])) {
                        continue;
                    }
                    $seen[$name] = true;
                    $counts[$name] = ($counts[$name] ?? 0) + 1;
                }
            }
        }

        $out = [];
        foreach ($counts as $name => $count) {
            $out[] = ['label' => $name, 'count' => intval($count)];
        }
        usort($out, function ($a, $b) {
            if ($a['count'] === $b['count']) {
                return strcasecmp($a['label'], $b['label']);
            }
            return $b['count'] - $a['count'];
        });
        jsonView($out);
    }

    /**
     * True when the session may load Mosyle widget JSON.
     *
     * @return bool
     */
    private function mosyle_widget_authorized()
    {
        return isset($_SESSION['machine_groups']) && !empty($_SESSION['machine_groups']);
    }

    /**
     * FROM/WHERE clause for Mosyle report widgets (machine group + archive filter).
     *
     * @param string $extraAnd Additional AND clause without a leading AND
     * @return string
     */
    private function mosyle_widget_from_where($extraAnd = '')
    {
        $sql = " FROM mosyle LEFT JOIN reportdata USING (serial_number)";
        $filter = trim((string) get_machine_group_filter());
        $extraAnd = trim((string) $extraAnd);
        if ($filter !== '') {
            $sql .= ' ' . $filter;
            if ($extraAnd !== '') {
                $sql .= ' AND ' . $extraAnd;
            }
        } elseif ($extraAnd !== '') {
            $sql .= ' WHERE ' . $extraAnd;
        }
        return $sql;
    }

    /**
     * Run a SELECT of CASE counts and emit YAML button-widget JSON.
     *
     * @param string $sql
     * @return void
     */
    private function mosyle_widget_json_counts($sql)
    {
        if (!$this->mosyle_widget_authorized()) {
            jsonView(['error' => 'Unauthorized access to Mosyle data'], 403);
            return;
        }

        $out = [];
        $queryobj = new Mosyle_model();
        $result = $queryobj->query($sql);
        if ($result && isset($result[0])) {
            foreach ($result[0] as $label => $value) {
                if ($value > 0) {
                    $out[] = ['label' => (string) $label, 'count' => intval($value)];
                }
            }
        }
        jsonView($out);
    }

}