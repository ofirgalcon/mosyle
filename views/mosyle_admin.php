<?php $this->view('partials/head'); ?>

<div class="container">
    <div class="row"><span id="mosyle_fetch_all"></span></div>
    <div class="col-lg-12">
        <p id="mosyle_fetch_complete" class="text-muted hide"></p>
        <p id="mosyle_fetch_rate_warning" class="text-warning hide"></p>
        <p id="mosyle_process_complete" class="text-muted hide"></p>
        <div id="ProcessMosyleData-Progress" class="progress hide">
            <div class="progress-bar progress-bar-success progress-bar-striped active" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" style="width: 0%;"></div>
            <div class="progress-bar-label"><span id="Progress-Bar-Percent"></span></div>
        </div>
        <br id="Progress-Space" class="hide">
        <div id="Mosyle-Status"></div>
        <div id="Mosyle-Match-Errors"></div>
    </div>
</div>  <!-- /container -->

<style>
.mosyle-org-progress {
    position: relative;
    margin-bottom: 0;
    height: 20px;
    min-width: 260px;
    overflow: visible;
}
.mosyle-org-progress .mosyle-org-progress-bar {
    font-size: 0;
    line-height: 20px;
    min-width: 0;
}
.mosyle-org-progress-label {
    position: absolute;
    left: 8px;
    top: 0;
    height: 20px;
    line-height: 20px;
    font-size: 11px;
    white-space: nowrap;
    overflow: visible;
    z-index: 2;
    pointer-events: none;
    color: #fff;
    text-shadow: 0 0 3px #000, 0 0 6px #000;
}
#mosyle_admin_status th,
#mosyle_admin_status td {
    white-space: nowrap;
    vertical-align: middle;
}
#mosyle_admin_status td[data-mosyle-org] {
    min-width: 280px;
    overflow: visible;
}
.mosyle-org-select-label {
    font-weight: inherit;
    margin: 0;
    cursor: pointer;
}
.mosyle-org-select-label input[type="checkbox"] {
    margin: 0 6px 0 0;
    vertical-align: middle;
}
.mosyle-match-errors-panel {
    margin-top: 10px;
}
.mosyle-match-errors-panel .mosyle-match-errors-body {
    max-height: 220px;
    overflow-y: auto;
    margin-top: 6px;
    padding: 6px 8px;
    background: rgba(0,0,0,0.04);
    border: 1px solid #ddd;
    border-radius: 3px;
    font-size: 12px;
}
.mosyle-match-errors-panel .mosyle-match-errors-body.hide {
    display: none;
}
</style>

<script>
var mosyle_fetch_all_running = 0;
var mosyle_org_select_locked = false;
var mosyle_fetch_started = 0;
var mosyle_process_started = 0;
var mosyle_duration_timer = null;
var mosyle_org_activity = {};
var mosyle_org_progress = {};
var mosyle_org_detail = {};
var mosyle_org_group_total = {};
var mosyle_org_group_batch = {};
var mosyle_process_matched = 0;
var mosyle_process_not_found = 0;
var mosyle_process_other = 0;
var mosyle_process_error_lines = [];

function mosyleFormatDuration(ms) {
    var totalSec = Math.max(0, Math.round(ms / 1000));
    if (totalSec < 60) {
        return totalSec + 's';
    }
    var hours = Math.floor(totalSec / 3600);
    var minutes = Math.floor((totalSec % 3600) / 60);
    var seconds = totalSec % 60;
    if (hours) {
        return hours + 'h ' + minutes + 'm ' + seconds + 's';
    }
    return minutes + 'm ' + seconds + 's';
}

function mosyleFetchActivityLabel(key) {
    var fallback = {
        signing_in: 'Signing in',
        listing_devices: 'Listing devices',
        saving_devices: 'Saving devices',
        listing_groups: 'Listing groups',
        fetching_groups: 'Fetching groups',
        saving_groups: 'Saving groups',
        rate_limited: 'Rate limited'
    };
    var t = i18n.t('mosyle.admin.activity_' + key);
    if (!t || t === 'mosyle.admin.activity_' + key) {
        t = fallback[key] || '';
    }
    return t;
}

function mosyleOrgRow(org) {
    var $byData = $('#mosyle_admin_status tbody tr[data-mosyle-org-row]').filter(function () {
        return $(this).attr('data-mosyle-org-row') === org;
    });
    if ($byData.length) {
        return $byData;
    }
    return $('#mosyle_admin_status tbody tr').filter(function () {
        return $.trim($(this).children('td').first().text()) === org;
    });
}

function mosyleSelectedOrgs() {
    var selected = [];
    $('#mosyle_admin_status input.mosyle-org-select:checked').each(function () {
        var org = $.trim($(this).val());
        if (org) {
            selected.push(org);
        }
    });
    return selected;
}

