<div id="mosyle-tab"></div>
<div id="lister" style="font-size: large; float: right;">
    <a href="/show/listing/mosyle/mosyle" data-toggle="tooltip" data-placement="bottom" title="List">
        <i class="btn btn-default tab-btn fa fa-list-alt"></i>
    </a>
</div>
<div id="report_btn" style="font-size: large; float: right;">
    <a href="/show/report/mosyle/mosyle" data-toggle="tooltip" data-placement="bottom" title="Report">
        <i class="btn btn-default tab-btn fa fa-bar-chart-o"></i>
    </a>
</div>
<h2 class="mosyle-tab-header">
    <?php
$mosyle_mask = '/local/mosyle_logo_sq.svg';
$mosyle_svg = (defined('PUBLIC_ROOT') ? PUBLIC_ROOT : '') . ltrim($mosyle_mask, '/');
if (function_exists('module_icon_html') && $mosyle_svg !== '' && is_readable($mosyle_svg)) {
    echo module_icon_html('mr-mosyle-icon', $mosyle_mask) . ' ';
}
?>
    <span data-i18n="mosyle.title"></span>
    <a id="mosyle-recheck" data-toggle="tooltip" data-placement="bottom" data-i18n="[title]mosyle.tab.client_update_warning;mosyle.tab.client_update" title="Calls Mosyle for this Mac only. Wait 60 seconds between live pulls." class="btn btn-default btn-xs" href="#"></a>
    <span id="mosyle_view_in"></span>
    <span id="mosyle-recheck-status" class="text-muted"></span>
    <span id="mosyle_last_updated"></span>
</h2>
<div style="clear: both"></div>

<div id="mosyle-msg" data-i18n="listing.loading" class="col-lg-12 text-center"></div>

