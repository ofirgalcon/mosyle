var mosyleYesNo = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        colvar = col.text();
    if(colvar == '1') {
        col.html('<span class="label label-success">'+i18n.t('Yes')+'</span>');
    } else {
        col.html('<span class="label label-danger">'+i18n.t('No')+'</span>');
    }
}

var mosyleYesNoInverted = function(colNumber, row){
    var col = $('td:eq('+colNumber+')', row),
        colvar = col.text();
    if(colvar == '1') {
        col.html('<span class="label label-danger">'+i18n.t('Yes')+'</span>');
    } else {
        col.html('<span class="label label-success">'+i18n.t('No')+'</span>');
    }
}


var mosyleURL = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row),
        colvar = col.text();

    var sanitizeExternalUrl = function(url) {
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
    };

    // Create an anchor link using the actual device link from the column data
    var safeUrl = sanitizeExternalUrl(colvar);
    if (safeUrl) {
        var wrapper = $('<span>', { style: 'display: inline-block;' });
        var link = $('<a>', {
            href: safeUrl,
            target: '_blank',
            rel: 'noopener noreferrer',
            class: 'btn-xs btn-info',
            style: 'display: inline-block; padding: 1px 24px; border-top-left-radius: 3px; text-decoration: none;',
            title: 'Open device in Mosyle'
        });
        var mosyleIconUrl = (typeof appUrl === 'string' ? appUrl : '') + '/local/mosyle_logo_sq.svg';
        link.append($('<span class="mr-module-icon mr-mosyle-icon fa-fw mosyle-logo" aria-hidden="true" style="width:12px;height:12px;--mr-module-icon:url(\'' + mosyleIconUrl + '\')"></span>'));
        wrapper.append(link);
        col.empty().append(wrapper);
    } else {
        // If no link is available, show a disabled button
        var mosyleIconUrlOff = (typeof appUrl === 'string' ? appUrl : '') + '/local/mosyle_logo_sq.svg';
        col.html('<span style="display: inline-block;"><span class="btn-xs btn-secondary" style="display: inline-block; padding: 1px 24px; border-top-left-radius: 3px; color: #999;" title="No Mosyle link available"><span class="mr-module-icon mr-mosyle-icon fa-fw mosyle-logo" aria-hidden="true" style="width:12px;height:12px;opacity:0.5;--mr-module-icon:url(\'' + mosyleIconUrlOff + '\')"></span></span></span>');
    }
}

var mosyleSyncStatus = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row),
        colvar = col.text();
    
    if (colvar === 'in_sync') {
        col.html('<span class="label label-success">OK</span>');
    } else if (colvar === 'out_of_sync') {
        col.html('<span class="label label-danger">Issues</span>');
    } else if (colvar === 'unknown') {
        col.html('<span class="label label-warning">Unknown</span>');
    } else {
        col.html('<span class="text-muted">-</span>');
    }
}

/** Title-case a Mosyle status string (INSTALLED -> Installed). */
function mosyleTitleCaseStatus(value) {
    if (value == null || value === '') {
        return '';
    }
    return String(value)
        .toLowerCase()
        .replace(/(^|[\s_\-/])(\w)/g, function(_, sep, ch) {
            return sep + ch.toUpperCase();
        });
}

/**
 * Map agent / lost-mode / attestation API values to {text, class}.
 * text is title-cased for display; class is a Bootstrap 3 label class.
 */
function mosyleStatusLabel(kind, value) {
    if (value == null || value === '' || value === 'null') {
        return { text: '', className: 'text-muted' };
    }
    var raw = String(value).trim();
    var key = raw.toLowerCase().replace(/[\s_\-]+/g, '');
    var text = mosyleTitleCaseStatus(raw);
    var className = 'label label-default';

    if (kind === 'agent_status') {
        if (key === 'installed' || key === 'in') {
            className = 'label label-success';
        } else if (key === 'disabled' || key === 'out' || key === 'uninstalled') {
            className = 'label label-danger';
        } else {
            className = 'label label-warning';
        }
    } else if (kind === 'lostmode_status') {
        if (key === 'disabled') {
            className = 'label label-success';
        } else if (key === 'enabled' || key === 'pending') {
            className = 'label label-danger';
        } else {
            className = 'label label-warning';
        }
    } else if (kind === 'DeviceAttestationStatus') {
        if (key === 'compliant' || key === 'success' || key === 'passed' || key === 'pass') {
            className = 'label label-success';
        } else if (key === 'failure' || key === 'failed' || key === 'noncompliant' || key === 'notcompliant') {
            className = 'label label-danger';
        } else if (key === 'unknown' || key === 'pending') {
            className = 'label label-warning';
        } else {
            className = 'label label-default';
        }
    }

    return { text: text, className: className };
}