function setMosyleOrgSelectEnabled(enabled) {
    $('#mosyle_admin_status input.mosyle-org-select, #mosyle-org-select-all').prop('disabled', !enabled);
}

function syncMosyleOrgSelectAll() {
    var $all = $('#mosyle_admin_status input.mosyle-org-select');
    var $checked = $all.filter(':checked');
    $('#mosyle-org-select-all').prop('checked', $all.length > 0 && $checked.length === $all.length);
}

function setMosyleOrgGroupsPending(org) {
    var $tr = mosyleOrgRow(org);
    if ($tr.length) {
        // Column order: Org, Report Clients, MDM Clients, Groups, …
        $tr.children('td').eq(3).text('…');
    }
}

function resetMosyleProgressBar(initialLabel) {
    $('#ProcessMosyleData-Progress').stop(true, true).removeClass('hide').css({ display: '', opacity: '' });
    $('#Progress-Space').stop(true, true).removeClass('hide').css({ display: '', opacity: '' });
    $('#ProcessMosyleData-Progress .progress-bar')
        .css('width', '0%')
        .attr('aria-valuenow', 0)
        .attr('aria-valuemax', 100);
    $('#Progress-Bar-Percent').text(initialLabel || '');
}

function hideMosyleProgressBar() {
    $("#Progress-Space").fadeOut(1200, function() {
        $('#Progress-Space').addClass('hide');
        var progresselement = document.getElementById('Progress-Space');
        if (progresselement) {
            progresselement.style.display = null;
            progresselement.style.opacity = null;
        }
    });
    $("#ProcessMosyleData-Progress").fadeOut(1200, function() {
        $('#ProcessMosyleData-Progress').addClass('hide');
        var progresselement = document.getElementById('ProcessMosyleData-Progress');
        if (progresselement) {
            progresselement.style.display = null;
            progresselement.style.opacity = null;
        }
        $('#ProcessMosyleData-Progress .progress-bar').css('width', '0%').attr('aria-valuenow', 0);
        $('#Progress-Bar-Percent').text('');
    });
}

function mosyleDurationCell(org) {
    var $td = $('#mosyle_admin_status td[data-mosyle-org]').filter(function () {
        return $(this).attr('data-mosyle-org') === org;
    });
    if ($td.length) {
        return $td.first();
    }
    return mosyleOrgRow(org).children('td.mosyle-duration-cell');
}

function markMosyleOrgFetchLive(org) {
    var $td = mosyleDurationCell(org);
    if (!$td.length) {
        return $();
    }
    $td.attr('data-mosyle-org', org);
    if (!$td.attr('data-mosyle-started')) {
        $td.attr('data-mosyle-started', String(Math.floor(Date.now() / 1000)));
    }
    if (!$td.find('.mosyle-org-progress').length) {
        var pct = parseInt($td.attr('data-mosyle-pct'), 10);
        if (isNaN(pct)) {
            pct = (typeof mosyle_org_progress[org] === 'number') ? mosyle_org_progress[org] : 5;
        }
        $td.html(
            '<div class="progress mosyle-org-progress">' +
            '<div class="progress-bar progress-bar-success progress-bar-striped active mosyle-org-progress-bar" role="progressbar" aria-valuenow="' + pct + '" aria-valuemin="0" aria-valuemax="100" style="width:' + pct + '%;"></div>' +
            '<span class="mosyle-org-progress-label"></span>' +
            '</div>'
        );
        $td.attr('data-mosyle-pct', pct);
    }
    paintMosyleOrgBar($td);
    return $td;
}

function mosyleOrgBarText($td) {
    var org = $td.attr('data-mosyle-org');
    var started = parseInt($td.attr('data-mosyle-started'), 10);
    var parts = [];
    if (started) {
        parts.push(mosyleFormatDuration((Date.now() / 1000 - started) * 1000));
    }
    var activity = '';
    if (org && mosyle_org_activity[org]) {
        activity = mosyleFetchActivityLabel(mosyle_org_activity[org]);
    } else {
        activity = $td.attr('data-mosyle-activity') || '';
    }
    if (activity) {
        parts.push(activity);
    }
    var detail = (org && mosyle_org_detail[org]) || $td.attr('data-mosyle-detail') || '';
    if (detail) {
        parts.push(detail);
    }
    return parts.join(' · ');
}

function paintMosyleOrgBar($td) {
    var $label = $td.find('.mosyle-org-progress-label');
    if ($label.length) {
        $label.text(mosyleOrgBarText($td));
    }
}

function setMosyleOrgProgress(org, pct) {
    if (!org) {
        return;
    }
    pct = Math.max(0, Math.min(100, Math.round(pct)));
    mosyle_org_progress[org] = pct;
    var $td = markMosyleOrgFetchLive(org);
    if (!$td.length) {
        return;
    }
    $td.attr('data-mosyle-pct', pct);
    $td.find('.mosyle-org-progress-bar').css('width', pct + '%').attr('aria-valuenow', pct);
    paintMosyleOrgBar($td);
}

