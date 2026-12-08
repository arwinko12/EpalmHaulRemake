(function ($) {
    var API = $('meta[name="api"]').attr('content');
    var CSRF = $('meta[name="csrf-token"]').attr('content');
    var page = document.body.dataset.page;

    function fail(xhr) {
        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'The action could not be completed.';
        Swal.fire({ icon: xhr.status === 422 ? 'warning' : 'error', title: xhr.status === 422 ? 'Check the details' : 'Unable to continue', text: msg });
    }

    function post(data) {
        data.csrf = CSRF;
        return $.ajax({ url: API, method: 'POST', dataType: 'json', data: data });
    }

    function badge(status) {
        var map = {
            pending: 'warning', scheduled: 'primary', rejected: 'danger', completed: 'success',
            cancelled: 'secondary', in_transit: 'info', arrived: 'primary', delivered: 'success',
            draft: 'secondary', computed: 'info', sent: 'success', unread: 'warning', read: 'secondary'
        };
        var label = String(status || '').replace(/_/g, ' ');
        return '<span class="badge badge-' + (map[status] || 'secondary') + '">' + label + '</span>';
    }

    function clock(value) {
        return value ? String(value).substring(0, 16).replace('T', ' ') : '';
    }

    function time(value) {
        return value ? String(value).substring(0, 5) : '';
    }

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
                data: function (d) {
                    d.csrf = CSRF;
                    d.action = action;
                },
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

    if (page === 'profile') {
        $('#profile-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'profile_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message }).then(function () {
                    window.location.reload();
                });
            }).fail(fail);
        });
        var farms = makeTable('#farms-table', 'farms', [
            { data: 'farm_name' },
            { data: 'farm_location' },
            { data: 'distance_to_mill' },
            { data: 'estimated_tons' },
            { data: 'last_harvest_date', defaultContent: '' },
            { data: 'next_harvest_date', defaultContent: '' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function () { return '<button type="button" class="btn btn-sm btn-primary btn-farm-edit">Edit</button>'; } }
        ]);
        function resetFarm() {
            $('#farm-form')[0].reset();
            $('#farm_id').val('0');
            $('#farm_status').val('active');
        }
        $('#btn-farm-add').on('click', function () {
            resetFarm();
            $('#farmModal').modal('show');
        });
        $('#farms-table').on('click', '.btn-farm-edit', function () {
            var row = farms.row($(this).closest('tr')).data();
            $('#farm_id').val(row.farm_id);
            $('#farm_name').val(row.farm_name);
            $('#farm_location').val(row.farm_location);
            $('#distance_to_mill').val(row.distance_to_mill);
            $('#estimated_tons').val(row.estimated_tons);
            $('#last_harvest_date').val(row.last_harvest_date || '');
            $('#farm_status').val(row.status);
            $('#farmModal').modal('show');
        });
        $('#farm-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'farm_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                $('#farmModal').modal('hide');
                farms.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
            }).fail(fail);
        });
    }

    if (page === 'requests') {
        var requests = makeTable('#requests-table', 'requests', [
            { data: 'request_id' },
            { data: null, render: function (row) { return row.preferred_date + ' ' + time(row.preferred_time); } },
            { data: 'farm_name' },
            { data: 'farm_location' },
            { data: 'estimated_ffb_weight' },
            { data: 'requested_truck_type' },
            { data: 'status', render: badge },
            { data: 'review_remarks', defaultContent: '' }
        ]);
        function applyFarm() {
            var option = $('#request_farm option:selected');
            $('#request_tons').val(option.data('tons') || '');
            $('#request_location').val(option.data('location') || '');
            $('#request_km').val(option.data('km') || '');
        }
        $('#request_farm').on('change', applyFarm);
        $('#btn-request').on('click', function () {
            $('#request-form')[0].reset();
            applyFarm();
            $('#requestModal').modal('show');
        });
        $('#request-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'request_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                $('#requestModal').modal('hide');
                requests.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Submitted', text: res.message });
            }).fail(fail);
        });
    }

    if (page === 'schedules') {
        makeTable('#schedules-table', 'schedules', [
            { data: 'harvest_date' },
            { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
            { data: 'farm_location' },
            { data: 'driver_name' },
            { data: 'driver_contact' },
            { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type + ' · ' + row.capacity_tons + ' t'; } },
            { data: 'estimated_volume' },
            { data: 'status', render: badge }
        ]);
    }

    if (page === 'deliveries') {
        makeTable('#deliveries-table', 'deliveries', [
            { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
            { data: 'driver_name' },
            { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
            { data: 'departure_time', render: clock, defaultContent: '' },
            { data: 'actual_arrival', render: clock, defaultContent: '' },
            { data: 'delivery_status', render: badge },
            { data: null, orderable: false, render: function (row) {
                return '<button class="btn btn-sm btn-outline-primary btn-track" data-id="' + row.schedule_id + '">Tracking</button>';
            } }
        ]);
        $('#deliveries-table').on('click', '.btn-track', function () {
            post({ action: 'tracking', schedule_id: $(this).data('id') }).done(function (res) {
                var html = '';
                if (!res.data.length) html = '<p class="text-muted mb-0">No tracking records yet.</p>';
                res.data.forEach(function (item) {
                    html += '<div class="mb-3"><div>' + badge(item.status) + ' <span class="text-muted">' + clock(item.updated_at) + '</span></div><div>' + $('<div>').text(item.remarks || '').html() + '</div></div>';
                });
                $('#track-body').html(html);
                $('#trackModal').modal('show');
            }).fail(fail);
        });
    }

    if (page === 'tickets') {
        var tickets = makeTable('#tickets-table', 'tickets', [
            { data: 'ticket_number' },
            { data: 'date_time_registered', render: clock },
            { data: 'grade_class', defaultContent: '' },
            { data: 'net_weight' },
            { data: 'total_deductions', defaultContent: '' },
            { data: 'net_payable', defaultContent: '' },
            { data: null, orderable: false, render: function () { return '<button class="btn btn-sm btn-outline-primary btn-ticket">View</button>'; } }
        ]);
        $('#tickets-table').on('click', '.btn-ticket', function () {
            var row = tickets.row($(this).closest('tr')).data();
            var lines = [
                ['Ticket', row.ticket_number],
                ['Plate / type', row.plate_number + ' / ' + row.truck_type],
                ['Farm', row.farm_location],
                ['Harvested', row.date_harvested || ''],
                ['Grade', row.grade_class || ''],
                ['Gross kg', row.gross_weight],
                ['Tare kg', row.tare_weight],
                ['Net kg', row.net_weight],
                ['Distance km', row.distance],
                ['Price per kg', row.ffb_price_per_kg || ''],
                ['Gross payment', row.gross_payment || ''],
                ['Loyalty bonus', row.loyalty_bonus || ''],
                ['Quality bonus', row.quality_bonus || ''],
                ['Total incentives', row.total_incentives || ''],
                ['Haulage deduction', row.haulage_deduction || ''],
                ['Total deductions', row.total_deductions || ''],
                ['Net payable', row.net_payable || 'Not computed yet']
            ];
            var html = '<table class="table table-sm mb-0">';
            lines.forEach(function (line) {
                html += '<tr><th>' + line[0] + '</th><td>' + $('<div>').text(line[1] == null ? '' : line[1]).html() + '</td></tr>';
            });
            $('#ticket-body').html(html + '</table>');
            $('#ticketModal').modal('show');
        });
    }

    if (page === 'notifications') {
        var notes = makeTable('#notifications-table', 'notifications', [
            { data: 'created_at', render: clock },
            { data: 'notif_type', render: function (value) { return badge(value); } },
            { data: 'message' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function (row) {
                return row.status === 'unread'
                    ? '<button class="btn btn-sm btn-outline-primary btn-note-read" data-id="' + row.notification_id + '">Read</button>'
                    : '';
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