function mosyleApplyStatusLabel($el, kind, value) {
    var info = mosyleStatusLabel(kind, value);
    if (!info.text) {
        $el.empty().removeClass().addClass('text-muted');
        return;
    }
    $el.text(info.text).attr('class', info.className);
}

var mosyleAgentStatus = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row);
    var info = mosyleStatusLabel('agent_status', col.text());
    if (!info.text) {
        col.html('<span class="text-muted">-</span>');
        return;
    }
    col.html('<span class="' + info.className + '">' + $('<div>').text(info.text).html() + '</span>');
};

var mosyleLostmodeStatus = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row);
    var info = mosyleStatusLabel('lostmode_status', col.text());
    if (!info.text) {
        col.html('<span class="text-muted">-</span>');
        return;
    }
    col.html('<span class="' + info.className + '">' + $('<div>').text(info.text).html() + '</span>');
};

var mosyleDeviceAttestationStatus = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row);
    var info = mosyleStatusLabel('DeviceAttestationStatus', col.text());
    if (!info.text) {
        col.html('<span class="text-muted">-</span>');
        return;
    }
    col.html('<span class="' + info.className + '">' + $('<div>').text(info.text).html() + '</span>');
};

window.mosyleAgentStatus = mosyleAgentStatus;
window.mosyleLostmodeStatus = mosyleLostmodeStatus;
window.mosyleDeviceAttestationStatus = mosyleDeviceAttestationStatus;
window.mosyleApplyStatusLabel = mosyleApplyStatusLabel;
window.mosyleStatusLabel = mosyleStatusLabel;

var mosyleDeviceGroups = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row),
        raw = col.text();
    mosyleListingDestroyTip(col);
    if (!raw || raw === 'null' || raw === '[]') {
        col.html('<span class="text-muted">-</span>');
        return;
    }
    try {
        var groups = mosyleVisibleGroups(JSON.parse(raw));
        if (!$.isArray(groups) || !groups.length) {
            col.html('<span class="text-muted">-</span>');
            return;
        }
        groups.sort(function(a, b){
            return String(a.name).toLowerCase().localeCompare(String(b.name).toLowerCase());
        });
        var escapeHtml = function(value) {
            return $('<div>').text(value == null ? '' : String(value)).html();
        };
        var portalOrigin = 'https://mybusiness.mosyle.com';
        var maxVisible = 2;
        var visible = groups.slice(0, maxVisible);
        var chipStyle = 'display:inline-block; margin:1px 3px 1px 0; max-width:10em; overflow:hidden; text-overflow:ellipsis; vertical-align:middle;';
        var html = visible.map(function(g){
            var name = escapeHtml(String(g.name));
            var id = String(g.id || '').replace(/[^0-9]/g, '');
            if (id) {
                var href = portalOrigin + '/#devicegroup_' + id + '/mac';
                return '<a class="btn btn-default btn-xs" style="' + chipStyle + '" href="'
                    + escapeHtml(href) + '" target="_blank" rel="noopener noreferrer">'
                    + name + '<i class="fa fa-external-link" aria-hidden="true" style="font-size:0.75em; opacity:0.85; margin-left:0.45em;"></i></a>';
            }
            return '<span class="label label-default" style="' + chipStyle + '">' + name + '</span>';
        }).join('');
        if (groups.length > maxVisible) {
            html += '<span class="text-muted">+' + (groups.length - maxVisible) + '</span>';
        }
        var tipHtml = groups.map(function(g) {
            return '• ' + escapeHtml(String(g.name));
        }).join('<br>');
        mosyleFitListingCell(col, html, { oneLine: true });
        var $wrap = col.children('div').first();
        $wrap.attr({
            'data-toggle': 'tooltip',
            'data-placement': 'top',
            title: tipHtml
        });
        $wrap.tooltip({
            placement: 'top',
            container: 'body',
            html: true
        });
    } catch (err) {
        col.text(raw);
    }
}