function setMosyleOrgDetail(org, detail) {
    if (!org) {
        return;
    }
    mosyle_org_detail[org] = detail || '';
    var $td = markMosyleOrgFetchLive(org);
    if ($td.length) {
        $td.attr('data-mosyle-detail', mosyle_org_detail[org]);
        paintMosyleOrgBar($td);
    }
}

function setMosyleOrgFetchActivity(org, key) {
    if (!org) {
        return;
    }
    mosyle_org_activity[org] = key;
    var $td = markMosyleOrgFetchLive(org);
    if (!$td.length) {
        return;
    }
    var label = mosyleFetchActivityLabel(key);
    if (label) {
        $td.attr('data-mosyle-activity', label);
    }
    paintMosyleOrgBar($td);
}

function tickMosyleLiveDurations() {
    $('#mosyle_admin_status td[data-mosyle-started]').each(function () {
        paintMosyleOrgBar($(this));
    });
}

function startMosyleDurationTicker() {
    stopMosyleDurationTicker();
    tickMosyleLiveDurations();
    mosyle_duration_timer = setInterval(tickMosyleLiveDurations, 1000);
}

function stopMosyleDurationTicker() {
    if (mosyle_duration_timer) {
        clearInterval(mosyle_duration_timer);
        mosyle_duration_timer = null;
    }
}

function clearMosyleOrgFetchState(org) {
    if (!org) {
        return;
    }
    delete mosyle_org_activity[org];
    delete mosyle_org_progress[org];
    delete mosyle_org_detail[org];
    delete mosyle_org_group_total[org];
    delete mosyle_org_group_batch[org];
}
    
$(document).on('appReady', function(e, lang) {

    // Get JSON of admin data
    $.getJSON(appUrl + '/module/mosyle/get_admin_data', function (processdata) {
        mosyleDestroyAdminRelTooltips();
        $('#Mosyle-Status').html(processdata['html']+'</tbody></table>'); // Add returned HTML, close table framework and assign to HTML ID
        mosyleFormatAdminRelTimes();
    });
    
    // Generate pull all button and header    
    $('#mosyle_fetch_all').html(
        '<h3 class="col-lg-6">&nbsp;&nbsp;' + i18n.t('mosyle.admin.admin_title') +
        '&nbsp;&nbsp;<button id="UpdateMosyleData" class="btn btn-default btn-xs" title="' +
        $('<div>').text(i18n.t('mosyle.admin.update_mosyle_tooltip')).html() +
        '">' + i18n.t('mosyle.admin.update_mosyle') + '</button>' +
        '&nbsp;&nbsp;<button id="ProcessMosyleData" class="btn btn-default btn-xs" title="' +
        $('<div>').text(i18n.t('mosyle.admin.process_machines_tooltip')).html() +
        '">' + i18n.t('mosyle.admin.process_machines') + '</button>' +
        '&nbsp;<i id="UpdateMosyleDataProgress" class="hide fa fa-cog fa-spin" aria-hidden="true"></i></h3>'
    );
    $('#UpdateMosyleData, #ProcessMosyleData').tooltip({
        container: 'body',
        trigger: 'hover',
        placement: 'bottom'
    }).on('click', function () {
        $(this).tooltip('hide');
    });
    
    // Select / deselect all orgs for fetch and process
    $(document).on('change', '#mosyle-org-select-all', function () {
        var on = $(this).prop('checked');
        $('#mosyle_admin_status input.mosyle-org-select').prop('checked', on);
    });
    $(document).on('change', '#mosyle_admin_status input.mosyle-org-select', function () {
        syncMosyleOrgSelectAll();
    });

    // Update mosyle data cache (selected orgs only)
    $('#UpdateMosyleData').click(function (e) {
        $('#UpdateMosyleData, #ProcessMosyleData').tooltip('hide');
        var orgs = mosyleSelectedOrgs();
        if (!orgs.length) {
            $('#mosyle_fetch_complete').removeClass('hide').text(i18n.t('mosyle.admin.no_orgs_selected'));
            $('#mosyle_fetch_rate_warning').addClass('hide').text('');
            return;
        }
        $('#ProcessMosyleData').addClass('disabled');
        $('#UpdateMosyleDataProgress').removeClass('hide');
        $('#UpdateMosyleData').addClass('disabled');
        mosyle_org_select_locked = true;
        setMosyleOrgSelectEnabled(false);
        resetMosyleProgressBar('0%');
        $('#Mosyle-Match-Errors').empty();
        $('#mosyle_fetch_complete').addClass('hide').text('');
        $('#mosyle_fetch_rate_warning').addClass('hide').text('');
        $('#mosyle_process_complete').addClass('hide').text('');
        mosyle_fetch_all_running = 1;
        mosyle_fetch_started = Date.now();
        mosyle_org_activity = {};
        mosyle_org_progress = {};
        mosyle_org_detail = {};
        mosyle_org_group_total = {};
        mosyle_org_group_batch = {};
        startMosyleDurationTicker();
        fetch_mosyle_orgs(orgs, 0);
    });

    mosyle_fetch_all_running = 0;

    // Process serials for selected orgs
    $('#ProcessMosyleData').click(function (e) {
        $('#UpdateMosyleData, #ProcessMosyleData').tooltip('hide');
        var orgs = mosyleSelectedOrgs();
        if (!orgs.length) {
            $('#mosyle_process_complete').addClass('hide').text('');
            $('#mosyle_fetch_complete').removeClass('hide').text(i18n.t('mosyle.admin.no_orgs_selected'));
            $('#mosyle_fetch_rate_warning').addClass('hide').text('');
            return;
        }
        $('#ProcessMosyleData').html(i18n.t('mosyle.admin.processing'));
        resetMosyleProgressBar('0/0');
        $('#UpdateMosyleData').addClass('disabled');
        $('#ProcessMosyleData').addClass('disabled');
        mosyle_org_select_locked = true;
        setMosyleOrgSelectEnabled(false);
        $('#Mosyle-Match-Errors').empty();
        $('#mosyle_fetch_complete').addClass('hide').text('');
        $('#mosyle_fetch_rate_warning').addClass('hide').text('');
        $('#mosyle_process_complete').addClass('hide').text('');
        mosyle_fetch_all_running = 1;
        mosyle_process_started = Date.now();
        mosyle_process_matched = 0;
        mosyle_process_not_found = 0;
        mosyle_process_other = 0;
        mosyle_process_error_lines = [];

        $.getJSON(appUrl + '/module/mosyle/process_mosyle_data', { orgs: orgs.join(',') }, function (processdata) {
            if (!$.isArray(processdata)) {
                appendMosyleMatchError((processdata && processdata.error) || 'Failed to load serial list', '');
                finishMosyleProcessAll(0);
                return;
            }
            if (!processdata.length) {
                finishMosyleProcessAll(0);
                return;
            }
            updateMosyleProcessProgress(0, processdata.length);
            process_mosyle_chunks(processdata, 0, 0);
        }).fail(function () {
            appendMosyleMatchError('Failed to load serial list', '');
            finishMosyleProcessAll(0);
        });
    });
});