<div id="mosyle-tab-content" style="max-width: 1100px;">
    <style>
        /* Keep icon, title, buttons, and status on one vertical center line */
        h2.mosyle-tab-header {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px 10px;
            line-height: 1.2;
        }
        h2.mosyle-tab-header > .mr-module-icon {
            flex-shrink: 0;
            vertical-align: middle;
        }
        h2.mosyle-tab-header > .btn,
        h2.mosyle-tab-header #mosyle_view_in > .btn {
            display: inline-flex;
            align-items: center;
            height: 22px;
            line-height: 20px;
            padding: 1px 8px;
            margin: 0;
        }
        h2.mosyle-tab-header #mosyle_view_in {
            display: inline-flex;
            align-items: center;
        }
        h2.mosyle-tab-header #mosyle_view_in .mr-module-icon {
            width: 14px;
            height: 14px;
            margin-right: 4px;
        }
        h2.mosyle-tab-header #mosyle-recheck-status,
        h2.mosyle-tab-header #mosyle_last_updated {
            font-size: 10px;
            line-height: 1.2;
            margin: 0;
        }
        h2.mosyle-tab-header #mosyle_last_updated {
            color: #bbb;
        }
        #mosyle-tab-content .nav-tabs > li > a {
            cursor: pointer;
            user-select: none;
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
        }
        .clipboard_icon {
            transition: all 0.3s ease;
            display: inline-block;
            position: relative;
            font-size: 1em;
        }
        .clipboard_icon.animate {
            filter: invert(100%);
            transform: translate(1px, 1px);
        }
        #mosyle-tab-content .table {
            table-layout: fixed;
            width: 100%;
            margin-bottom: 16px;
        }
        #mosyle-tab-content col.mosyle-label-col {
            width: 38%;
        }
        #mosyle-tab-content table > tbody > tr > th {
            overflow-wrap: break-word;
        }
        #mosyle-tab-content table > tbody > tr > td {
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        #mosyle-tab-content .mosyle-col > h4 {
            margin-top: 14px;
            margin-bottom: 6px;
        }
        #mosyle-tab-content .mosyle-col > h4:first-child,
        #mosyle-tab-content .mosyle-col > .mosyle-section-block:first-child > h4 {
            margin-top: 4px;
        }
        #mosyle-tab-content .tab-content {
            margin-top: 15px;
        }
    </style>
    <ul class="nav nav-tabs">
        <li class="active">
            <a data-toggle="tab" data-target="#mosyle-server-subtab"><i class="fa fa-cloud"></i> <span data-i18n="mosyle.tab.section_server"></span></a>
        </li>
        <li>
            <a data-toggle="tab" data-target="#mosyle-client-subtab"><i class="fa fa-laptop"></i> <span data-i18n="mosyle.tab.section_client"></span></a>
        </li>
    </ul>
    <div id="mosyle-view" class="tab-content hide">
        <div id="mosyle-server-subtab" class="tab-pane fade in active">
            <div class="row">
                <div class="col-md-6 mosyle-col">
                    <h4><i class="fa fa-id-card"></i> <span data-i18n="mosyle.tab.section_identity"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.in_mosyle"></th>
                                <td><span id="mosyle_in_mosyle"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="serial"></th>
                                <td><span id="mosyle_serial"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.device_name"></th>
                                <td><span id="mosyle_device_name"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.deviceudid"></th>
                                <td><span id="mosyle_deviceudid"></span></td>
                            </tr>
                            <tr id="mosyle_asset_tag_row">
                                <th data-i18n="mosyle.column.asset_tag"></th>
                                <td><span id="mosyle_asset_tag"></span></td>
                            </tr>
                            <tr>
                                <th data-toggle="tooltip" data-placement="top" data-container="body" data-i18n="[title]mosyle.tooltips.device_groups;mosyle.column.device_groups"></th>
                                <td><span id="mosyle_device_groups"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><i class="fa fa-user"></i> <span data-i18n="mosyle.tab.section_user"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.mosyle_user"></th>
                                <td><span id="mosyle_mosyle_user"></span></td>
                            </tr>
                            <tr id="mosyle_useremail_row">
                                <th data-i18n="mosyle.column.useremail"></th>
                                <td><span id="mosyle_useremail"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.mosyle_user_type"></th>
                                <td><span id="mosyle_mosyle_user_type"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.date_lastlogin"></th>
                                <td><span id="mosyle_date_lastlogin"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><i class="fa fa-heartbeat"></i> <span data-i18n="mosyle.tab.section_dates"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.sync_status"></th>
                                <td><span id="mosyle_sync_status"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.last_beat"></th>
                                <td><span id="mosyle_last_beat"></span></td>
                            </tr>
                            <!-- <tr>
                                <th data-i18n="mosyle.column.date_checkin"></th>
                                <td><span id="mosyle_date_checkin"></span></td>
                            </tr> -->
                            <tr>
                                <th data-i18n="mosyle.column.date_info"></th>
                                <td><span id="mosyle_date_info"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.date_profiles_info"></th>
                                <td><span id="mosyle_date_profiles_info"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.munkireport_checkin_timestamp" class="text-primary"></th>
                                <td><span id="mosyle_munkireport_checkin_timestamp" class="text-primary"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.registered_date"></th>
                                <td><span id="mosyle_registered_date"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><i class="fa fa-shield"></i> <span data-i18n="mosyle.tab.section_vpn"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.hasvpn"></th>
                                <td><span id="mosyle_hasvpn"></span></td>
                            </tr>
                            <tr id="mosyle_vpn_status_row">
                                <th data-i18n="mosyle.column.vpn_status"></th>
                                <td><span id="mosyle_vpn_status"></span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="col-md-6 mosyle-col">
                    <h4><i class="fa fa-sitemap"></i> <span data-i18n="mosyle.tab.section_enrollment"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.mosyle_enrollment_type"></th>
                                <td><span id="mosyle_mosyle_enrollment_type"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.agent_status"></th>
                                <td><span id="mosyle_agent_status"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.is_supervised"></th>
                                <td><span id="mosyle_is_supervised"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.EnrolledViaDEP"></th>
                                <td><span id="mosyle_EnrolledViaDEP"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.IsUserEnrollment"></th>
                                <td><span id="mosyle_IsUserEnrollment"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.UserApprovedEnrollment"></th>
                                <td><span id="mosyle_UserApprovedEnrollment"></span></td>
                            </tr>
                            <tr id="mosyle_AutoSetupAdminAccounts_row">
                                <th data-i18n="mosyle.column.AutoSetupAdminAccounts"></th>
                                <td><span id="mosyle_AutoSetupAdminAccounts"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><i class="fa fa-shield-halved"></i> <span data-i18n="mosyle.tab.section_security"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.DeviceAttestationStatus"></th>
                                <td><span id="mosyle_DeviceAttestationStatus"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.lostmode_status"></th>
                                <td><span id="mosyle_lostmode_status"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.is_muted"></th>
                                <td><span id="mosyle_is_muted"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.is_deleted"></th>
                                <td><span id="mosyle_is_deleted"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><i class="fa fa-lock"></i> <span data-i18n="mosyle.tab.section_activation_lock"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.isActivationLockEnabled"></th>
                                <td><span id="mosyle_isActivationLockEnabled"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.IsActivationLockManageable"></th>
                                <td><span id="mosyle_IsActivationLockManageable"></span></td>
                            </tr>
                            <tr id="mosyle_activation_bypass_row">
                                <th data-i18n="mosyle.column.activation_bypass"></th>
                                <td><span id="mosyle_activation_bypass"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><i class="fa fa-download"></i> <span data-i18n="mosyle.tab.section_os_updates"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr>
                                <th data-i18n="mosyle.column.needosupdate"></th>
                                <td><span id="mosyle_needosupdate"></span></td>
                            </tr>
                            <tr id="mosyle_AvailableOSUpdates_row">
                                <th data-i18n="mosyle.column.AvailableOSUpdates"></th>
                                <td><span id="mosyle_AvailableOSUpdates"></span></td>
                            </tr>
                            <tr id="mosyle_OSUpdateStatus_row">
                                <th data-i18n="mosyle.column.OSUpdateStatus"></th>
                                <td><span id="mosyle_OSUpdateStatus"></span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div id="mosyle-client-subtab" class="tab-pane fade">
            <div class="row">
                <div class="col-md-6 mosyle-col">
                    <h4><i class="fa fa-toggle-on"></i> <span data-i18n="mosyle.tab.section_client_status"></span></h4>
                    <table class="table table-striped table-condensed">
                        <colgroup>
                            <col class="mosyle-label-col">
                            <col>
                        </colgroup>
                        <tbody>
                            <tr id="mosyle_school_name_row">
                                <th data-i18n="mosyle.column.school_name">School Name</th>
                                <td><span id="mosyle_school_name"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.device_is_invalid">Device Invalid</th>
                                <td><span id="mosyle_device_is_invalid"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.location_enabled">Location Enabled</th>
                                <td><span id="mosyle_location_enabled"></span></td>
                            </tr>
                            <tr>
                                <th data-i18n="mosyle.column.user_approval_dismissed">User Approval Dismissed</th>
                                <td><span id="mosyle_user_approval_dismissed"></span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div id="mosyle_client_apps_section" class="mosyle-section-block hide">
                        <h4><i class="fa fa-cubes"></i> <span data-i18n="mosyle.tab.section_client_apps"></span></h4>
                        <table class="table table-striped table-condensed">
                            <colgroup>
                                <col class="mosyle-label-col">
                                <col>
                            </colgroup>
                            <tbody>
                                <tr id="mdm_agent_ver_row" class="hide">
                                    <th data-i18n="mosyle.column.mdm_agent_ver"></th>
                                    <td><span id="mosyle_mdm_agent_ver"></span></td>
                                </tr>
                                <tr id="mdm_agent_app_ver_row" class="hide">
                                    <th data-i18n="mosyle.column.mdm_agent_app_ver"></th>
                                    <td><span id="mosyle_mdm_agent_app_ver"></span></td>
                                </tr>
                                <tr id="appVer_row" class="hide">
                                    <th data-i18n="mosyle.column.appVer"></th>
                                    <td><span id="mosyle_appVer"></span></td>
                                </tr>
                                <tr id="security_app_ver_row" class="hide">
                                    <th data-i18n="mosyle.column.security_app_ver"></th>
                                    <td><span id="mosyle_security_app_ver"></span></td>
                                </tr>
                                <tr id="av_app_ver_row" class="hide">
                                    <th data-i18n="mosyle.column.av_app_ver"></th>
                                    <td><span id="mosyle_av_app_ver"></span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="col-md-6 mosyle-col">
                    <div id="mosyle_client_dates_section" class="mosyle-section-block hide">
                        <h4><i class="fa fa-calendar"></i> <span data-i18n="mosyle.tab.section_client_dates"></span></h4>
                        <table class="table table-striped table-condensed">
                            <colgroup>
                                <col class="mosyle-label-col">
                                <col>
                            </colgroup>
                            <tbody>
                                <tr id="LastDeviceTokenDate_row" class="hide">
                                    <th data-i18n="mosyle.column.LastDeviceTokenDate"></th>
                                    <td><span id="mosyle_LastDeviceTokenDate"></span></td>
                                </tr>
                                <tr id="LastRemoteNotificationDate_row" class="hide">
                                    <th data-i18n="mosyle.column.LastRemoteNotificationDate"></th>
                                    <td><span id="mosyle_LastRemoteNotificationDate"></span></td>
                                </tr>
                                <tr id="MacCommandsAttemptDate_row" class="hide">
                                    <th data-i18n="mosyle.column.MacCommandsAttemptDate"></th>
                                    <td><span id="mosyle_MacCommandsAttemptDate"></span></td>
                                </tr>
                                <tr id="MacCommandsReplyAckAttemptDate_row" class="hide">
                                    <th data-i18n="mosyle.column.MacCommandsReplyAckAttemptDate"></th>
                                    <td><span id="mosyle_MacCommandsReplyAckAttemptDate"></span></td>
                                </tr>
                                <tr id="MacCommandsReplyAckSuccessDate_row" class="hide">
                                    <th data-i18n="mosyle.column.MacCommandsReplyAckSuccessDate"></th>
                                    <td><span id="mosyle_MacCommandsReplyAckSuccessDate"></span></td>
                                </tr>
                                <tr id="MacCommandsReplyResultsAttemptDate_row" class="hide">
                                    <th data-i18n="mosyle.column.MacCommandsReplyResultsAttemptDate"></th>
                                    <td><span id="mosyle_MacCommandsReplyResultsAttemptDate"></span></td>
                                </tr>
                                <tr id="MacCommandsReplyResultsSuccessDate_row" class="hide">
                                    <th data-i18n="mosyle.column.MacCommandsReplyResultsSuccessDate"></th>
                                    <td><span id="mosyle_MacCommandsReplyResultsSuccessDate"></span></td>
                                </tr>
                                <tr id="MacCommandsSuccessDate_row" class="hide">
                                    <th data-i18n="mosyle.column.MacCommandsSuccessDate"></th>
                                    <td><span id="mosyle_MacCommandsSuccessDate"></span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?=url('module/mosyle/exclude_groups_js')?>"></script>