function mosyleGlobToRegExp(pattern) {
    var escaped = String(pattern).replace(/[.+^${}()|[\]\\]/g, '\\$&');
    escaped = escaped.replace(/\*/g, '.*').replace(/\?/g, '.');
    return new RegExp('^' + escaped + '$', 'i');
}

function mosyleGroupIsExcluded(group) {
    var patterns = window.mosyleExcludeGroups;
    if (!$.isArray(patterns) || !patterns.length || !group) {
        return false;
    }
    var name = String(group.name || '');
    var id = String(group.id || '');
    return patterns.some(function(pattern) {
        var re = mosyleGlobToRegExp(pattern);
        return (name !== '' && re.test(name)) || (id !== '' && re.test(id));
    });
}

function mosyleVisibleGroups(groups) {
    if (!$.isArray(groups)) {
        return [];
    }
    return groups.filter(function(g) {
        return g && g.name && !mosyleGroupIsExcluded(g);
    });
}

// Listings wrap tables in .table-responsive (nowrap). Keep pill labels inside the cell.
// opts.oneLine: force a single horizontal line with ellipsis instead of wrapping.
function mosyleFitListingCell(col, html, opts) {
    opts = opts || {};
    var ws = opts.oneLine ? 'nowrap' : 'normal';
    col.css({
        'white-space': ws,
        'overflow': 'hidden'
    });
    col.html('<div style="white-space:' + ws + '; overflow:hidden; text-overflow:ellipsis; max-width:100%;">' + html + '</div>');
}

var mosyleNeedOsUpdate = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row),
        colvar = $.trim(col.text());
    if (!colvar || colvar === '0' || colvar === 'null' || colvar.toLowerCase() === 'false') {
        col.html('<span class="label label-success">' + i18n.t('No') + '</span>');
    } else if (colvar === '1' || colvar.toLowerCase() === 'true') {
        col.html('<span class="label label-warning">' + i18n.t('Yes') + '</span>');
    } else {
        col.html('<span class="label label-warning">' + $('<div>').text(colvar).html() + '</span>');
    }
}

function mosyleListingDestroyTip(col) {
    var $oldTip = col.find('[data-toggle="tooltip"]');
    if ($oldTip.length && $oldTip.data('bs.tooltip')) {
        $oldTip.tooltip('hide').tooltip('destroy');
    }
}

function mosyleListingPill(col, text, labelClass, tipLines) {
    mosyleListingDestroyTip(col);
    if (!text) {
        col.html('<span class="text-muted">-</span>');
        return;
    }
    var escapeHtml = function(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    };
    var tipHtml = (tipLines || []).map(escapeHtml).join('<br>');
    var $pill = $('<span class="label"></span>')
        .addClass(labelClass || 'label-info')
        .css({
            display: 'inline-block',
            maxWidth: '100%',
            overflow: 'hidden',
            textOverflow: 'ellipsis',
            verticalAlign: 'middle'
        })
        .text(text);
    if (tipHtml) {
        $pill.attr({
            'data-toggle': 'tooltip',
            'data-placement': 'top',
            title: tipHtml
        });
    }
    col.css({ 'white-space': 'nowrap', overflow: 'hidden' }).empty().append($pill);
    if (tipHtml) {
        $pill.tooltip({
            placement: 'top',
            container: 'body',
            html: true
        });
    }
}

function mosyleParseJsonLoose(raw) {
    if (raw == null || raw === '' || raw === 'null') {
        return null;
    }
    if (typeof raw !== 'string') {
        return raw;
    }
    try {
        return JSON.parse(raw);
    } catch (err) {
        return null;
    }
}