function finishMosyleFetchAll() {
    $('#UpdateMosyleData').removeClass('disabled');
    $('#ProcessMosyleData').removeClass('disabled');
    $('#UpdateMosyleDataProgress').addClass('hide');
    mosyle_fetch_all_running = 0;
    mosyle_org_select_locked = false;
    mosyle_org_activity = {};
    mosyle_org_progress = {};
    mosyle_org_detail = {};
    mosyle_org_group_total = {};
    mosyle_org_group_batch = {};
    stopMosyleDurationTicker();
    if (mosyle_fetch_started) {
        var duration = mosyleFormatDuration(Date.now() - mosyle_fetch_started);
        $('#mosyle_fetch_complete').removeClass('hide').text(i18n.t('mosyle.admin.fetch_complete', { duration: duration }));
        $('#mosyle_fetch_rate_warning').removeClass('hide').text(i18n.t('mosyle.admin.fetch_rate_warning'));
        mosyle_fetch_started = 0;
    }
    refreshMosyleAdminTable();
    setMosyleOrgSelectEnabled(true);
    hideMosyleProgressBar();
}

function mosyleDestroyAdminRelTooltips() {
    $('#mosyle_admin_status [data-toggle="tooltip"]').each(function () {
        var $el = $(this);
        if ($el.data('bs.tooltip')) {
            $el.tooltip('destroy');
        }
    });
}

function mosyleFormatAdminRelTimes() {
    if (typeof moment === 'undefined') {
        return;
    }
    mosyleDestroyAdminRelTooltips();
    $('#mosyle_admin_status td.mosyle-reltime[data-ts]').each(function () {
        var ts = parseInt($(this).attr('data-ts'), 10);
        if (!ts) {
            return;
        }
        var m = moment.unix(ts);
        var $span = $('<span/>')
            .attr('data-toggle', 'tooltip')
            .attr('data-placement', 'top')
            .attr('data-container', 'body')
            .attr('title', m.format('llll'))
            .text(m.fromNow());
        $(this).empty().append($span);
        $span.tooltip();
    });
}

