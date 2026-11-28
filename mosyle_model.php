<?php

require_once 'mosyle_controller.php';

use CFPropertyList\CFPropertyList;
use munkireport\lib\Request;

class Mosyle_model extends \Model
{
    private static $orgPayloadCache = [];

    public function __construct($serial = '')
    {
        parent::__construct('id', 'mosyle'); // Primary key, tablename
        $this->rs['id'] = '';
        $this->rs['serial_number'] = $serial;
        $this->rs['in_mosyle'] = null;
        $this->rs['registered_date'] = '';
        $this->rs['last_beat'] = '';
        $this->rs['mosyle_user'] = '';
        $this->rs['mosyle_user_type'] = '';
        $this->rs['mosyle_enrollment_type'] = '';
        $this->rs['is_supervised'] = null;
        $this->rs['open_direct_device_link'] = '';
        $this->rs['date_info'] = '';
        $this->rs['activation_bypass'] = '';
        $this->rs['AutoSetupAdminAccounts'] = '';
        $this->rs['asset_tag'] = '';
        $this->rs['EnrolledViaDEP'] = null;
        $this->rs['IsActivationLockManageable'] = null;
        $this->rs['IsUserEnrollment'] = null;
        $this->rs['UserApprovedEnrollment'] = null;
        $this->rs['DeviceAttestationStatus'] = '';
        $this->rs['date_checkin'] = '';
        $this->rs['client_last_updated'] = '';
        $this->rs['appVer'] = '';
        $this->rs['mdm_agent_ver'] = '';
        $this->rs['security_app_ver'] = '';
        $this->rs['av_app_ver'] = '';
        $this->rs['mdm_agent_app_ver'] = '';
        $this->rs['device_info_last_sync'] = '';
        $this->rs['device_info_sync_count'] = '';
        
        // Add the new date columns
        $this->rs['DeviceInfoAttemptDate'] = '';
        $this->rs['DeviceInfoSuccessDate'] = '';
        $this->rs['LastDeviceTokenDate'] = '';
        $this->rs['LastRemoteNotificationDate'] = '';
        $this->rs['MacCommandsAttemptDate'] = '';
        $this->rs['MacCommandsReplyAckAttemptDate'] = '';
        $this->rs['MacCommandsReplyAckSuccessDate'] = '';
        $this->rs['MacCommandsReplyResultsAttemptDate'] = '';
        $this->rs['MacCommandsReplyResultsSuccessDate'] = '';
        $this->rs['MacCommandsSuccessDate'] = '';

        // Add the new columns
        $this->rs['device_is_invalid'] = null;
        $this->rs['school_name'] = '';
        $this->rs['location_enabled'] = null;
        $this->rs['user_approval_dismissed'] = null;
        
        // Add sync status fields
        $this->rs['munkireport_checkin_timestamp'] = '';
        $this->rs['sync_status'] = '';

        // Device identity + Business device groups (JSON array of {id, name})
        $this->rs['deviceudid'] = '';
        $this->rs['device_groups'] = '';

        // OS update / Activation Lock / VPN (list-devices API)
        $this->rs['needosupdate'] = '';
        $this->rs['OSUpdateStatus'] = '';
        $this->rs['AvailableOSUpdates'] = '';
        $this->rs['isActivationLockEnabled'] = null;
        $this->rs['useremail'] = '';
        $this->rs['date_last_push'] = '';
        $this->rs['hasvpn'] = null;
        $this->rs['vpn_status'] = '';

        // Extra list-devices fields (API key status stored as agent_status)
        $this->rs['agent_status'] = '';
        $this->rs['lostmode_status'] = '';
        $this->rs['is_muted'] = null;
        $this->rs['is_deleted'] = null;
        $this->rs['device_name'] = '';
        $this->rs['date_lastlogin'] = '';
        $this->rs['date_profiles_info'] = '';

        if ($serial) {
            $this->retrieve_record($serial);
        }
        
        $this->serial_number = $serial;
    }