function mosyleOsUpdateStateClass(state) {
    var s = String(state || '').toLowerCase();
    if (s === 'failed' || s.indexOf('fail') !== -1) {
        return 'label-danger';
    }
    if (s === 'installing' || s.indexOf('installing') !== -1) {
        return 'label-warning';
    }
    if (s === 'downloading' || s === 'downloaded' || s === 'prepared'
        || s === 'preparing' || s === 'waiting' || s === 'pending'
        || s.indexOf('download') !== -1) {
        return 'label-info';
    }
    return 'label-default';
}

function mosyleOsUpdateStatusRank(state) {
    var s = String(state || '').toLowerCase();
    if (s === 'failed' || s.indexOf('fail') !== -1) {
        return 0;
    }
    if (s === 'installing' || s.indexOf('installing') !== -1) {
        return 1;
    }
    if (s === 'downloading' || s === 'downloaded' || s === 'prepared'
        || s === 'preparing' || s === 'waiting' || s === 'pending'
        || s.indexOf('download') !== -1) {
        return 2;
    }
    return 3;
}

/** Map raw Status / InstallState to a single display word. */
function mosyleOsUpdateOneWord(state) {
    var s = String(state || '').replace(/\s+/g, ' ').trim();
    if (!s || s === '-') {
        return '';
    }
    var lower = s.toLowerCase();
    if (lower.indexOf('fail') !== -1) {
        return 'Failed';
    }
    if (lower === 'installing' || lower.indexOf('installing') !== -1) {
        return 'Installing';
    }
    if (lower === 'downloading' || (lower.indexOf('download') !== -1 && lower.indexOf('fail') === -1
        && lower !== 'downloaded')) {
        return 'Downloading';
    }
    if (lower === 'downloaded') {
        return 'Downloaded';
    }
    if (lower === 'preparing') {
        return 'Preparing';
    }
    if (lower === 'prepared') {
        return 'Prepared';
    }
    if (lower === 'waiting') {
        return 'Waiting';
    }
    if (lower === 'pending' || lower.indexOf('pending') !== -1) {
        return 'Pending';
    }
    if (lower === 'idle') {
        return 'Idle';
    }
    var word = lower.split(' ')[0];
    return word.charAt(0).toUpperCase() + word.slice(1);
}

function mosyleOsUpdateNameFromProductKey(key) {
    var m = String(key || '').match(/^MSU_UPDATE_[^_]+_patch_([\d.]+)_(major|minor)$/i);
    if (!m) {
        return '';
    }
    var version = m[1];
    if (m[2].toLowerCase() === 'major' && /\.0$/.test(version)) {
        version = version.replace(/\.0$/, '');
    }
    var major = parseInt(version.split('.')[0], 10);
    var names = {
        11: 'Big Sur',
        12: 'Monterey',
        13: 'Ventura',
        14: 'Sonoma',
        15: 'Sequoia',
        26: 'Tahoe'
    };
    if (names[major]) {
        return 'macOS ' + names[major] + ' ' + version;
    }
    return 'macOS ' + version;
}

function mosyleOsUpdateItemName(item, lookup) {
    var key = item.ProductKey || item.productKey || '';
    var src = (key && lookup[key]) ? lookup[key] : item;
    var name = src.HumanReadableName || item.HumanReadableName || '';
    var ver = src.Version || item.Version || '';
    if (name && ver && name.indexOf(ver) === -1) {
        return name + ' ' + ver;
    }
    return name || ver || mosyleOsUpdateNameFromProductKey(key);
}

function mosyleOsUpdateDownloadPercent(item) {
    var p = item.DownloadPercentComplete;
    if (p == null || p === '') {
        return null;
    }
    p = Number(p);
    if (isNaN(p)) {
        return null;
    }
    if (p <= 1) {
        p = p * 100;
    }
    p = Math.round(p);
    if (p < 0 || p > 100) {
        return null;
    }
    return p;
}

