(function ($) {
    var API = $('meta[name="api"]').attr('content');
    var CSRF = $('meta[name="csrf-token"]').attr('content');
    var page = document.body.dataset.page;
    var nextStatus = { scheduled: 'in_transit', in_transit: 'arrived', arrived: 'completed' };

    function fail(xhr) {
        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'The action could not be completed.';
        Swal.fire({ icon: xhr.status === 422 ? 'warning' : 'error', title: xhr.status === 422 ? 'Check the trip' : 'Unable to continue', text: msg });
    }

    function post(data) {
        data.csrf = CSRF;
        return $.ajax({ url: API, method: 'POST', dataType: 'json', data: data });
    }

    function badge(status) {
        var map = { scheduled: 'primary', in_transit: 'info', arrived: 'warning', completed: 'success', cancelled: 'secondary', unread: 'warning', read: 'secondary', hauling_schedule: 'info', delivery_update: 'primary' };
        return '<span class="badge badge-' + (map[status] || 'secondary') + '">' + String(status || '').replace(/_/g, ' ') + '</span>';
    }

    function clock(value) { return value ? String(value).substring(0, 16).replace('T', ' ') : ''; }
    function time(value) { return value ? String(value).substring(0, 5) : ''; }
    function setUnread(count) {
        $('#nav-unread').text(count > 0 ? count : '');
        $('#side-unread').text(count > 0 ? count : '');
    }

    function makeTable(selector, action, columns) {
        return $(selector).DataTable({
            processing: true,
            pageLength: 10,
            autoWidth: false,
            order: [],
            ajax: {
                url: API,
                type: 'POST',
                data: function (d) { d.csrf = CSRF; d.action = action; },
                dataSrc: function (json) {
                    if (!json.success) {
                        Swal.fire({ icon: 'warning', title: 'No data', text: json.message || 'The list could not be loaded.' });
                        return [];
                    }
                    return json.data || [];
                },
                error: fail
            },
            columns: columns
        });
    }

    if (page === 'schedules') {
        var table = makeTable('#assignments-table', 'assignments', [
            { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
            { data: 'farmer_name' },
            { data: 'farmer_contact' },
            { data: null, render: function (row) {
                return $('<div>').text(row.farm_location).html() + '<br><span class="text-muted">' + row.estimated_volume + ' t · ' + row.distance_to_mill + ' km</span>';
            } },
            { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
            { data: 'delivery_instructions', defaultContent: '' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function (row) {
                var next = nextStatus[row.status];
                if (!next) return '';
                return '<button class="btn btn-sm btn-success btn-status" data-id="' + row.schedule_id + '" data-status="' + next + '">Mark ' + next.replace(/_/g, ' ') + '</button>';
            } }
        ]);
        $('#assignments-table').on('click', '.btn-status', function () {
            var id = $(this).data('id');
            var status = $(this).data('status');
            Swal.fire({
                title: 'Update this trip?',
                text: 'The status will become ' + String(status).replace(/_/g, ' ') + '.',
                input: 'text',
                inputPlaceholder: 'Remarks (optional)',
                showCancelButton: true,
                confirmButtonText: 'Update'
            }).then(function (result) {
                if (!result.isConfirmed) return;
                post({ action: 'status', schedule_id: id, status: status, remarks: result.value || '' }).done(function (res) {
                    table.ajax.reload(null, false);
                    Swal.fire({ icon: 'success', title: 'Updated', text: res.message });
                }).fail(fail);
            });
        });
    }

    if (page === 'history') {
        makeTable('#history-table', 'history', [
            { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
            { data: 'farmer_name' },
            { data: 'farm_location' },
            { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
            { data: 'departure_time', render: clock, defaultContent: '' },
            { data: 'actual_arrival', render: clock, defaultContent: '' },
            { data: 'status', render: badge }
        ]);
    }

    if (page === 'notifications') {
        var notes = makeTable('#notifications-table', 'notifications', [
            { data: 'created_at', render: clock },
            { data: 'notif_type', render: badge },
            { data: 'message' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function (row) {
                return row.status === 'unread' ? '<button class="btn btn-sm btn-outline-primary btn-note-read" data-id="' + row.notification_id + '">Read</button>' : '';
            } }
        ]);
        $('#notifications-table').on('click', '.btn-note-read', function () {
            post({ action: 'notification_read', notification_id: $(this).data('id') }).done(function (res) {
                setUnread(res.unread);
                notes.ajax.reload(null, false);
            }).fail(fail);
        });
        $('#btn-read-all').on('click', function () {
            post({ action: 'notifications_read_all' }).done(function (res) {
                setUnread(0);
                notes.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Updated', text: res.message });
            }).fail(fail);
        });
    }
})(jQuery);
