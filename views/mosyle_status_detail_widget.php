<div class="col-lg-4">
    <h4><i class="fa fa-gear"></i> <span data-i18n="mosyle.title"></span><a data-toggle="tab" title="Mosyle Status" class="btn btn-xs pull-right" href="#mosyle-tab" aria-expanded="false"><i class="fa fa-arrow-right"></i></a></h4>
    <table id="mosyle-data" class="table"></table>
</div>

<script>
$(document).on('appReady', function(){
    function yesNoLabel(value) {
        if (String(value) === '1') {
            return '<span class="label label-success">' + i18n.t('yes') + '</span>';
        }
        return '<span class="label label-danger">' + i18n.t('no') + '</span>';
    }

    function appendRow($tbody, header, cellHtml) {
        $tbody.append(
            $('<tr>')
                .append($('<th>').text(header))
                .append($('<td>').html(cellHtml))
        );
    }

    // Get mosyle data
    $.getJSON(appUrl + '/module/mosyle/get_data/' + serialNumber, function(data) {
        var $table = $('#mosyle-data').empty();
        var $tbody = $('<tbody>');

        // get_data returns a single object, not a row array
        if (!data || !data.serial_number) {
            appendRow($tbody, i18n.t('mosyle.column.in_mosyle'), yesNoLabel(0));
            $table.append($tbody);
            return;
        }

        appendRow($tbody, i18n.t('mosyle.column.in_mosyle'), yesNoLabel(data.in_mosyle));
        appendRow($tbody, i18n.t('mosyle.column.EnrolledViaDEP'), yesNoLabel(data.EnrolledViaDEP));
        appendRow($tbody, i18n.t('mosyle.column.IsActivationLockManageable'), yesNoLabel(data.IsActivationLockManageable));
        appendRow($tbody, i18n.t('mosyle.column.mosyle_user'), $('<div>').text(data.mosyle_user || '').html());

        if (data.last_beat) {
            var lastBeat = moment(new Date(data.last_beat * 1000)).fromNow();
            appendRow($tbody, i18n.t('mosyle.column.last_beat'), $('<div>').text(lastBeat).html());
        }

        $table.append($tbody);
    });
});
</script>