function mosyleOsUpdatePendingLabel(pending) {
    if (pending == null || pending === '' || ($.isArray(pending) && !pending.length)) {
        return '';
    }
    var item = $.isArray(pending) ? pending[0] : pending;
    if (typeof item === 'string') {
        return item;
    }
    if (!item || typeof item !== 'object') {
        return '';
    }
    return item.HumanReadableName || item.osVersion || item.Version || item.version
        || item.ProductVersion || item.buildVersion || '';
}

function mosyleOsUpdateFailureLabels(reasons) {
    if (reasons == null || ($.isArray(reasons) && !reasons.length)) {
        return [];
    }
    var list = $.isArray(reasons) ? reasons : [reasons];
    return list.map(function(reason) {
        if (typeof reason === 'string') {
            return reason;
        }
        if (reason && typeof reason === 'object') {
            return reason.localizedDescription || reason.FailureReason || reason.reason || reason.Error || '';
        }
        return '';
    }).filter(Boolean);
}

/**
 * Parse AvailableOSUpdates. isArray is true for [] as well as non-empty arrays
 * (matches tab hide-idle-not-offered when Mosyle returned an empty list).
 */
function mosyleOsUpdateAvailableLookup(availableRaw) {
    var isArray = false;
    var list = [];
    if ($.isArray(availableRaw)) {
        isArray = true;
        list = availableRaw;
    } else if (typeof availableRaw === 'string') {
        var s = $.trim(availableRaw);
        if (s && s !== 'null') {
            try {
                var parsed = JSON.parse(s);
                if ($.isArray(parsed)) {
                    isArray = true;
                    list = parsed;
                }
            } catch (err) {}
        }
    }
    var lookup = {};
    var names = [];
    var critical = false;
    list.forEach(function(item) {
        if (!item) {
            return;
        }
        var key = item.ProductKey || item.productKey || '';
        if (key) {
            lookup[key] = item;
        }
        var name = item.HumanReadableName || item.Version || item.ProductKey || '';
        if (name) {
            names.push(String(name));
        }
        if (item.IsCritical) {
            critical = true;
        }
    });
    return { isArray: isArray, list: list, lookup: lookup, names: names, critical: critical };
}

/**
 * One-word listing summary for OSUpdateStatus (Idle / Downloading / Failed…).
 * Tip lists Status: name lines. Returns { text, labelClass, tipLines } or null.
 */
function mosyleOneWordOSUpdateStatus(statusRaw, availableRaw) {
    var avail = mosyleOsUpdateAvailableLookup(availableRaw);
    var parsed = mosyleParseJsonLoose(statusRaw);
    var tipLines = [];
    var best = null;
    var consider = function(word, tipLine) {
        var one = mosyleOsUpdateOneWord(word);
        if (!one) {
            return;
        }
        var rank = mosyleOsUpdateStatusRank(word);
        if (tipLine) {
            tipLines.push('• ' + tipLine);
        }
        if (!best || rank < best.rank) {
            best = {
                text: one,
                rank: rank,
                labelClass: mosyleOsUpdateStateClass(word)
            };
        }
    };

    if (parsed && !$.isArray(parsed) && (
        parsed.InstallState != null || parsed.PendingVersion != null
        || parsed.FailureReason != null || parsed.SoftwareUpdateDeviceID != null
    )) {
        if (parsed.InstallState != null && parsed.InstallState !== '') {
            consider(String(parsed.InstallState), String(parsed.InstallState));
        }
        var pendingLabel = mosyleOsUpdatePendingLabel(parsed.PendingVersion);
        if (pendingLabel) {
            tipLines.push('• ' + pendingLabel);
        }
        mosyleOsUpdateFailureLabels(parsed.FailureReason).forEach(function(text) {
            consider('Failed', text);
        });
        // PendingVersion-only DDM object (no InstallState / FailureReason).
        if (pendingLabel && !best) {
            consider('Pending', null);
        }
    } else if ($.isArray(parsed) && parsed.length) {
        // Match tab: hide Idle leftovers when AvailableOSUpdates is an array (incl. []).
        var hideIdleNotOffered = avail.isArray;
        parsed.slice().filter(function(item) {
            var status = String(item.Status || item.status || '').toLowerCase();
            var key = item.ProductKey || item.productKey || '';
            if (hideIdleNotOffered && status === 'idle' && key && !avail.lookup[key]
                && (/^MSU_UPDATE_/i.test(key) || /^\d+-\d+$/.test(key))) {
                return false;
            }
            return true;
        }).sort(function(a, b) {
            return mosyleOsUpdateStatusRank(a.Status || a.status) - mosyleOsUpdateStatusRank(b.Status || b.status);
        }).forEach(function(item) {
            var status = String(item.Status || item.status || '');
            if (!status) {
                return;
            }
            var name = mosyleOsUpdateItemName(item, avail.lookup);
            var tip = name ? (status + ': ' + name) : status;
            var pct = mosyleOsUpdateDownloadPercent(item);
            if (pct != null && String(status).toLowerCase() === 'downloading') {
                tip += ' (' + pct + '%)';
            }
            consider(status, tip);
        });
    }

    if (!best) {
        return null;
    }
    return {
        text: best.text,
        labelClass: best.labelClass,
        tipLines: tipLines
    };
}

