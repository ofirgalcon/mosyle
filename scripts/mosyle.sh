#!/bin/sh

# Script to collect data
# and put the data into outputfile

#exit

CWD=$(dirname "$0")
CACHEDIR="$CWD/cache/"
OUTPUT_FILE="${CACHEDIR}mosyle.plist"

# Drop the previous plist so keys we no longer write cannot linger.
# defaults delete, not rm: cfprefsd can restore a deleted file from its cache.
defaults delete "$OUTPUT_FILE" 2>/dev/null || true

# Current Mosyle Business / MDM agent uses the daemon prefs domain.
# Older agents used manager.mdm — keep that as a fallback.
MOSYLE_DAEMON_PLIST="/var/root/Library/Preferences/com.mosyle.macos.mdm.daemon.plist"
MOSYLE_MANAGER_PLIST="/var/root/Library/Preferences/com.mosyle.macos.manager.mdm.plist"

if defaults read "$MOSYLE_DAEMON_PLIST" >/dev/null 2>&1; then
    MOSYLE_PLIST="$MOSYLE_DAEMON_PLIST"
else
    MOSYLE_PLIST="$MOSYLE_MANAGER_PLIST"
fi

# Read a key from the active Mosyle prefs, then the other domain if empty.
mosyle_defaults_read() {
    _key="$1"
    _val=$(defaults read "$MOSYLE_PLIST" "$_key" 2>/dev/null) || true
    if [ -z "$_val" ] && [ "$MOSYLE_PLIST" != "$MOSYLE_DAEMON_PLIST" ]; then
        _val=$(defaults read "$MOSYLE_DAEMON_PLIST" "$_key" 2>/dev/null) || true
    fi
    if [ -z "$_val" ] && [ "$MOSYLE_PLIST" != "$MOSYLE_MANAGER_PLIST" ]; then
        _val=$(defaults read "$MOSYLE_MANAGER_PLIST" "$_key" 2>/dev/null) || true
    fi
    printf '%s' "$_val"
}

# Unix time from a plist value that may be a number or an NSDate string.
# Prints nothing and returns 1 when the key is missing or not a usable time.
mosyle_plist_unix() {
    _raw=$(mosyle_defaults_read "$1")
    [ -n "$_raw" ] || return 1
    case "$_raw" in
        *[!0-9.]*)
            date -j -f "%Y-%m-%d %H:%M:%S %z" "$_raw" "+%s" 2>/dev/null || return 1
            ;;
        *)
            printf "%.0f\n" "$_raw"
            ;;
    esac
}

# Write an integer only when the value is numeric. A missing key is omitted
# so the server stores null instead of 0. Agent version and device-info sync
# are the exception: the server leaves those columns unchanged when the key
# is absent, so an older script does not clear them.
mosyle_write_int() {
    _key="$1"
    _val=$(printf '%s' "$2" | tr -d '[:space:]')
    case "$_val" in
        ''|*[!0-9-]*) return 0 ;;
    esac
    defaults write "$OUTPUT_FILE" "$_key" -int "$_val"
}

mosyle_write_unix() {
    _key="$1"
    _val=$(mosyle_plist_unix "$_key" || true)
    mosyle_write_int "$_key" "$_val"
}

# DeviceInfoAttemptDate and DeviceInfoSuccessDate are still collected so older
# servers keep receiving them. The client tab no longer shows those two.
mosyle_write_unix DeviceInfoAttemptDate
mosyle_write_unix DeviceInfoSuccessDate
mosyle_write_unix LastDeviceTokenDate
mosyle_write_unix LastRemoteNotificationDate
mosyle_write_unix MacCommandsAttemptDate
mosyle_write_unix MacCommandsReplyAckAttemptDate
mosyle_write_unix MacCommandsReplyAckSuccessDate
mosyle_write_unix MacCommandsReplyResultsAttemptDate
mosyle_write_unix MacCommandsReplyResultsSuccessDate
mosyle_write_unix MacCommandsSuccessDate
deviceInfoLastSync=$(mosyle_plist_unix "com.mosyle.macos.mdm.di.deviceInformation.lastSyncDate" || true)
deviceInfoSyncCount=$(mosyle_defaults_read "com.mosyle.macos.mdm.di.deviceInformation.syncCounter")

# Prefixed keys differ between daemon and older manager.mdm domains.
deviceIsInvalid=$(mosyle_defaults_read "com.mosyle.macos.mdm.daemon.device.isInvalid")
[ -n "$deviceIsInvalid" ] || deviceIsInvalid=$(mosyle_defaults_read "com.mosyle.macos.manager.mdm.device.isInvalid")

schoolName=$(mosyle_defaults_read "com.mosyle.macos.mdm.daemon.school.schoolName")
[ -n "$schoolName" ] || schoolName=$(mosyle_defaults_read "com.mosyle.macos.manager.mdm.school.schoolName")

locationEnabled=$(mosyle_defaults_read "location.enabled")
userApprovalDismissed=$(mosyle_defaults_read "user-approval-dismissed")

# Get Self Service app
if [ -f "/Applications/Self-Service.app/Contents/Info.plist" ]; then
    appVer=$(defaults read /Applications/Self-Service.app/Contents/Info.plist CFBundleShortVersionString 2>/dev/null || true)
    if [ -n "$appVer" ]; then
        defaults write "$OUTPUT_FILE" appVer -string "$appVer"
    fi
fi

MDM_AGENT_INFO="/Library/Application Support/Mosyle/MosyleMDM.app/Contents/Info.plist"
if [ -f "$MDM_AGENT_INFO" ]; then
    mdmAgentVer=$(defaults read "$MDM_AGENT_INFO" CFBundleShortVersionString 2>/dev/null || true)
    if [ -n "$mdmAgentVer" ]; then
        defaults write "$OUTPUT_FILE" mdm_agent_ver -string "$mdmAgentVer"
    fi
fi

# Extra Mosyle app versions (omit key when the bundle is missing so older
# clients / absent apps do not wipe a stored value on the server).
mosyle_write_app_ver() {
    _key="$1"
    _info="$2"
    if [ -f "$_info" ]; then
        _ver=$(defaults read "$_info" CFBundleShortVersionString 2>/dev/null || true)
        if [ -n "$_ver" ]; then
            defaults write "$OUTPUT_FILE" "$_key" -string "$_ver"
        fi
    fi
}

mosyle_write_app_ver security_app_ver "/Applications/MosyleSecurity.app/Contents/Info.plist"
mosyle_write_app_ver av_app_ver "/Library/Application Support/Mosyle/MosyleAV.app/Contents/Info.plist"
mosyle_write_app_ver mdm_agent_app_ver "/Library/Application Support/Mosyle/Mosyle MDM Agent.app/Contents/Info.plist"

if [ -n "$deviceInfoLastSync" ]; then
    defaults write "$OUTPUT_FILE" device_info_last_sync -int "$deviceInfoLastSync"
fi
if [ -n "$deviceInfoSyncCount" ]; then
    mosyle_write_int device_info_sync_count "$(printf "%.0f\n" "$deviceInfoSyncCount" 2>/dev/null || true)"
fi
mosyle_write_int device_is_invalid "$deviceIsInvalid"
if [ -n "$schoolName" ]; then
    defaults write "$OUTPUT_FILE" school_name -string "$schoolName"
fi
mosyle_write_int location_enabled "$locationEnabled"
mosyle_write_int user_approval_dismissed "$userApprovalDismissed"
defaults write "$OUTPUT_FILE" last_touch -int "$(date +%s)"