    /**
     * Load org cache JSON once per PHP request, indexed by serial.
     *
     * @param string $org
     * @return array|null
     */
    private function loadOrgCachePayload($org)
    {
        if (isset(self::$orgPayloadCache[$org])) {
            return self::$orgPayloadCache[$org];
        }

        $json = munkireport\models\Cache::select('value')
            ->where('module', 'mosyle')
            ->where('property', $org . '_client_data')
            ->orderBy('id', 'desc')
            ->value('value');
        if (!$json) {
            return null;
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return false;
        }

        $devices = $decoded['response'][0]['devices'] ?? [];
        $by_serial = [];
        if (is_array($devices)) {
            foreach ($devices as $device) {
                $sn = strtoupper(trim((string) ($device['serial_number'] ?? '')));
                if ($sn !== '') {
                    $by_serial[$sn] = $device;
                }
            }
        }

        self::$orgPayloadCache[$org] = [
            'status' => $decoded['status'] ?? 'Error',
            'by_serial' => $by_serial,
            'group_catalog' => (isset($decoded['group_catalog']) && is_array($decoded['group_catalog']))
                ? $decoded['group_catalog']
                : [],
        ];

        return self::$orgPayloadCache[$org];
    }

    //Function takes two variables - the postflight plist and the current org/business unit
    public function process($plist = '', $data = [], $options = [])
    {
        if (!is_array($data)) {
            $data = [];
        }

        $source = $options['source'] ?? 'cache';
        $skip_cache_refresh = !empty($options['skip_cache_refresh']);
        $live_devices = (isset($options['live_devices']) && is_array($options['live_devices'])) ? $options['live_devices'] : null;
        $parsed_client = false;

        //Process incoming plist, check if it's a string and not empty
        if(!empty($plist) && is_string($plist)){
            $parsed_client = true;
            $parser = new CFPropertyList();
            $parser->parse($plist);
            $plistParsed = $parser->toArray();

            $this->appVer = $this->plistString($plistParsed['appVer'] ?? null, 255);
            // Only set when the client sent the key, so an older script does not clear them.
            if (array_key_exists('mdm_agent_ver', $plistParsed)) {
                $this->mdm_agent_ver = $this->plistString($plistParsed['mdm_agent_ver'], 255);
            }
            if (array_key_exists('security_app_ver', $plistParsed)) {
                $this->security_app_ver = $this->plistString($plistParsed['security_app_ver'], 255);
            }
            if (array_key_exists('av_app_ver', $plistParsed)) {
                $this->av_app_ver = $this->plistString($plistParsed['av_app_ver'], 255);
            }
            if (array_key_exists('mdm_agent_app_ver', $plistParsed)) {
                $this->mdm_agent_app_ver = $this->plistString($plistParsed['mdm_agent_app_ver'], 255);
            }
            if (array_key_exists('device_info_last_sync', $plistParsed)) {
                $this->device_info_last_sync = $this->plistInt($plistParsed['device_info_last_sync']);
            }
            if (array_key_exists('device_info_sync_count', $plistParsed)) {
                $this->device_info_sync_count = $this->plistInt($plistParsed['device_info_sync_count']);
            }

            $this->device_is_invalid = $plistParsed['device_is_invalid'] ?? null;
            $this->school_name = $this->plistString($plistParsed['school_name'] ?? null, 100);
            $this->location_enabled = $plistParsed['location_enabled'] ?? null;
            $this->user_approval_dismissed = $plistParsed['user_approval_dismissed'] ?? null;

            $this->DeviceInfoAttemptDate = $this->plistInt($plistParsed['DeviceInfoAttemptDate'] ?? null);
            $this->DeviceInfoSuccessDate = $this->plistInt($plistParsed['DeviceInfoSuccessDate'] ?? null);
            $this->LastDeviceTokenDate = $this->plistInt($plistParsed['LastDeviceTokenDate'] ?? null);
            $this->LastRemoteNotificationDate = $this->plistInt($plistParsed['LastRemoteNotificationDate'] ?? null);
            $this->MacCommandsAttemptDate = $this->plistInt($plistParsed['MacCommandsAttemptDate'] ?? null);
            $this->MacCommandsReplyAckAttemptDate = $this->plistInt($plistParsed['MacCommandsReplyAckAttemptDate'] ?? null);
            $this->MacCommandsReplyAckSuccessDate = $this->plistInt($plistParsed['MacCommandsReplyAckSuccessDate'] ?? null);
            $this->MacCommandsReplyResultsAttemptDate = $this->plistInt($plistParsed['MacCommandsReplyResultsAttemptDate'] ?? null);
            $this->MacCommandsReplyResultsSuccessDate = $this->plistInt($plistParsed['MacCommandsReplyResultsSuccessDate'] ?? null);
            $this->MacCommandsSuccessDate = $this->plistInt($plistParsed['MacCommandsSuccessDate'] ?? null);
        }

        // One controller for org lookup and the cache refresh. Its constructor reloads module config.
        $mosyleController = null;

        //Get current machine and org for processing
        if (isset($data['org'])) {
            $serial = $data['serial_number'];
        } else {
            $data = [];
            try {
                $mosyleController = new Mosyle_controller();
                $org = $mosyleController->resolve_org_for_serial($this->serial_number);
                if (!$org) {
                    $this->saveClientReport($parsed_client);
                    return [
                        'status' => 'error',
                        'message' => 'No organization mapping found for serial',
                        'serial' => $this->serial_number,
                        'source' => $source,
                    ];
                }
                $data['org'] = $org;
            } catch (Exception $e) {
                error_log('Caught exception: ' . $e->getMessage());
                $this->saveClientReport($parsed_client);
                return [
                    'status' => 'error',
                    'message' => 'Failed to resolve organization for serial',
                    'serial' => $this->serial_number,
                    'source' => $source,
                ];
            }
            $serial = $this->serial_number;
        }

        //Delete existing record
        //$this->deleteWhere('serial_number=?', $serial);
        //$this->save();

        // Kick off org cache refresh when devices (~30m) or groups (~6h) are stale.
        // With an existing cache this is non-blocking (shutdown); cold start syncs devices.
        // Matching below always uses the cache that exists now (stale OK).
        if (!$skip_cache_refresh) {
            if ($mosyleController === null) {
                $mosyleController = new Mosyle_controller();
            }
            if ($mosyleController->schedule_org_cache_refresh($data['org'])) {
                unset(self::$orgPayloadCache[$data['org']]);
            }
        }

        $device = null;
        $org_status = 'OK';
        $catalog = [];
        $serial_n = strtoupper(trim((string) $serial));
        if ($live_devices !== null) {
            foreach ($live_devices as $live_device) {
                if (strtoupper(trim((string) ($live_device['serial_number'] ?? ''))) === $serial_n) {
                    $device = $live_device;
                    break;
                }
            }
        } else {
            $payload = $this->loadOrgCachePayload($data['org']);
            if ($payload === null) {
                $this->saveClientReport($parsed_client);
                return [
                    'status' => 'error',
                    'message' => 'No cached Mosyle data available for organization',
                    'serial' => $serial,
                    'org' => $data['org'],
                    'source' => $source,
                ];
            }
            if ($payload === false) {
                $this->saveClientReport($parsed_client);
                return [
                    'status' => 'error',
                    'message' => 'Invalid Mosyle cache payload',
                    'serial' => $serial,
                    'org' => $data['org'],
                    'source' => $source,
                ];
            }

            $org_status = $payload['status'] ?? 'Error';
            $device = $payload['by_serial'][$serial_n] ?? null;
            $catalog = $payload['group_catalog'] ?? [];
        }

        if ($org_status == "OK") { //Check we have good data to process otherwise skip
            $exists = is_array($device);
            if ($exists) {
                        $this->in_mosyle = 1;
                        $this->registered_date = $device['date_enroll'] ?? null;
                        $this->last_beat = $device['date_last_beat'] ?? null;
                        $this->date_info = $device['date_info'] ?? null;
                        $this->DeviceAttestationStatus = $device['DeviceAttestationStatus'] ?? null;
                        $this->date_checkin = $device['date_checkin'] ?? null;
                        $this->activation_bypass = $device['activation_bypass'] ?? null;
                        $this->asset_tag = $device['asset_tag'] ?? null;
                        $this->deviceudid = $device['deviceudid'] ?? null;
                        $this->needosupdate = $device['needosupdate'] ?? null;
                        $this->OSUpdateStatus = $this->storeJsonOrString(
                            $this->enrichOsUpdateStatusNames(
                                $device['OSUpdateStatus'] ?? null,
                                $device['AvailableOSUpdates'] ?? null
                            )
                        );
                        $this->AvailableOSUpdates = $this->storeJsonOrString($device['AvailableOSUpdates'] ?? null);
                        $this->isActivationLockEnabled = $device['isActivationLockEnabled'] ?? null;
                        $this->useremail = $device['useremail'] ?? null;
                        $this->date_last_push = $device['date_last_push'] ?? null;
                        $this->hasvpn = $device['hasvpn'] ?? null;
                        $this->vpn_status = $device['vpn_status'] ?? null;
                        // API key is "status"; column is agent_status (not sync_status).
                        $this->agent_status = $device['status'] ?? null;
                        $this->lostmode_status = $device['lostmode_status'] ?? null;
                        $this->is_muted = $device['is_muted'] ?? null;
                        $this->is_deleted = $device['is_deleted'] ?? null;
                        $this->device_name = $device['device_name'] ?? null;
                        $this->date_lastlogin = $device['date_lastlogin'] ?? null;
                        $this->date_profiles_info = $device['date_profiles_info'] ?? null;

                        if (array_key_exists('device_groups', $device)) {
                            $encoded_groups = $this->encodeDeviceGroups(
                                $device['device_groups'],
                                $catalog
                            );
                            // Empty membership is authoritative only after a groups scan
                            // (catalog present). Devices-only / live list can include an
                            // empty device_groups field — keep the last full-sync value.
                            $incoming_empty = ($encoded_groups === '[]');
                            $catalog_present = is_array($catalog) && $catalog !== [];
                            if (!$incoming_empty || $catalog_present) {
                                $this->device_groups = $encoded_groups;
                            }
                        }
                        // Payload without device_groups: keep existing DB value.
                        
                        // Decode the AutoSetupAdminAccounts JSON string
                        $autoSetupAdminAccountsJson = $device['AutoSetupAdminAccounts'] ?? null;
                        $autoSetupAdminAccountsData = is_string($autoSetupAdminAccountsJson)
                            ? json_decode($autoSetupAdminAccountsJson, true)
                            : (is_array($autoSetupAdminAccountsJson) ? $autoSetupAdminAccountsJson : null);

                        // Check if decoding was successful and there is data
                        if (is_array($autoSetupAdminAccountsData) && isset($autoSetupAdminAccountsData[0]['shortName'])) {
                            // Retrieve the shortName value
                            $shortName = $autoSetupAdminAccountsData[0]['shortName'];
                            // Set the property using the extracted shortName
                            $this->AutoSetupAdminAccounts = $shortName;
                        } else {
                            // Handle the case when shortName is not found or JSON decoding fails
                            $this->AutoSetupAdminAccounts = null;
                        }
                        $this->mosyle_user = $this->plistString($device['username'] ?? null, 255);
                        $this->mosyle_user_type = $this->plistString($device['usertype'] ?? null, 255);
                        $this->mosyle_enrollment_type = $device['enrollment_type'] ?? null;
                        $this->is_supervised = $device['is_supervised'] ?? null;
                        $this->open_direct_device_link = $device['open_direct_device_link'] ?? null;

                        // Fetch the ManagementStatus JSON string from the device data
                        $managementStatusJson = $device['ManagementStatus'] ?? null;

                        // Decode the JSON string into an associative array
                        $managementStatusData = is_string($managementStatusJson)
                            ? json_decode($managementStatusJson, true)
                            : (is_array($managementStatusJson) ? $managementStatusJson : null);

                        // Check if decoding was successful and if the expected keys are present
                        if (is_array($managementStatusData)) {
                            // Retrieve the values and store them in the respective variables
                            $this->EnrolledViaDEP = $managementStatusData['EnrolledViaDEP'] ?? null;
                            $this->IsActivationLockManageable = $managementStatusData['IsActivationLockManageable'] ?? null;
                            $this->IsUserEnrollment = $managementStatusData['IsUserEnrollment'] ?? null;
                            $this->UserApprovedEnrollment = $managementStatusData['UserApprovedEnrollment'] ?? null;
                        } else {
                            // Handle the case when JSON decoding fails or expected keys are not found
                            $this->EnrolledViaDEP = null;
                            $this->IsActivationLockManageable = null;
                            $this->IsUserEnrollment = null;
                            $this->UserApprovedEnrollment = null;
                        }
                        
                        $now = time();
                        $this->client_last_updated = $now;

                        // Get current MunkiReport check-in timestamp from reportdata table
                        $sql = "SELECT timestamp as munkireport_checkin FROM reportdata WHERE serial_number = ? AND archive_status = 0 ORDER BY timestamp DESC";
                        $result = $this->query($sql, [$serial]);
                        $new_timestamp = $result ? $result[0]->munkireport_checkin : null;

                        // Only update if we don't have a timestamp or if the new one is newer
                        // This prevents manual Mosyle pulls from overwriting newer client check-in data
                        if (!$this->munkireport_checkin_timestamp || 
                            ($new_timestamp && $new_timestamp > $this->munkireport_checkin_timestamp)) {
                            $this->munkireport_checkin_timestamp = $new_timestamp;
                        }
                        
                        // Same 72-hour rule as refreshSyncFromDeviceList().
                        $this->sync_status = self::syncStatusFromClocks(
                            $this->last_beat,
                            $this->munkireport_checkin_timestamp
                        );
            }

            if (!$exists) {
                $this->in_mosyle = 0;
                // Clear server/API Mosyle fields so tab/listing don't show stale data.
                // Keep client-script fields (agent dates, appVer, school/location prefs).
                $this->clearServerMosyleFields();
            }

            // Local MySQL/MariaDB strict mode rejects '' for integer/date columns on INSERT.
            // Live often updates existing rows or runs with looser sql_mode, so this was rare there.
            $this->normalizeEmptyStringsForSave();
            $this->normalizeTinyIntFields();

            $this->save();

            return [
                'status' => 'success',
                'message' => $exists ? 'Mosyle data processed' : 'Serial not found in Mosyle data',
                'serial' => $serial,
                'org' => $data['org'],
                'source' => $source,
                'device_found' => $exists,
            ];
        }

        $this->saveClientReport($parsed_client);
        return [
            'status' => 'error',
            'message' => "Mosyle cache status is '$org_status'",
            'serial' => $serial,
            'org' => $data['org'],
            'source' => $source,
        ];
    }