/**
 * Listing summary for AvailableOSUpdates only.
 * Returns { text, labelClass, tipLines } or null when empty.
 */
function mosyleSummarizeAvailableOSUpdates(availableRaw) {
    var avail = mosyleOsUpdateAvailableLookup(availableRaw);
    if (!avail.names.length) {
        return null;
    }
    var tipLines = avail.names.map(function(name) {
        return '• ' + name;
    });
    var text = avail.names.length === 1
        ? avail.names[0]
        : i18n.t('mosyle.listing.os_updates_available_count', { count: avail.names.length });
    return {
        text: text,
        labelClass: avail.critical ? 'label-danger' : 'label-info',
        tipLines: tipLines
    };
}

var mosyleOSUpdateStatus = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row),
        raw = col.text(),
        stashed = $(row).data('mosyleAvailableOSUpdates'),
        availableRaw = (typeof stashed !== 'undefined')
            ? stashed
            : mosyleListingRawByColname(row, 'mosyle.AvailableOSUpdates'),
        summary = mosyleOneWordOSUpdateStatus(raw, availableRaw);
    if (!summary) {
        if (raw && raw !== 'null' && raw !== '[]' && raw !== '{}') {
            var parsedTry = mosyleParseJsonLoose(raw);
            if (parsedTry == null) {
                mosyleListingPill(col, String(raw).slice(0, 24), 'label-default', [String(raw)]);
                return;
            }
        }
        mosyleListingPill(col, '', '', []);
        return;
    }
    mosyleListingPill(col, summary.text, summary.labelClass, summary.tipLines);
}

function mosyleListingRawByColname(row, colname) {
    var $table = $(row).closest('table');
    var idx = $table.find('thead th').filter(function() {
        return $(this).attr('data-colname') === colname;
    }).index();
    if (idx < 0) {
        return '';
    }
    try {
        var data = $table.DataTable().row(row).data();
        if (data && data[idx] != null && data[idx] !== '') {
            return String(data[idx]);
        }
    } catch (err) {}
    // createdRow may run before the row API is ready — use the cell DOM.
    var cellText = $.trim($('td:eq(' + idx + ')', row).text());
    return cellText || '';
}

/**
 * Format Mosyle OSUpdateStatus: classic MDM [{Status, ProductKey}] or DDM
 * {InstallState, PendingVersion, FailureReason}. Join ProductKey to
 * AvailableOSUpdates HumanReadableName when opts.available is set.
 * Hide Idle leftovers whose ProductKey is not currently offered.
 * Fall back to parsing MSU_UPDATE_{build}_patch_{version}_{major|minor}.
 */
