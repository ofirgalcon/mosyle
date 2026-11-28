<div class="col-lg-4 col-md-6">
    <div class="panel panel-default" id="mosyle-device-groups-widget">
        <div
            class="panel-heading"
            data-i18n="[title]mosyle.tooltips.device_groups"
            data-container="body">
            <h3 class="panel-title"><i class="fa fa-users"></i>
                <span data-i18n="mosyle.widget.device_groups"></span>
                <span class="counter badge"></span>
                <list-link data-url="/show/listing/mosyle/mosyle"></list-link>
            </h3>
        </div>
        <div class="list-group scroll-box"></div>
    </div>
</div>

<script>
$(document).on('appUpdate', function() {
    var box = $('#mosyle-device-groups-widget div.scroll-box');
    var listingLink = '/show/listing/mosyle/mosyle';

    $.getJSON(appUrl + '/module/mosyle/get_device_groups', function(data) {
        box.empty();

        if (data && data.length) {
            $.each(data, function(i, d) {
                var name = d.label;
                var badge = '<span class="badge pull-right">' + d.count + '</span>';
                if (!name) {
                    box.append('<span class="list-group-item">' + i18n.t('empty') + badge + '</span>');
                    return;
                }
                var token = 'mosyle_group:' + name;
                box.append(
                    $('<a>')
                        .addClass('list-group-item')
                        .attr('href', appUrl + listingLink + '#' + encodeURIComponent(token))
                        .text(name)
                        .append(badge)
                );
            });
        } else {
            box.append('<span class="list-group-item">' + i18n.t('no_data') + '</span>');
        }
    });
});
</script>