    /**
     * Keep client-script fields when API matching cannot finish.
     * No-op when this run did not receive a plist.
     *
     * @param bool $parsed_client
     * @return void
     */
    private function saveClientReport($parsed_client)
    {
        if (!$parsed_client) {
            return;
        }
        $this->normalizeEmptyStringsForSave();
        $this->normalizeTinyIntFields();
        $this->save();
    }

    /**
     * Clear API/cache-sourced Mosyle columns when the device is not in Mosyle.
     * Leaves client-script fields (agent dates, appVer, school/location) intact.
     *
     * @return void
     */
    private function clearServerMosyleFields()
    {
        $this->registered_date = null;
        $this->last_beat = null;
        $this->date_info = null;
        $this->DeviceAttestationStatus = null;
        $this->date_checkin = null;
        $this->activation_bypass = null;
        $this->asset_tag = null;
        $this->deviceudid = null;
        $this->device_groups = null;
        $this->needosupdate = null;
        $this->OSUpdateStatus = null;
        $this->AvailableOSUpdates = null;
        $this->isActivationLockEnabled = null;
        $this->useremail = null;
        $this->date_last_push = null;
        $this->hasvpn = null;
        $this->vpn_status = null;
        $this->agent_status = null;
        $this->lostmode_status = null;
        $this->is_muted = null;
        $this->is_deleted = null;
        $this->device_name = null;
        $this->date_lastlogin = null;
        $this->date_profiles_info = null;
        $this->AutoSetupAdminAccounts = null;
        $this->mosyle_user = null;
        $this->mosyle_user_type = null;
        $this->mosyle_enrollment_type = null;
        $this->is_supervised = null;
        $this->open_direct_device_link = null;
        $this->EnrolledViaDEP = null;
        $this->IsActivationLockManageable = null;
        $this->IsUserEnrollment = null;
        $this->UserApprovedEnrollment = null;
        $this->sync_status = 'unknown';
        $this->client_last_updated = time();
    }