function mosyleFormatOSUpdateStatusHtml(parsed, opts) {
    opts = opts || {};
    var escapeHtml = function(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    };
    var style = 'display:inline-block; margin:0 4px 4px 0;';
    var pill = function(text, cls, title) {
        var titleAttr = title ? ' title="' + escapeHtml(title) + '"' : '';
        return '<span class="label ' + cls + '" style="' + style + '"' + titleAttr + '>'
            + escapeHtml(text) + '</span>';
    };

    if (parsed && !$.isArray(parsed) && (
        parsed.InstallState != null || parsed.PendingVersion != null
        || parsed.FailureReason != null || parsed.SoftwareUpdateDeviceID != null
    )) {
        var html = '';
        if (parsed.InstallState != null && parsed.InstallState !== '') {
            html += pill(String(parsed.InstallState), mosyleOsUpdateStateClass(parsed.InstallState));
        }
        var pending = mosyleOsUpdatePendingLabel(parsed.PendingVersion);
        if (pending) {
            html += pill(pending, 'label-info');
        }
        mosyleOsUpdateFailureLabels(parsed.FailureReason).forEach(function(reason) {
            html += pill(reason, 'label-danger');
        });
        return html || '<span class="text-muted">-</span>';
    }

    if (!$.isArray(parsed) || !parsed.length) {
        return '<span class="text-muted">-</span>';
    }
    var avail = mosyleOsUpdateAvailableLookup(opts.available);
    var lookup = avail.lookup;
    var hideIdleNotOffered = avail.isArray;
    return parsed.slice().filter(function(item) {
        var status = String(item.Status || item.status || '').toLowerCase();
        var key = item.ProductKey || item.productKey || '';
        if (hideIdleNotOffered && status === 'idle' && key && !lookup[key]
            && (/^MSU_UPDATE_/i.test(key) || /^\d+-\d+$/.test(key))) {
            return false;
        }
        return true;
    }).sort(function(a, b) {
        return mosyleOsUpdateStatusRank(a.Status || a.status) - mosyleOsUpdateStatusRank(b.Status || b.status);
    }).map(function(item) {
        var status = String(item.Status || item.status || '-');
        var key = item.ProductKey || item.productKey || '';
        var name = mosyleOsUpdateItemName(item, lookup);
        var label = name ? (status + ': ' + name) : (key ? (status + ' (' + key + ')') : status);
        var pct = mosyleOsUpdateDownloadPercent(item);
        if (pct != null && String(status).toLowerCase() === 'downloading') {
            label += ' (' + pct + '%)';
        }
        return pill(label, mosyleOsUpdateStateClass(status), key || '');
    }).join('') || '<span class="text-muted">-</span>';
}

// Stash raw JSON for Update Status name join, then show available summary + tip.
var mosyleAvailableOSUpdates = function(colNumber, row){
    var col = $('td:eq(' + colNumber + ')', row),
        raw = $.trim(col.text());
    if (!raw || raw === 'null' || raw === '[]') {
        $(row).data('mosyleAvailableOSUpdates', raw === '[]' ? '[]' : '');
        mosyleListingPill(col, '', '', []);
        return;
    }
    $(row).data('mosyleAvailableOSUpdates', raw);
    var summary = mosyleSummarizeAvailableOSUpdates(raw);
    if (!summary) {
        if (mosyleParseJsonLoose(raw) == null) {
            mosyleListingPill(col, String(raw).slice(0, 24), 'label-default', [String(raw)]);
            return;
        }
        mosyleListingPill(col, '', '', []);
        return;
    }
    mosyleListingPill(col, summary.text, summary.labelClass, summary.tipLines);
}

// Filter functions for search components
var in_mosyle_filter = function(colNumber, d) {
    if(d.search.value == 'in_mosyle') {
        d.columns[colNumber].search.value = '1';
        d.search.value = '';
    } else if(d.search.value == 'not_in_mosyle') {
        // For not_in_mosyle, use regex to match both '0' and empty/null values
        // Using ^$ to match empty values which represent NULL in the database
        d.columns[colNumber].search.value = '^(0|)$';
        d.columns[colNumber].search.regex = true;
        d.search.value = '';
    }
}

var activation_lock_filter = function(colNumber, d) {
    if(d.search.value == 'ActivationLockManageable') {
        d.columns[colNumber].search.value = '1';
        d.search.value = '';
    } else if(d.search.value == 'ActivationLockNotManageable') {
        // Use regex search to match exactly '0'
        d.columns[colNumber].search.value = '^0$';
        d.columns[colNumber].search.regex = true;
        d.search.value = '';
    }
}