function refreshMosyleAdminTable() {
    var selected = mosyleSelectedOrgs();
    var hadSelectionUi = $('#mosyle_admin_status input.mosyle-org-select').length > 0;
    $.getJSON(appUrl + '/module/mosyle/get_admin_data', function (processdata) {
        if (processdata && processdata.html) {
            mosyleDestroyAdminRelTooltips();
            $('#Mosyle-Status').html(processdata['html']+'</tbody></table>');
            mosyleFormatAdminRelTimes();
            // Server HTML defaults all orgs checked; restore prior selection after rebuild.
            if (hadSelectionUi) {
                $('#mosyle_admin_status input.mosyle-org-select').each(function () {
                    $(this).prop('checked', selected.indexOf($(this).val()) !== -1);
                });
                syncMosyleOrgSelectAll();
            }
            // Keep selection UI locked while an org fetch is running
            // (Process Devices also sets mosyle_fetch_all_running).
            setMosyleOrgSelectEnabled(!mosyle_org_select_locked);
            tickMosyleLiveDurations();
            $.each(mosyle_org_activity, function (org, key) {
                setMosyleOrgFetchActivity(org, key);
                if (key === 'listing_groups' || key === 'fetching_groups' || key === 'saving_groups') {
                    setMosyleOrgGroupsPending(org);
                }
            });
            $.each(mosyle_org_progress, function (org, pct) {
                setMosyleOrgProgress(org, pct);
            });
            $.each(mosyle_org_detail, function (org, detail) {
                setMosyleOrgDetail(org, detail);
            });
        }
    });
}

function updateMosyleFetchProgress(orgIndex, orgCount, page, pages, devices, total, org, phase, groupIndex, groupTotal) {
    phase = phase || 'devices';
    var within = 0;
    if (phase === 'groups') {
        // Devices are done; groups are the second half of this org's progress.
        if (groupTotal > 0) {
            within = 0.5 + 0.5 * Math.min((groupIndex || 0) / groupTotal, 1);
        } else {
            within = 0.5;
        }
    } else if (pages && pages > 0) {
        within = 0.5 * Math.min(page / pages, 1);
    } else if (total && total > 0 && devices) {
        within = 0.5 * Math.min(devices / total, 1);
    } else if (page > 0) {
        within = 0.05;
    }
    var overall = orgCount ? Math.round(((orgIndex + within) / orgCount) * 100) : 100;
    var label = (orgIndex + 1) + '/' + orgCount;
    var orgDetail = '';
    if (phase === 'groups') {
        if (groupTotal > 0) {
            orgDetail = (groupIndex || 0) + '/' + groupTotal;
        } else {
            orgDetail = '…';
        }
        label += ' · groups ' + orgDetail;
    } else if (total) {
        orgDetail = (devices || 0) + '/' + total;
        label += ' · ' + orgDetail;
    } else if (pages) {
        orgDetail = 'p' + page + '/' + pages;
        label += ' · ' + orgDetail;
    } else if (page > 0) {
        orgDetail = 'p' + page;
        label += ' · ' + orgDetail;
    }
    if (org) {
        label += ' · ' + org;
        setMosyleOrgProgress(org, Math.round(within * 100));
        setMosyleOrgDetail(org, orgDetail);
    }
    $('#ProcessMosyleData-Progress .progress-bar').css('width', (overall + '%')).attr('aria-valuenow', overall).attr('aria-valuemax', 100);
    $('#Progress-Bar-Percent').text(label);
}

function continueMosyleFetchAfterOrgFailure(orgs, index, msg, opts) {
    opts = opts || {};
    appendMosyleMatchError(msg, orgs[index] || '');
    var org = orgs[index] || '';
    clearMosyleOrgFetchState(org);
    refreshMosyleAdminTable();
    var goNext = function() {
        setTimeout(function() {
            fetch_mosyle_orgs(orgs, index + 1, 1);
        }, 0);
    };
    // Another tab/session owns this org fetch — do not abort their lock/pages/bearer.
    if (!org || opts.skipAbort) {
        goNext();
        return;
    }
    $.ajax({
        url: appUrl + '/module/mosyle/abort_mosyle_fetch/' + encodeURIComponent(org),
        type: 'POST',
        dataType: 'json',
        timeout: 15000,
        complete: goNext
    });
}

function beginMosyleGroupsPhase(orgs, index) {
    var org = orgs[index];
    var progressmax = orgs.length;
    delete mosyle_org_detail[org];
    setMosyleOrgFetchActivity(org, 'listing_groups');
    setMosyleOrgGroupsPending(org);
    updateMosyleFetchProgress(index, progressmax, 0, 0, 0, 0, org, 'groups', 0, mosyle_org_group_total[org] || 0);
    refreshMosyleAdminTable();
    setTimeout(function() {
        fetch_mosyle_groups(orgs, index, 0);
    }, 0);
}