    /**
     * Copy HumanReadableName / Version from AvailableOSUpdates onto status items.
     *
     * @param mixed $status
     * @param mixed $available
     * @return mixed
     */
    private function enrichOsUpdateStatusNames($status, $available)
    {
        $decode = function ($value) {
            if (is_array($value)) {
                return $value;
            }
            if (is_string($value) && $value !== '') {
                $decoded = json_decode($value, true);
                return is_array($decoded) ? $decoded : null;
            }
            return null;
        };
        $statusArr = $decode($status);
        if (!is_array($statusArr) || !array_key_exists(0, $statusArr)) {
            return $status;
        }
        $availableArr = $decode($available);
        if (!is_array($availableArr)) {
            $availableArr = [];
        }
        $byKey = [];
        foreach ($availableArr as $update) {
            if (!is_array($update)) {
                continue;
            }
            $pk = $update['ProductKey'] ?? $update['productKey'] ?? '';
            if ($pk !== '') {
                $byKey[$pk] = $update;
            }
        }
        foreach ($statusArr as &$item) {
            if (!is_array($item)) {
                continue;
            }
            $pk = $item['ProductKey'] ?? $item['productKey'] ?? '';
            if ($pk === '') {
                continue;
            }
            if (isset($byKey[$pk])) {
                if (empty($item['HumanReadableName']) && !empty($byKey[$pk]['HumanReadableName'])) {
                    $item['HumanReadableName'] = $byKey[$pk]['HumanReadableName'];
                }
                if (empty($item['Version']) && !empty($byKey[$pk]['Version'])) {
                    $item['Version'] = $byKey[$pk]['Version'];
                }
                continue;
            }
            $fromKey = $this->nameFromProductKey($pk);
            if ($fromKey) {
                if (empty($item['HumanReadableName'])) {
                    $item['HumanReadableName'] = $fromKey['HumanReadableName'];
                }
                if (empty($item['Version'])) {
                    $item['Version'] = $fromKey['Version'];
                }
            }
        }
        unset($item);
        return $statusArr;
    }