var activation_lock_enabled_filter = function(colNumber, d) {
    if (d.search.value === 'ActivationLockEnabled') {
        d.columns[colNumber].search.value = '1';
        d.search.value = '';
    } else if (d.search.value === 'ActivationLockDisabled') {
        d.columns[colNumber].search.value = '0';
        d.search.value = '';
    }
}

var vpn_status_filter = function(colNumber, d) {
    if (d.search.value === 'vpn_connected') {
        d.columns[colNumber].search.value = 'Connected';
        d.search.value = '';
    } else if (d.search.value === 'vpn_disconnected') {
        d.columns[colNumber].search.value = 'Disconnected';
        d.search.value = '';
    } else if (d.search.value === 'vpn_connecting') {
        d.columns[colNumber].search.value = 'Connecting';
        d.search.value = '';
    }
}

var device_groups_filter = function(colNumber, d) {
    var prefix = 'mosyle_group:';
    if (!d.search.value || d.search.value.indexOf(prefix) !== 0) {
        return;
    }
    var name = d.search.value.substring(prefix.length);
    // Exact JSON name match in the groups column only: "name":"<name>"
    var encoded = JSON.stringify(String(name)).replace(/%/g, '\\%').replace(/_/g, '\\_');
    d.columns[colNumber].search.value = '%"name":' + encoded + '%';
    d.search.value = '';
}

var needosupdate_filter = function(colNumber, d) {
    if (d.search.value === 'needs_os_update') {
        d.columns[colNumber].search.value = 'IS NOT NULL';
        d.search.value = '';
    } else if (d.search.value === 'os_update_current') {
        d.columns[colNumber].search.value = 'IS NULL';
        d.search.value = '';
    }
}

var last_beat_filter = function(colNumber, d) {
    var currentTime = Math.floor(Date.now() / 1000);
    var weekAgo = currentTime - 604800;
    var monthAgo = currentTime - 2592000;
    if (d.search.value === 'over_1_month') {
        d.columns[colNumber].search.value = 'BETWEEN 1 AND ' + monthAgo;
        d.search.value = '';
    } else if (d.search.value === 'over_1_week') {
        d.columns[colNumber].search.value = 'BETWEEN ' + (monthAgo + 1) + ' AND ' + weekAgo;
        d.search.value = '';
    } else if (d.search.value === 'this_week') {
        d.columns[colNumber].search.value = '> ' + weekAgo;
        d.search.value = '';
    } else if (d.search.value === 'last_beat_unknown') {
        // Match get_last_beat unknown: NULL or 0
        d.columns[colNumber].search.value = 'IS NULL OR = 0';
        d.search.value = '';
    }
}

var last_command_filter = function(colNumber, d) {
    // Distinct tokens from last_beat_filter so both widgets do not AND-filter.
    var currentTime = Math.floor(Date.now() / 1000);
    var weekAgo = currentTime - 604800;
    var monthAgo = currentTime - 2592000;
    if (d.search.value === 'cmd_over_1_month') {
        d.columns[colNumber].search.value = 'BETWEEN 1 AND ' + monthAgo;
        d.search.value = '';
    } else if (d.search.value === 'cmd_over_1_week') {
        d.columns[colNumber].search.value = 'BETWEEN ' + (monthAgo + 1) + ' AND ' + weekAgo;
        d.search.value = '';
    } else if (d.search.value === 'cmd_this_week') {
        d.columns[colNumber].search.value = '> ' + weekAgo;
        d.search.value = '';
    } else if (d.search.value === 'last_command_unknown') {
        // Match get_last_command unknown: NULL or 0
        d.columns[colNumber].search.value = 'IS NULL OR = 0';
        d.search.value = '';
    }
}

// Make filter functions globally accessible
window.in_mosyle_filter = in_mosyle_filter;
window.activation_lock_filter = activation_lock_filter;
window.activation_lock_enabled_filter = activation_lock_enabled_filter;
window.needosupdate_filter = needosupdate_filter;
window.last_beat_filter = last_beat_filter;
window.last_command_filter = last_command_filter;
window.vpn_status_filter = vpn_status_filter;
window.device_groups_filter = device_groups_filter;