function fetch_mosyle_groups(orgs, index, groupIndex, attempt) {
    var progressmax = orgs.length;
    var org = orgs[index];
    attempt = attempt || 0;
    groupIndex = parseInt(groupIndex, 10);
    if (isNaN(groupIndex) || groupIndex < 0) {
        groupIndex = 0;
    }
    var total = mosyle_org_group_total[org] || 0;
    var batchSize = mosyle_org_group_batch[org] || 5;
    if (groupIndex > 0) {
        setMosyleOrgFetchActivity(org, 'fetching_groups');
        var inFlight = total ? Math.min(groupIndex * batchSize, total) : groupIndex * batchSize;
        updateMosyleFetchProgress(index, progressmax, 0, 0, 0, 0, org, 'groups', inFlight, total);
    } else {
        setMosyleOrgFetchActivity(org, 'listing_groups');
        setMosyleOrgGroupsPending(org);
        updateMosyleFetchProgress(index, progressmax, 0, 0, 0, 0, org, 'groups', 0, total);
    }

    $.ajax({
        url: appUrl + '/module/mosyle/update_mosyle_groups_page/' + encodeURIComponent(org) + '/' + groupIndex,
        type: 'POST',
        dataType: 'json',
        timeout: 120000,
        success: function (result) {
            if (!result || result.status !== 'success') {
                if (result && result.retryable && attempt < 5) {
                    setMosyleOrgFetchActivity(org, result.rate_limited ? 'rate_limited' : 'fetching_groups');
                    var delay = result.rate_limited ? 5000 : 2000;
                    setTimeout(function() {
                        fetch_mosyle_groups(orgs, index, groupIndex, attempt + 1);
                    }, delay);
                    return;
                }
                var msg = (result && result.message) ? result.message : 'Groups fetch failed';
                continueMosyleFetchAfterOrgFailure(orgs, index, msg);
                return;
            }
            if (result.group_total) {
                mosyle_org_group_total[org] = result.group_total;
            }
            if (result.batch_size) {
                mosyle_org_group_batch[org] = parseInt(result.batch_size, 10) || 5;
            }
            var gi = (result.group_index != null && result.group_index !== '')
                ? parseInt(result.group_index, 10) : 0;
            var gt = (result.group_total != null && result.group_total !== '')
                ? parseInt(result.group_total, 10) : (mosyle_org_group_total[org] || 0);
            if (isNaN(gi)) {
                gi = 0;
            }
            if (isNaN(gt)) {
                gt = 0;
            }
            updateMosyleFetchProgress(
                index,
                progressmax,
                0,
                0,
                0,
                0,
                org,
                'groups',
                gi,
                gt
            );
            if (result.done) {
                clearMosyleOrgFetchState(org);
                refreshMosyleAdminTable();
                setTimeout(function() {
                    fetch_mosyle_orgs(orgs, index + 1, 1);
                }, 0);
                return;
            }
            var nextIdx = parseInt(result.next_index, 10);
            if (isNaN(nextIdx)) {
                nextIdx = groupIndex + 1;
            }
            setTimeout(function() {
                fetch_mosyle_groups(orgs, index, nextIdx, 0);
            }, 0);
        },
        error: function(xhr, textStatus, errorThrown) {
            if (attempt < 3 && (textStatus === 'timeout' || textStatus === 'error')) {
                setTimeout(function() {
                    fetch_mosyle_groups(orgs, index, groupIndex, attempt + 1);
                }, 2000);
                return;
            }
            var msg = textStatus === 'timeout' ? 'Groups request timeout' : (errorThrown || textStatus);
            continueMosyleFetchAfterOrgFailure(orgs, index, msg);
        }
    });
}

function fetch_mosyle_orgs(orgs, index, page, attempt) {
    page = page || 1;
    attempt = attempt || 0;
    var progressmax = orgs.length;

    if (index >= progressmax) {
        refreshMosyleAdminTable();
        finishMosyleFetchAll();
        return;
    }

    var org = orgs[index];
    if (page === 1 && attempt === 0) {
        setMosyleOrgFetchActivity(org, 'signing_in');
        updateMosyleFetchProgress(index, progressmax, 0, 0, 0, 0, org, 'devices');
    } else if (attempt === 0) {
        setMosyleOrgFetchActivity(org, 'listing_devices');
    }

    $.ajax({
        url: appUrl + '/module/mosyle/update_mosyle_cache_page/' + encodeURIComponent(org) + '/' + page,
        type: 'POST',
        dataType: 'json',
        timeout: 120000,
        success: function (result) {
            if (!result || result.status !== 'success') {
                if (result && result.already_in_progress) {
                    var busyMsg = result.message || 'Admin fetch already in progress';
                    continueMosyleFetchAfterOrgFailure(orgs, index, busyMsg, { skipAbort: true });
                    return;
                }
                if (result && result.retryable && attempt < 5) {
                    setMosyleOrgFetchActivity(org, result.rate_limited ? 'rate_limited' : 'listing_devices');
                    var delay = result.rate_limited ? 5000 : 2000;
                    setTimeout(function() {
                        fetch_mosyle_orgs(orgs, index, page, attempt + 1);
                    }, delay);
                    return;
                }
                var msg = (result && result.message) ? result.message : 'Fetch failed';
                continueMosyleFetchAfterOrgFailure(orgs, index, msg);
                return;
            }
            updateMosyleFetchProgress(
                index,
                progressmax,
                result.page || page,
                result.pages || 0,
                result.device_count || 0,
                result.total || 0,
                org,
                'devices'
            );
            if ((result.page || page) === 1) {
                setMosyleOrgFetchActivity(org, 'listing_devices');
                refreshMosyleAdminTable();
            }
            if (result.done) {
                if (result.next_phase === 'groups') {
                    beginMosyleGroupsPhase(orgs, index);
                    return;
                }
                clearMosyleOrgFetchState(org);
                refreshMosyleAdminTable();
                setTimeout(function() {
                    fetch_mosyle_orgs(orgs, index + 1, 1);
                }, 0);
                return;
            }
            setTimeout(function() {
                fetch_mosyle_orgs(orgs, index, page + 1, 0);
            }, 0);
        },
        error: function(xhr, textStatus, errorThrown) {
            if (attempt < 3 && (textStatus === 'timeout' || textStatus === 'error')) {
                setTimeout(function() {
                    fetch_mosyle_orgs(orgs, index, page, attempt + 1);
                }, 2000);
                return;
            }
            var msg = textStatus === 'timeout' ? 'Request timeout' : (errorThrown || textStatus);
            continueMosyleFetchAfterOrgFailure(orgs, index, msg);
        }
    });
}