<script src="<?=url('module/mosyle/js/mosyle')?>"></script>
<script>
$(document).on('appReady', function(){
    // Keep client detail hash on Mosyle when switching sub-tabs
    $('#mosyle-tab-content .nav-tabs a').on('click', function (e) {
        e.preventDefault();
        $(this).tab('show');
        history.pushState(null, null, '#tab_mosyle-tab');
    });

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    // Same Bootstrap tooltip options as mosyle_admin.php.
    function mosyleInitTabTooltips($root) {
        if (!$root || !$root.length) {
            return;
        }
        $root.find('[title]').addBack('[title]').each(function () {
            var $el = $(this);
            if ($el.data('bs.tooltip')) {
                $el.tooltip('destroy');
            }
            $el.attr('data-toggle', 'tooltip').tooltip({
                container: 'body',
                trigger: 'hover',
                placement: $el.attr('data-placement') || 'top'
            });
            // Tip show/hide on tiny chips can steal hover; hide immediately on click.
            if ($el.is('a')) {
                $el.off('click.mosyleTooltip').on('click.mosyleTooltip', function () {
                    $(this).tooltip('hide');
                });
            }
        });
    }

    function mosyleBindRecheckTooltip() {
        var $btn = $('#mosyle-recheck');
        if ($btn.data('bs.tooltip')) {
            $btn.tooltip('destroy');
        }
        $btn
            .attr('title', i18n.t('mosyle.tab.client_update_warning'))
            .tooltip({
                container: 'body',
                trigger: 'hover',
                placement: 'bottom'
            })
            .off('click.mosyleTooltip')
            .on('click.mosyleTooltip', function () {
                $(this).tooltip('hide');
            });
    }

    function sanitizeExternalUrl(url) {
        if (!url) {
            return '';
        }

        try {
            var parsed = new URL(String(url), window.location.origin);
            if (parsed.protocol === 'https:' || parsed.protocol === 'http:') {
                return parsed.href;
            }
        } catch (err) {}

        return '';
    }

    function loadMosyleData() {
        $.getJSON(appUrl + '/module/mosyle/get_data/' + serialNumber, function(data){
        if (!data) {
            $('#mosyle-msg').text(i18n.t('no_data'));
            $('#mosyle-cnt')
                .text(i18n.t('no'))
                .removeClass('alert-success alert-warning alert-danger alert-info')
                .addClass('alert-danger')
                .attr('data-mr-badge-from-tab', '1')
                .css('display', '');
            return;
        }
        $('#mosyle-msg').empty();
        $('#mosyle-view').removeClass('hide');

        // Show-menu badge: in Mosyle = success, not = danger
        var mosyleYes = data.in_mosyle == 1;
        $('#mosyle-cnt')
            .text(i18n.t(mosyleYes ? 'yes' : 'no'))
            .removeClass('alert-success alert-warning alert-danger alert-info')
            .addClass(mosyleYes ? 'alert-success' : 'alert-danger')
            .attr('data-mr-badge-from-tab', '1')
            .css('display', '');

        // Basic text fields (single assignment)
        const textFields = {
            'mosyle_serial': serialNumber,
            'mosyle_mosyle_user': data.mosyle_user,
            'mosyle_mosyle_user_type': data.mosyle_user_type,
            'mosyle_mosyle_enrollment_type': data.mosyle_enrollment_type,
            'mosyle_AutoSetupAdminAccounts': data.AutoSetupAdminAccounts,
            'mosyle_asset_tag': data.asset_tag,
            'mosyle_sync_status': data.sync_status,
            'mosyle_munkireport_checkin_timestamp': data.munkireport_checkin_timestamp,
            'mosyle_deviceudid': data.deviceudid,
            'mosyle_device_name': data.device_name,
            'mosyle_useremail': data.useremail,
            'mosyle_vpn_status': data.vpn_status
        };
        Object.keys(textFields).forEach(function(id){
            $('#' + id).text(textFields[id] || '');
        });

        // Status labels: title-case + Bootstrap label class (shared with listing formatters)
        if (typeof mosyleApplyStatusLabel === 'function') {
            mosyleApplyStatusLabel($('#mosyle_agent_status'), 'agent_status', data.agent_status);
            mosyleApplyStatusLabel($('#mosyle_lostmode_status'), 'lostmode_status', data.lostmode_status);
            mosyleApplyStatusLabel($('#mosyle_DeviceAttestationStatus'), 'DeviceAttestationStatus', data.DeviceAttestationStatus);
        } else {
            $('#mosyle_agent_status').text(data.agent_status || '');
            $('#mosyle_lostmode_status').text(data.lostmode_status || '');
            $('#mosyle_DeviceAttestationStatus').text(data.DeviceAttestationStatus || '');
        }

        // needosupdate: version string or flag when an update is offered
        (function(){
            var $el = $('#mosyle_needosupdate');
            var val = data.needosupdate;
            if (!val || val === '0' || val === 'null' || String(val).toLowerCase() === 'false') {
                $el.text('No').attr('class', 'label label-success');
            } else if (val == 1 || String(val).toLowerCase() === 'true') {
                $el.text('Yes').attr('class', 'label label-warning');
            } else {
                $el.text(String(val)).attr('class', 'label label-warning');
            }
        })();

        // Business device groups (JSON array of {id, name}) — wrap as linked labels
        (function(){
            var $el = $('#mosyle_device_groups');
            var raw = data.device_groups;
            if (!raw || raw === 'null' || raw === '[]') {
                $el.html('<span class="text-muted">' + escapeHtml(i18n.t('mosyle.tab.no_device_groups')) + '</span>');
                return;
            }
            try {
                var groups = typeof raw === 'string' ? JSON.parse(raw) : raw;
                if (typeof mosyleVisibleGroups === 'function') {
                    groups = mosyleVisibleGroups(groups);
                }
                if (!$.isArray(groups) || !groups.length) {
                    $el.html('<span class="text-muted">' + escapeHtml(i18n.t('mosyle.tab.no_device_groups')) + '</span>');
                    return;
                }
                var portalOrigin = 'https://mybusiness.mosyle.com';
                var deviceLink = sanitizeExternalUrl(data.open_direct_device_link);
                if (deviceLink) {
                    try {
                        portalOrigin = new URL(deviceLink).origin;
                    } catch (err) {}
                }
                groups = groups.slice().filter(function(g){ return g && g.name; });
                groups.sort(function(a, b){
                    return String(a.name).toLowerCase().localeCompare(String(b.name).toLowerCase());
                });
                if (!groups.length) {
                    $el.html('<span class="text-muted">' + escapeHtml(i18n.t('mosyle.tab.no_device_groups')) + '</span>');
                    return;
                }
                var openTip = escapeHtml(i18n.t('mosyle.tab.open_device_group'));
                var html = groups.map(function(g){
                    var name = escapeHtml(String(g.name));
                    var id = String(g.id || '').replace(/[^0-9]/g, '');
                    var chipStyle = 'margin:0 4px 4px 0; white-space:normal; text-align:left;';
                    if (id) {
                        var href = portalOrigin + '/#devicegroup_' + id + '/mac';
                        return '<a class="btn btn-default btn-xs" style="' + chipStyle + '" href="'
                            + escapeHtml(href) + '" target="_blank" rel="noopener noreferrer"'
                            + ' data-toggle="tooltip" data-placement="top" title="' + openTip + '"'
                            + ' aria-label="' + openTip + '">'
                            + name + '<i class="fa fa-external-link" aria-hidden="true" style="font-size:0.75em; opacity:0.85; margin-left:0.45em; pointer-events:none;"></i></a>';
                    }
                    return '<span class="label label-default" style="display:inline-block; ' + chipStyle + '">' + name + '</span>';
                }).join('');
                $el.html(html);
            } catch (err) {
                $el.text(String(raw));
            }
        })();

        // OSUpdateStatus — classic MDM array or DDM object; names from AvailableOSUpdates
        (function(){
            var $el = $('#mosyle_OSUpdateStatus');
            var raw = data.OSUpdateStatus;
            if (!raw || raw === 'null' || raw === '[]' || raw === '{}') {
                $el.html('<span class="text-muted">-</span>');
                return;
            }
            try {
                var parsed = typeof raw === 'string' ? JSON.parse(raw) : raw;
                $el.html(mosyleFormatOSUpdateStatusHtml(parsed, {
                    available: data.AvailableOSUpdates
                }));
            } catch (err) {
                $el.text(String(raw));
            }
        })();

        // AvailableOSUpdates — JSON array; show HumanReadableName / Version
        (function(){
            var $el = $('#mosyle_AvailableOSUpdates');
            var raw = data.AvailableOSUpdates;
            if (!raw || raw === 'null' || raw === '[]') {
                $el.html('<span class="text-muted">-</span>');
                return;
            }
            try {
                var items = typeof raw === 'string' ? JSON.parse(raw) : raw;
                if (!$.isArray(items) || !items.length) {
                    $el.text(String(raw));
                    return;
                }
                var html = items.map(function(item){
                    var name = item.HumanReadableName || item.Version || item.ProductKey || '';
                    if (!name) return '';
                    var critical = item.IsCritical ? ' label-danger' : ' label-info';
                    return '<span class="label' + critical + '" style="display:inline-block; margin:0 4px 4px 0;">'
                        + escapeHtml(String(name)) + '</span>';
                }).filter(Boolean).join('');
                $el.html(html || '<span class="text-muted">-</span>');
            } catch (err) {
                $el.text(String(raw));
            }
        })();

        // Binary fields: adds label classes based on a value of 1 or not
        const binaryFields = [
            { id: 'mosyle_in_mosyle', value: data.in_mosyle },
            { id: 'mosyle_is_supervised', value: data.is_supervised },
            { id: 'mosyle_EnrolledViaDEP', value: data.EnrolledViaDEP },
            { id: 'mosyle_IsActivationLockManageable', value: data.IsActivationLockManageable },
            { id: 'mosyle_IsUserEnrollment', value: data.IsUserEnrollment },
            { id: 'mosyle_UserApprovedEnrollment', value: data.UserApprovedEnrollment },
            { id: 'mosyle_isActivationLockEnabled', value: data.isActivationLockEnabled },
            { id: 'mosyle_hasvpn', value: data.hasvpn }
        ];
        binaryFields.forEach(function(field) {
            let $el = $('#' + field.id);
            if (field.value == 1) {
                $el.text('Yes').addClass('label label-success').removeClass('label-danger');
            } else {
                $el.text('No').addClass('label label-danger').removeClass('label-success');
            }
        });

        // Populate app versions if present. Older clients omit keys; hide empty rows.
        var clientAppFields = [
            { key: 'mdm_agent_ver', row: '#mdm_agent_ver_row', el: '#mosyle_mdm_agent_ver' },
            { key: 'mdm_agent_app_ver', row: '#mdm_agent_app_ver_row', el: '#mosyle_mdm_agent_app_ver' },
            { key: 'appVer', row: '#appVer_row', el: '#mosyle_appVer' },
            { key: 'security_app_ver', row: '#security_app_ver_row', el: '#mosyle_security_app_ver' },
            { key: 'av_app_ver', row: '#av_app_ver_row', el: '#mosyle_av_app_ver' }
        ];
        clientAppFields.forEach(function(field) {
            if (data[field.key]) {
                $(field.row).removeClass('hide');
                $(field.el).text(data[field.key]);
            } else {
                $(field.row).addClass('hide');
                $(field.el).empty();
            }
        });
        var anyClientApp = clientAppFields.some(function(field){ return !$(field.row).hasClass('hide'); });
        $('#mosyle_client_apps_section').toggleClass('hide', !anyClientApp);
        // Populate new Mosyle fields
        const newFields = [
            { id: 'device_is_invalid', isBoolean: true, invertDisplay: true },
            { id: 'is_muted', isBoolean: true, invertDisplay: true },
            { id: 'is_deleted', isBoolean: true, invertDisplay: true },
            { id: 'school_name', isBoolean: false },
            { id: 'location_enabled', isBoolean: true, invertDisplay: true },
            { id: 'user_approval_dismissed', isBoolean: true, invertDisplay: true }
        ];
        newFields.forEach(function(field) {
            const value = data[field.id];
            if (field.isBoolean) {
                // For inverted booleans, "No" is success and "Yes" is danger
                const textValue = (value == 1) ? 'Yes' : 'No';
                const classes = field.invertDisplay ? 
                    (value == 1 ? 'label label-danger' : 'label label-success') :
                    (value == 1 ? 'label label-success' : 'label label-danger');
                $(`#mosyle_${field.id}`).text(textValue).attr('class', classes);
            } else {
                $(`#mosyle_${field.id}`).text(value || '');
            }
        });

        // Format sync status with proper labels
        if (data.sync_status) {
            let syncStatusText, syncStatusClass;
            if (data.sync_status === 'in_sync') {
                syncStatusText = 'OK';
                syncStatusClass = 'label label-success';
            } else if (data.sync_status === 'out_of_sync') {
                syncStatusText = 'Issues';
                syncStatusClass = 'label label-danger';
            } else if (data.sync_status === 'unknown') {
                syncStatusText = 'Unknown';
                syncStatusClass = 'label label-warning';
            } else {
                syncStatusText = data.sync_status;
                syncStatusClass = 'text-muted';
            }
            $('#mosyle_sync_status').text(syncStatusText).attr('class', syncStatusClass);
        }

        // Format MunkiReport check-in timestamp
        if (data.munkireport_checkin_timestamp && data.munkireport_checkin_timestamp > 0) {
            const checkinDate = new Date(data.munkireport_checkin_timestamp * 1000);
            $('#mosyle_munkireport_checkin_timestamp').html(
                '<span data-toggle="tooltip" data-placement="top" title="'+ escapeHtml(moment(checkinDate).format('llll')) +'">'+ escapeHtml(moment(checkinDate).fromNow()) +'</span>'
            );
        } else {
            $('#mosyle_munkireport_checkin_timestamp').text('Never');
        }

        // Activation bypass logic (unchanged) 
        if (data.activation_bypass) {
            function setInitialView() {
                $('#mosyle_activation_bypass').html(
                    '<span class="hidden-value">••••••••••••••••••••••••••••••••••••••••••••</span> ' +
                    '<i data-toggle="tooltip" data-placement="top" title="Click to view" class="fa fa-eye eye_icon" style="cursor:pointer; float:right;"></i> ' +
                    '<i data-toggle="tooltip" data-placement="top" title="Copy to clipboard" class="fa fa-clipboard clipboard_icon" style="cursor:pointer; float:right; margin-right: 10px;"></i>'
                );
                attachClipboardEvent();
                attachEyeIconEvent();
                mosyleInitTabTooltips($('#mosyle_activation_bypass'));
            }
            function attachEyeIconEvent() {
                $('#mosyle_activation_bypass .eye_icon').on('click', function() {
                    $('#mosyle_activation_bypass').html(
                        escapeHtml(data.activation_bypass) + ' ' +
                        '<i data-toggle="tooltip" data-placement="top" title="Click to view" class="fa fa-eye eye_icon" style="cursor:pointer; float:right;"></i> ' +
                        '<i data-toggle="tooltip" data-placement="top" title="Copy to clipboard" class="fa fa-clipboard clipboard_icon" style="cursor:pointer; float:right; margin-right: 10px;"></i>'
                    );
                    mosyleInitTabTooltips($('#mosyle_activation_bypass'));
                    attachClipboardEvent();
                    setTimeout(setInitialView, 8000);
                });
            }
            function attachClipboardEvent() {
                $('#mosyle_activation_bypass .clipboard_icon').on('click', function(event) {
                    event.stopPropagation();
                    let tempInput = $('<input>');
                    $('body').append(tempInput);
                    tempInput.val(data.activation_bypass).select();
                    document.execCommand('copy');
                    tempInput.remove();
                    $(this).addClass('animate');
                    setTimeout(() => $(this).removeClass('animate'), 100);
                });
            }
            setInitialView();
            $('#mosyle_activation_bypass_row').show();
        } else {
            $('#mosyle_activation_bypass').empty();
            $('#mosyle_activation_bypass_row').hide();
        }

        // Process open_direct_device_link if available
        var safeMosyleUrl = sanitizeExternalUrl(data.open_direct_device_link);
        if (safeMosyleUrl) {
            $('#mosyle_view_in').html(
                '<a href="'+ safeMosyleUrl +'" target="_blank" rel="noopener noreferrer" class="btn btn-info btn-xs" data-toggle="tooltip" data-placement="bottom" title="Open device in Mosyle">' +
                '<span class="mr-module-icon mr-mosyle-icon fa-fw mosyle-logo" aria-hidden="true" style="--mr-module-icon:url(\'' + appUrl + '/local/mosyle_logo_sq.svg\')"></span>' +
                'Open in Mosyle' +
                '</a>'
            );
        } else {
            $('#mosyle_view_in').empty();
        }

        // Process all date fields (both original and new client fields)
        const dateFields = [
            { key: 'last_beat', selector: '#mosyle_last_beat' },
            { key: 'registered_date', selector: '#mosyle_registered_date' },
            { key: 'date_info', selector: '#mosyle_date_info' },
            { key: 'date_profiles_info', selector: '#mosyle_date_profiles_info' },
            { key: 'date_lastlogin', selector: '#mosyle_date_lastlogin' },
            { key: 'client_last_updated', selector: '#mosyle_last_updated' },
            { key: 'LastDeviceTokenDate', selector: '#mosyle_LastDeviceTokenDate', row: '#LastDeviceTokenDate_row' },
            { key: 'LastRemoteNotificationDate', selector: '#mosyle_LastRemoteNotificationDate', row: '#LastRemoteNotificationDate_row' },
            { key: 'MacCommandsAttemptDate', selector: '#mosyle_MacCommandsAttemptDate', row: '#MacCommandsAttemptDate_row' },
            { key: 'MacCommandsReplyAckAttemptDate', selector: '#mosyle_MacCommandsReplyAckAttemptDate', row: '#MacCommandsReplyAckAttemptDate_row' },
            { key: 'MacCommandsReplyAckSuccessDate', selector: '#mosyle_MacCommandsReplyAckSuccessDate', row: '#MacCommandsReplyAckSuccessDate_row' },
            { key: 'MacCommandsReplyResultsAttemptDate', selector: '#mosyle_MacCommandsReplyResultsAttemptDate', row: '#MacCommandsReplyResultsAttemptDate_row' },
            { key: 'MacCommandsReplyResultsSuccessDate', selector: '#mosyle_MacCommandsReplyResultsSuccessDate', row: '#MacCommandsReplyResultsSuccessDate_row' },
            { key: 'MacCommandsSuccessDate', selector: '#mosyle_MacCommandsSuccessDate', row: '#MacCommandsSuccessDate_row' }
        ];
        dateFields.forEach(function(field) {
            if (data[field.key] && Number(data[field.key]) > 0) {
                if (field.row) $(field.row).removeClass('hide');
                let d = new Date(data[field.key] * 1000);
                if (field.key === 'client_last_updated') {
                    // Format the last updated date in the header like Jamf tab
                    $(field.selector).text('Last updated: ' + moment(d).fromNow());
                } else {
                    $(field.selector).html(
                        '<span data-toggle="tooltip" data-placement="top" title="'+ escapeHtml(moment(d).format('llll')) +'">'+ escapeHtml(moment(d).fromNow()) +'</span>'
                    );
                }
            } else {
                if (field.row) $(field.row).addClass('hide');
                $(field.selector).empty();
            }
        });

        // Show Agent Dates section header only when at least one date row is visible
        var clientDateRows = [
            '#LastDeviceTokenDate_row',
            '#LastRemoteNotificationDate_row', '#MacCommandsAttemptDate_row',
            '#MacCommandsReplyAckAttemptDate_row', '#MacCommandsReplyAckSuccessDate_row',
            '#MacCommandsReplyResultsAttemptDate_row', '#MacCommandsReplyResultsSuccessDate_row',
            '#MacCommandsSuccessDate_row'
        ];
        var anyClientDate = clientDateRows.some(function(sel){ return !$(sel).hasClass('hide'); });
        $('#mosyle_client_dates_section').toggleClass('hide', !anyClientDate);

        mosyleInitTabTooltips($('#mosyle-tab-content, #mosyle_view_in, #lister, #report_btn'));
        }).fail(function(xhr) {
            var message = i18n.t('mosyle.error_pulling');
            if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                message = xhr.responseJSON.message;
            } else if (xhr && xhr.responseJSON && xhr.responseJSON.error) {
                message = xhr.responseJSON.error;
            } else if (xhr && xhr.status) {
                message = message + ' (HTTP ' + xhr.status + ')';
            }
            $('#mosyle-msg').text(message);
            // Fail ≠ not enrolled: show ?/warning so transient errors don't look like "No".
            $('#mosyle-cnt')
                .text('?')
                .removeClass('alert-success alert-warning alert-danger alert-info')
                .addClass('alert-warning')
                .removeAttr('data-mr-badge-pending data-mr-badge-from-tab')
                
                .css('display', '');
            if ($('#mosyle-recheck-status').length) {
                $('#mosyle-recheck-status')
                    .removeClass('text-muted text-success')
                    .addClass('text-danger')
                    .text(message);
            }
        });
    }

    mosyleBindRecheckTooltip();
    loadMosyleData();

    function mosyleLivePullCooldownMessage(seconds) {
        var secs = Math.max(1, parseInt(seconds, 10) || 60);
        var msg = i18n.t('mosyle.live_pull_cooldown', { seconds: secs });
        if (!msg || msg === 'mosyle.live_pull_cooldown') {
            msg = 'Wait ' + secs + 's before another live Mosyle pull for this Mac.';
        }
        return msg;
    }

    function mosyleArmLivePullCooldown($btn, seconds) {
        var secs = Math.max(0, parseInt(seconds, 10) || 0);
        $btn.text(i18n.t('mosyle.tab.client_update'));
        if (secs <= 0) {
            $btn.prop('disabled', false);
            mosyleBindRecheckTooltip();
            return;
        }
        $btn.prop('disabled', true);
        mosyleBindRecheckTooltip();
        window.clearTimeout(window._mosyleLivePullCooldownTimer);
        window._mosyleLivePullCooldownTimer = window.setTimeout(function() {
            $btn.prop('disabled', false);
            mosyleBindRecheckTooltip();
        }, secs * 1000);
    }

    // Handle recheck button click
    $('#mosyle-recheck').click(function(e) {
        e.preventDefault();
        e.stopPropagation();

        var $btn = $(this);
        if ($btn.prop('disabled')) {
            return false;
        }

        // Disable button and show loading state
        $btn.tooltip('hide');
        $btn.html('<i class="fa fa-spinner fa-spin"></i> ' + i18n.t('mosyle.pulling_live_data'));
        $btn.prop('disabled', true);
        $('#mosyle-recheck-status').removeClass('text-danger text-success').addClass('text-muted').text(i18n.t('mosyle.pulling_live_data'));

        $.ajax({
            url: appUrl + '/module/mosyle/recheck_mosyle/' + serialNumber + '?force_live=1',
            method: 'POST',
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    $('#mosyle-recheck-status')
                        .removeClass('text-muted text-danger')
                        .addClass('text-success')
                        .text(i18n.t('mosyle.live_pull_success'));
                    loadMosyleData();
                    mosyleArmLivePullCooldown($btn, response.retry_after || response.cooldown_seconds || 60);
                } else {
                    var wait = response.retry_after || response.cooldown_seconds;
                    var message = wait
                        ? mosyleLivePullCooldownMessage(wait)
                        : (response.message || i18n.t('mosyle.error_pulling'));
                    $('#mosyle-recheck-status')
                        .removeClass('text-muted text-success')
                        .addClass('text-danger')
                        .text(message);
                    mosyleArmLivePullCooldown($btn, wait || 0);
                }
            },
            error: function(xhr) {
                var json = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                var wait = json && (json.retry_after || json.cooldown_seconds);
                var message;
                if (wait) {
                    message = mosyleLivePullCooldownMessage(wait);
                } else if (json && json.message) {
                    message = json.message;
                } else {
                    message = i18n.t('mosyle.error_pulling');
                }
                $('#mosyle-recheck-status')
                    .removeClass('text-muted text-success')
                    .addClass('text-danger')
                    .text(message);
                mosyleArmLivePullCooldown($btn, wait || 0);
            }
        });

        return false;
    });
});
</script>
