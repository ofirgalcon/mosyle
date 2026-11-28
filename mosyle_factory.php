<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Mosyle_model::class, function (Faker\Generator $faker) {
    $groups = [
        ['id' => (string) $faker->numberBetween(1, 99), 'name' => 'All Macs'],
        ['id' => (string) $faker->numberBetween(100, 199), 'name' => $faker->randomElement(['Staff', 'Labs', 'Loaners'])],
    ];

    // Recent unix epochs only — bare unixTime() spans back to 1970 ("32 years ago").
    $recent = function ($from, $to = 'now') use ($faker) {
        return (int) $faker->dateTimeBetween($from, $to)->format('U');
    };
    $optionalRecent = function ($weight, $from, $to = 'now') use ($faker, $recent) {
        return $faker->boolean((int) round($weight * 100)) ? $recent($from, $to) : null;
    };

    $registered = $recent('-18 months', '-30 days');
    $lastBeat = $recent('-3 days');
    $lastCheckin = $recent('-2 days');
    $lastLogin = $optionalRecent(0.85, '-14 days');
    $lastInfo = $optionalRecent(0.8, '-7 days');
    $lastPush = $recent('-5 days');
    $lastRemote = $optionalRecent(0.6, '-30 days');
    $cmdAttempt = $optionalRecent(0.55, '-21 days');
    $cmdAckAttempt = $optionalRecent(0.45, '-21 days');
    $cmdAckSuccess = ($cmdAckAttempt && $faker->boolean(80))
        ? $cmdAckAttempt + $faker->numberBetween(5, 3600)
        : null;
    $cmdResultsAttempt = $optionalRecent(0.45, '-21 days');
    $cmdResultsSuccess = ($cmdResultsAttempt && $faker->boolean(80))
        ? $cmdResultsAttempt + $faker->numberBetween(5, 3600)
        : null;
    $cmdSuccess = $optionalRecent(0.5, '-21 days');
    $deviceInfoAttempt = $optionalRecent(0.65, '-14 days');
    $deviceInfoSuccess = ($deviceInfoAttempt && $faker->boolean(85))
        ? $deviceInfoAttempt + $faker->numberBetween(5, 1800)
        : $optionalRecent(0.5, '-14 days');
    $profilesInfo = $optionalRecent(0.8, '-14 days');
    $clientUpdated = $optionalRecent(0.8, '-7 days');
    $tokenDate = $optionalRecent(0.55, '-60 days');
    $mrCheckin = $recent('-2 days');

    return [
        'in_mosyle' => $faker->boolean(90) ? '1' : '0',
        'registered_date' => $registered,
        'last_beat' => $lastBeat,
        'mosyle_user' => $faker->randomElement(['demo', 'labadmin', 'office']),
        'mosyle_user_type' => $faker->randomElement(['ADMIN', 'ENDUSER', 'GROUP_ADMIN']),
        'mosyle_enrollment_type' => $faker->randomElement(['GENERAL', 'DEP']),
        'is_supervised' => $faker->boolean(80) ? '1' : '0',
        'open_direct_device_link' => FakerDataStore::demoUrl(),
        'date_info' => $lastInfo ?: $recent('-7 days'),
        'activation_bypass' => strtoupper($faker->bothify('?????-?????-?????-?????-?????')),
        'AutoSetupAdminAccounts' => $faker->randomElement(['labadmin', 'mdmadmin', 'demo']),
        'asset_tag' => $faker->bothify('AST-####'),
        'EnrolledViaDEP' => $faker->boolean(70) ? '1' : '0',
        'IsActivationLockManageable' => $faker->boolean(60) ? '1' : '0',
        'IsUserEnrollment' => $faker->boolean(10) ? '1' : '0',
        'UserApprovedEnrollment' => $faker->boolean(80) ? '1' : '0',
        'DeviceAttestationStatus' => $faker->randomElement(['success', 'failure', 'unknown']),
        'date_checkin' => $lastCheckin,
        'client_last_updated' => $clientUpdated,
        'appVer' => $faker->optional(0.5)->numerify('#.#.#'),
        'mdm_agent_ver' => $faker->optional(0.5)->numerify('#.#.#'),
        'security_app_ver' => $faker->optional(0.3)->numerify('#.#.#'),
        'av_app_ver' => $faker->optional(0.2)->numerify('#.#.#'),
        'mdm_agent_app_ver' => $faker->optional(0.5)->numerify('#.#.#'),
        'device_info_last_sync' => $lastInfo,
        'device_info_sync_count' => $faker->numberBetween(0, 50),
        'DeviceInfoAttemptDate' => $deviceInfoAttempt,
        'DeviceInfoSuccessDate' => $deviceInfoSuccess,
        'LastDeviceTokenDate' => $tokenDate,
        'LastRemoteNotificationDate' => $lastRemote,
        'MacCommandsAttemptDate' => $cmdAttempt,
        'MacCommandsReplyAckAttemptDate' => $cmdAckAttempt,
        'MacCommandsReplyAckSuccessDate' => $cmdAckSuccess,
        'MacCommandsReplyResultsAttemptDate' => $cmdResultsAttempt,
        'MacCommandsReplyResultsSuccessDate' => $cmdResultsSuccess,
        'MacCommandsSuccessDate' => $cmdSuccess,
        'device_is_invalid' => $faker->boolean(5) ? '1' : '0',
        'school_name' => $faker->optional(0.2)->randomElement(['Example Academy', 'Demo School', 'Sample College']),
        'location_enabled' => $faker->boolean(40) ? '1' : '0',
        'user_approval_dismissed' => $faker->boolean(10) ? '1' : '0',
        'deviceudid' => strtoupper($faker->uuid),
        'device_groups' => json_encode($groups),
        'needosupdate' => $faker->optional(0.3)->numerify('#.#.#'),
        'OSUpdateStatus' => json_encode([['Status' => 'Idle', 'ProductKey' => 'macOSUpdate', 'IsDownloaded' => false, 'DownloadPercentComplete' => 0]]),
        'AvailableOSUpdates' => json_encode([['HumanReadableName' => 'macOS 15.1', 'Version' => '15.1', 'IsCritical' => false]]),
        'isActivationLockEnabled' => $faker->boolean(40) ? '1' : '0',
        'useremail' => $faker->randomElement(['demo@example.invalid', 'labadmin@example.invalid', 'office@example.invalid']),
        'date_last_push' => $lastPush,
        'hasvpn' => $faker->boolean(20) ? '1' : '0',
        'vpn_status' => $faker->optional(0.2)->randomElement(['Connected', 'Disconnected', 'Connecting']),
        'agent_status' => $faker->randomElement(['IN', 'DISABLED']),
        'lostmode_status' => $faker->randomElement(['DISABLED', 'ENABLED']),
        'is_muted' => $faker->boolean(5) ? '1' : '0',
        'is_deleted' => $faker->boolean(2) ? '1' : '0',
        'device_name' => $faker->optional(0.7)->randomElement(['Demo-Mac-01', 'Demo-Mac-12', 'Lab-Mac-03', 'Office-Mac-07']),
        'date_lastlogin' => $lastLogin,
        'date_profiles_info' => $profilesInfo,
        'sync_status' => $faker->randomElement(['in_sync', 'out_of_sync', 'unknown']),
        'munkireport_checkin_timestamp' => $mrCheckin,
    ];
});