function finishMosyleProcessAll(total) {
    total = typeof total === 'number' ? total : (mosyle_process_matched + mosyle_process_not_found + mosyle_process_other);
    $('#ProcessMosyleData').html(i18n.t('mosyle.admin.process_machines'));
    $('#UpdateMosyleData').removeClass('disabled');
    $('#ProcessMosyleData').removeClass('disabled');
    // Re-bind tooltip after button label restore
    var $processBtn = $('#ProcessMosyleData');
    if ($processBtn.data('bs.tooltip')) {
        $processBtn.tooltip('destroy');
    }
    $processBtn
        .attr('title', i18n.t('mosyle.admin.process_machines_tooltip'))
        .tooltip({
            container: 'body',
            trigger: 'hover',
            placement: 'bottom'
        });
    mosyle_fetch_all_running = 0;
    mosyle_org_select_locked = false;
    setMosyleOrgSelectEnabled(true);
    $('#mosyle_fetch_complete').addClass('hide').text('');
    $('#mosyle_fetch_rate_warning').addClass('hide').text('');
    var duration = mosyle_process_started ? mosyleFormatDuration(Date.now() - mosyle_process_started) : '0s';
    var otherPart = mosyle_process_other
        ? i18n.t('mosyle.admin.process_complete_other', { count: mosyle_process_other })
        : '';
    $('#mosyle_process_complete').removeClass('hide').text(i18n.t('mosyle.admin.process_complete', {
        total: total,
        duration: duration,
        matched: mosyle_process_matched,
        not_found: mosyle_process_not_found,
        other: otherPart
    }));
    mosyle_process_started = 0;
    renderMosyleMatchErrors();
    hideMosyleProgressBar();
}

function appendMosyleMatchError(status, serial) {
    mosyle_process_error_lines.push({
        status: status || 'Error',
        serial: serial || ''
    });
    // Fetch failures show immediately; process errors are collapsed at the end.
    if (!mosyle_process_started) {
        var line = document.createElement('div');
        line.textContent = (status || 'Error') + (serial ? (' -- ' + serial) : '');
        $('#Mosyle-Match-Errors').append(line);
    }
}

function renderMosyleMatchErrors() {
    var $box = $('#Mosyle-Match-Errors').empty();
    if (!mosyle_process_error_lines.length) {
        return;
    }
    var count = mosyle_process_error_lines.length;
    var listingUrl = appUrl + '/show/listing/mosyle/mosyle';
    var $panel = $('<div class="mosyle-match-errors-panel"></div>');
    var $toggle = $('<a href="#" class="mosyle-match-errors-toggle"></a>')
        .text(i18n.t('mosyle.admin.process_errors_toggle', { count: count }));
    var $listing = $('<a></a>')
        .attr('href', listingUrl)
        .text(i18n.t('mosyle.admin.view_listing'));
    var $body = $('<div class="mosyle-match-errors-body hide"></div>');
    for (var i = 0; i < mosyle_process_error_lines.length; i++) {
        var item = mosyle_process_error_lines[i];
        var line = document.createElement('div');
        line.textContent = item.status + (item.serial ? (' -- ' + item.serial) : '');
        $body.append(line);
    }
    $panel.append($toggle).append(' · ').append($listing).append($body);
    $box.append($panel);
    $toggle.on('click', function (e) {
        e.preventDefault();
        var open = !$body.hasClass('hide');
        if (open) {
            $body.addClass('hide');
            $toggle.text(i18n.t('mosyle.admin.process_errors_toggle', { count: count }));
        } else {
            $body.removeClass('hide');
            $toggle.text(i18n.t('mosyle.admin.process_errors_hide'));
        }
    });
}