    /**
     * Derive a display name from Apple ProductKey when AvailableOSUpdates has no match.
     * MSU_UPDATE_{build}_patch_{version}_{major|minor} → macOS [codename] {version}
     *
     * @param string $productKey
     * @return array{HumanReadableName: string, Version: string}|null
     */
    private function nameFromProductKey($productKey)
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
     * Persist API JSON fields as a JSON string; pass through plain strings.
     *
     * @param mixed $value
     * @return string|null
     */
    private function storeJsonOrString($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            return json_encode($value);
        }
        if (is_string($value)) {
            return $value;
        }
        return null;
    }

    /**
     * Store listing/tab group JSON as [{id, name}, ...]. Cache may use id strings
     * plus group_catalog after a compact org fetch.
     *
     * @param mixed $groups
     * @param array $catalog
     * @return string
     */
    private function encodeDeviceGroups($groups, $catalog)
    {
        if (!is_array($catalog)) {
            $catalog = [];
        }
        if (!is_array($groups)) {
            return (is_string($groups) && $groups !== '') ? $groups : '[]';
        }
        $out = [];
        foreach (array_values($groups) as $g) {
            if (is_array($g)) {
                $id = (string) ($g['id'] ?? '');
                $name = (string) ($g['name'] ?? '');
                if ($name === '' && $id !== '' && isset($catalog[$id])) {
                    $name = (string) $catalog[$id];
                }
                if ($id !== '' || $name !== '') {
                    $out[] = ['id' => $id, 'name' => $name];
                }
                continue;
            }
            $id = (string) $g;
            if ($id === '') {
                continue;
            }
            $out[] = ['id' => $id, 'name' => isset($catalog[$id]) ? (string) $catalog[$id] : ''];
        }
        $json = json_encode($out);
        return ($json === false) ? '[]' : $json;
    }

    /**
     * Turn '' into null before save so strict SQL mode accepts INSERT/UPDATE.
     *
     * @return void
     */
    private function normalizeEmptyStringsForSave()
    {
        foreach ($this->rs as $field => $val) {
            if ($val === '') {
                $this->$field = null;
            }
        }
    }

    /**
     * Coerce boolean/empty values to 0/1/null for tinyint columns before save.
     *
     * @return void
     */
    private function normalizeTinyIntFields()
    {
        $fields = [
            'in_mosyle',
            'is_supervised',
            'EnrolledViaDEP',
            'IsActivationLockManageable',
            'IsUserEnrollment',
            'UserApprovedEnrollment',
            'device_is_invalid',
            'location_enabled',
            'user_approval_dismissed',
            'isActivationLockEnabled',
            'hasvpn',
            'is_muted',
            'is_deleted',
        ];

        foreach ($fields as $field) {
            if (!array_key_exists($field, $this->rs)) {
                continue;
            }
            $val = $this->rs[$field];
            if ($val === null || $val === '') {
                $this->$field = null;
                continue;
            }
            if (is_bool($val)) {
                $this->$field = $val ? 1 : 0;
                continue;
            }
            if (is_numeric($val)) {
                $this->$field = (int) $val;
                continue;
            }
            if (is_string($val)) {
                $lower = strtolower(trim($val));
                if ($lower === 'true' || $lower === 'yes') {
                    $this->$field = 1;
                } elseif ($lower === 'false' || $lower === 'no') {
                    $this->$field = 0;
                } else {
                    $this->$field = null;
                }
            } else {
                $this->$field = null;
            }
        }
    }

    /**
     * Out of sync when Mosyle last beat and the MunkiReport check-in differ by more than 72 hours.
     * Missing either clock is unknown.
     *
     * @param mixed $lastBeat
     * @param mixed $munkireportCheckin
     * @return string in_sync|out_of_sync|unknown
     */
    public static function syncStatusFromClocks($lastBeat, $munkireportCheckin)
    {
        $threshold = 259200;
        if ($lastBeat === null || $lastBeat === '' || $munkireportCheckin === null || $munkireportCheckin === '') {
            return 'unknown';
        }
        if (!is_numeric($lastBeat) || !is_numeric($munkireportCheckin)) {
            return 'unknown';
        }
        $beat = (int) $lastBeat;
        $checkin = (int) $munkireportCheckin;
        if ($beat > 0 && $checkin > 0) {
            if (abs($beat - $checkin) > $threshold) {
                return 'out_of_sync';
            }
            return 'in_sync';
        }
        return 'unknown';
    }

    /**
     * Scalar plist text, trimmed to the column width. Arrays and objects become null.
     *
     * @param mixed $value
     * @param int $max
     * @return string|null
     */
    private function plistString($value, $max)
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max);
        }
        return substr($value, 0, $max);
    }

    /**
     * Scalar plist number. Non-numeric values become null (PHP 8 rejects abs() on those).
     *
     * @param mixed $value
     * @return int|null
     */
    private function plistInt($value)
    {
        if (!is_scalar($value) || $value === '' || !is_numeric($value)) {
            return null;
        }
        return (int) $value;
    }

    /**
     * After a device-list save, copy date_last_beat onto existing in-Mosyle rows and
     * recompute sync_status against the live reportdata check-in.
     * Skips rows with in_mosyle != 1 so a cleared Mac does not pick up a beat.
     * Does not insert rows and does not change any other column.
     *
     * @param array $devices slimmed device list just written to cache
     * @return void
     */
    public function refreshSyncFromDeviceList(array $devices)
    {
        $beats = [];
        $serials = [];
        foreach ($devices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $serial = trim((string) ($device['serial_number'] ?? ''));
            $norm = strtoupper($serial);
            if ($norm === '' || !array_key_exists('date_last_beat', $device)) {
                continue;
            }
            $rawBeat = $device['date_last_beat'];
            if ($rawBeat === null || $rawBeat === '' || !is_numeric($rawBeat)) {
                continue;
            }
            $beat = (int) $rawBeat;
            if ($beat <= 0) {
                continue;
            }
            $beats[$norm] = $beat;
            $serials[$norm] = $norm;
        }
        if ($beats === []) {
            return;
        }

        $connection = \Model::getConnectionResolver()->connection();
        foreach (array_chunk($serials, 200, true) as $chunk) {
            $lookup = array_values($chunk);
            $rows = $connection->table('mosyle')
                ->select('id', 'serial_number', 'last_beat', 'munkireport_checkin_timestamp', 'sync_status')
                ->where('in_mosyle', 1)
                ->whereIn('serial_number', $lookup)
                ->get();
            if ($rows->isEmpty()) {
                continue;
            }

            $pending = [];
            $liveCheckin = [];
            $reports = Reportdata_model::select('serial_number', 'timestamp')
                ->where('archive_status', 0)
                ->whereIn('serial_number', $lookup)
                ->get();
            foreach ($reports as $report) {
                $reportNorm = strtoupper(trim((string) $report->serial_number));
                if ($reportNorm === '' || !is_numeric($report->timestamp)) {
                    continue;
                }
                $timestamp = (int) $report->timestamp;
                if ($timestamp <= 0) {
                    continue;
                }
                if (!isset($liveCheckin[$reportNorm]) || $timestamp > $liveCheckin[$reportNorm]) {
                    $liveCheckin[$reportNorm] = $timestamp;
                }
            }

            foreach ($rows as $row) {
                $rowNorm = strtoupper(trim((string) $row->serial_number));
                if ($rowNorm === '' || !isset($beats[$rowNorm])) {
                    continue;
                }
                $newBeat = $beats[$rowNorm];
                $storedCheckin = is_numeric($row->munkireport_checkin_timestamp)
                    ? (int) $row->munkireport_checkin_timestamp
                    : 0;
                $checkin = $storedCheckin;
                if (isset($liveCheckin[$rowNorm]) && $liveCheckin[$rowNorm] > $checkin) {
                    $checkin = $liveCheckin[$rowNorm];
                }

                $update = [];
                if ((int) $row->last_beat !== $newBeat) {
                    $update['last_beat'] = $newBeat;
                }
                if ($checkin > 0 && $checkin !== $storedCheckin) {
                    $update['munkireport_checkin_timestamp'] = $checkin;
                }
                $status = self::syncStatusFromClocks($newBeat, $checkin);
                if ((string) $row->sync_status !== $status) {
                    $update['sync_status'] = $status;
                }
                if ($update === []) {
                    continue;
                }
                $pending[] = ['id' => (int) $row->id, 'update' => $update];
            }

            if ($pending === []) {
                continue;
            }
            $connection->transaction(function () use ($connection, $pending) {
                foreach ($pending as $item) {
                    $connection->table('mosyle')->where('id', $item['id'])->update($item['update']);
                }
            });
        }
    }

}