function updateMosyleProcessProgress(progressvalue, progressmax) {
    var processpercent = progressmax ? Math.round((progressvalue / progressmax) * 100) : 100;
    $('#ProcessMosyleData-Progress .progress-bar')
        .css('width', (processpercent + '%'))
        .attr('aria-valuenow', processpercent)
        .attr('aria-valuemax', 100);
    $('#Progress-Bar-Percent').text(progressvalue + '/' + progressmax);
}

function classifyMosyleProcessStatus(status) {
    status = status || '';
    if (status === 'Mosyle data processed') {
        mosyle_process_matched += 1;
        return;
    }
    if (status.indexOf('Serial not found in Mosyle data') === 0) {
        mosyle_process_not_found += 1;
    } else {
        mosyle_process_other += 1;
    }
}

function parseMosyleJson(raw) {
    if (raw && typeof raw === 'object') {
        return raw;
    }
    var text = (raw == null) ? '' : String(raw);
    try {
        return JSON.parse(text);
    } catch (e) {}
    var start = text.indexOf('{');
    var end = text.lastIndexOf('}');
    if (start >= 0 && end > start) {
        try {
            return JSON.parse(text.slice(start, end + 1));
        } catch (e2) {}
    }
    return null;
}

function process_mosyle_chunks(processdata, start, progressvalue) {
    var progressmax = processdata.length;
    // Small jobs: 1/request so 0/4 advances. Larger fleets: batches of 20.
    var chunkSize = progressmax <= 20 ? 1 : 20;
    var chunk = processdata.slice(start, start + chunkSize);

    if (!chunk.length) {
        finishMosyleProcessAll(progressmax);
        return;
    }

    $('#Progress-Bar-Percent').text(progressvalue + '/' + progressmax + '…');

    $.ajax({
        url: appUrl + '/module/mosyle/process_mosyle_data',
        type: 'POST',
        dataType: 'text',
        data: { serials: JSON.stringify(chunk) },
        timeout: 120000,
        success: function (raw) {
            try {
                var result = parseMosyleJson(raw);
                var ok = result && Number(result.status) === 1
                    && result.results && result.results.length;
                if (!ok) {
                    var msg = (result && result.error) ? result.error : 'Chunk failed';
                    for (var i = 0; i < chunk.length; i++) {
                        classifyMosyleProcessStatus(msg);
                        appendMosyleMatchError(msg, chunk[i]);
                    }
                } else {
                    var items = result.results;
                    for (var i = 0; i < items.length; i++) {
                        var status = items[i].process_status || '';
                        classifyMosyleProcessStatus(status);
                        if (status !== 'Mosyle data processed') {
                            appendMosyleMatchError(status, items[i].serial);
                        }
                    }
                    var accounted = items.length;
                    if (accounted < chunk.length) {
                        for (var j = accounted; j < chunk.length; j++) {
                            classifyMosyleProcessStatus('No process result');
                            appendMosyleMatchError('No process result', chunk[j]);
                        }
                    }
                }
            } catch (err) {
                for (var k = 0; k < chunk.length; k++) {
                    classifyMosyleProcessStatus('Client error');
                    appendMosyleMatchError('Client error: ' + (err && err.message ? err.message : err), chunk[k]);
                }
            }
            progressvalue += chunk.length;
            updateMosyleProcessProgress(progressvalue, progressmax);
            if (progressvalue >= progressmax) {
                finishMosyleProcessAll(progressmax);
                return;
            }
            setTimeout(function() {
                process_mosyle_chunks(processdata, start + chunkSize, progressvalue);
            }, 0);
        },
        error: function(xhr, textStatus, errorThrown) {
            var msg = textStatus === 'timeout' ? 'Request timeout' : (errorThrown || textStatus);
            if (xhr && xhr.status === 403) {
                msg = 'Forbidden (CSRF or auth)';
            }
            for (var i = 0; i < chunk.length; i++) {
                classifyMosyleProcessStatus(msg);
                appendMosyleMatchError(msg, chunk[i]);
            }
            progressvalue += chunk.length;
            updateMosyleProcessProgress(progressvalue, progressmax);
            if (progressvalue >= progressmax) {
                finishMosyleProcessAll(progressmax);
                return;
            }
            setTimeout(function() {
                process_mosyle_chunks(processdata, start + chunkSize, progressvalue);
            }, 0);
        }
    });
}

// Warning about leaving page if mosyle fetch all is running
window.onbeforeunload = function() {
    if (mosyle_fetch_all_running == 1) {
        return i18n.t('mosyle.admin.leave_page_warning');
    } else {
        return;
    }
};
    
</script>

<?php $this->view('partials/foot'); ?>
