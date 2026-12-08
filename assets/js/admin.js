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
            pending: 'warning', approved: 'info', scheduled: 'primary', rejected: 'danger',
            completed: 'success', cancelled: 'secondary', available: 'success', assigned: 'info',
            unavailable: 'warning', inactive: 'secondary', under_maintenance: 'dark',
            in_transit: 'info', arrived: 'primary', delivered: 'success', active: 'success',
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

    function makeTable(selector, action, columns, extra) {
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
                    if (extra) {
                        $.extend(d, extra());
                    }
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

    if (page === 'users') {
        var users = makeTable('#users-table', 'users', [
            { data: 'user_id' },
            { data: 'full_name' },
            { data: 'email' },
            { data: 'role', render: function (v) { return v === 'weighbridge' ? 'Weighbridge operator' : v; } },
            { data: 'contact_no' },
            { data: 'account_status', render: badge },
            { data: 'created_at', render: clock },
            { data: null, orderable: false, render: function (row) {
                return '<button class="btn btn-sm btn-primary btn-user-edit" data-id="' + row.user_id + '">Edit</button>';
            } }
        ]);

        function toggleFarm() {
            var show = $('#user_id').val() === '0' && $('#role').val() === 'farmer';
            $('#farm-fields').toggle(show);
        }

        $('#btn-user-add').on('click', function () {
            $('#user-form')[0].reset();
            $('#user_id').val('0');
            $('#role').prop('disabled', false);
            $('#password-hint').text('At least 8 characters.');
            toggleFarm();
            $('#userModal').modal('show');
        });
        $('#role').on('change', toggleFarm);
        $('#users-table').on('click', '.btn-user-edit', function () {
            post({ action: 'user_get', user_id: $(this).data('id') }).done(function (res) {
                var u = res.data;
                $('#user_id').val(u.user_id);
                $('#full_name').val(u.full_name);
                $('#email').val(u.email);
                $('#contact_no').val(u.contact_no);
                $('#role').val(u.role).prop('disabled', true);
                $('#account_status').val(u.account_status);
                $('#password, #password_confirm').val('');
                $('#password-hint').text('Leave blank to keep the current password.');
                toggleFarm();
                $('#userModal').modal('show');
            }).fail(fail);
        });
        $('#user-form').on('submit', function (event) {
            event.preventDefault();
            var data = $(this).serializeArray();
            data.push({ name: 'action', value: 'user_save' });
            data.push({ name: 'role', value: $('#role').val() });
            var payload = { action: 'user_save' };
            data.forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                $('#userModal').modal('hide');
                users.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
            }).fail(fail);
        });
    }

    if (page === 'farmers') {
        var farmers = makeTable('#farmers-table', 'farmers', [
            { data: 'fullname' },
            { data: 'contact_no' },
            { data: 'farm_count' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function () {
                return '<button type="button" class="btn btn-sm btn-primary btn-farmer-edit">Edit</button> ' +
                    '<button type="button" class="btn btn-sm btn-success btn-farms">Farms</button>';
            } }
        ]);
        function clearAdminFarm() {
            $('#admin_farm_id').val('0');
            $('#admin_farm_name, #admin_farm_location, #admin_farm_distance, #admin_farm_tons, #admin_farm_last').val('');
            $('#admin_farm_status').val('active');
        }
        function loadAdminFarms(farmerId) {
            post({ action: 'farms', farmer_id: farmerId }).done(function (res) {
                var html = '';
                (res.data || []).forEach(function (row) {
                    html += '<tr>' +
                        '<td>' + $('<div>').text(row.farm_name).html() + '</td>' +
                        '<td>' + $('<div>').text(row.farm_location).html() + '</td>' +
                        '<td>' + $('<div>').text(row.distance_to_mill).html() + '</td>' +
                        '<td>' + $('<div>').text(row.estimated_tons).html() + '</td>' +
                        '<td>' + $('<div>').text(row.last_harvest_date || '').html() + '</td>' +
                        '<td>' + $('<div>').text(row.next_harvest_date || '').html() + '</td>' +
                        '<td>' + badge(row.status) + '</td>' +
                        '<td><button type="button" class="btn btn-sm btn-primary btn-admin-farm-edit">Edit</button></td>' +
                        '</tr>';
                });
                $('#admin-farms-table tbody').html(html);
                $('#admin-farms-table tbody tr').each(function (index) {
                    $(this).data('farm', res.data[index]);
                });
            }).fail(fail);
        }
        $('#farmers-table').on('click', '.btn-farmer-edit', function () {
            var row = farmers.row($(this).closest('tr')).data();
            $('#farmer_id').val(row.farmer_id);
            $('#fullname').val(row.fullname);
            $('#farmer_contact').val(row.contact_no);
            $('#farmer_status').val(row.status);
            $('#farmerModal').modal('show');
        });
        $('#farmers-table').on('click', '.btn-farms', function () {
            var row = farmers.row($(this).closest('tr')).data();
            $('#farm_farmer_id').val(row.farmer_id);
            $('#farms-owner').text(row.fullname);
            clearAdminFarm();
            loadAdminFarms(row.farmer_id);
            $('#farmsModal').modal('show');
        });
        $('#admin-farm-clear').on('click', clearAdminFarm);
        $('#admin-farms-table').on('click', '.btn-admin-farm-edit', function () {
            var row = $(this).closest('tr').data('farm');
            $('#admin_farm_id').val(row.farm_id);
            $('#admin_farm_name').val(row.farm_name);
            $('#admin_farm_location').val(row.farm_location);
            $('#admin_farm_distance').val(row.distance_to_mill);
            $('#admin_farm_tons').val(row.estimated_tons);
            $('#admin_farm_last').val(row.last_harvest_date || '');
            $('#admin_farm_status').val(row.status);
        });
        $('#admin-farm-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'farm_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                clearAdminFarm();
                loadAdminFarms(payload.farmer_id);
                farmers.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
            }).fail(fail);
        });
        $('#farmer-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'farmer_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                $('#farmerModal').modal('hide');
                farmers.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
            }).fail(fail);
        });
    }

    if (page === 'requests') {
        var requests = makeTable('#requests-table', 'requests', [
            { data: 'request_id' },
            { data: 'farmer_name' },
            { data: null, render: function (row) { return row.preferred_date + ' ' + time(row.preferred_time); } },
            { data: 'farm_location' },
            { data: 'estimated_ffb_weight' },
            { data: 'requested_truck_type' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function (row) {
                if (row.status !== 'pending') {
                    return row.review_remarks ? '<span class="text-muted">' + $('<div>').text(row.review_remarks).html() + '</span>' : '';
                }
                return '<button class="btn btn-sm btn-success btn-approve" data-id="' + row.request_id + '">Approve</button> ' +
                    '<button class="btn btn-sm btn-danger btn-reject" data-id="' + row.request_id + '">Reject</button>';
            } }
        ]);
        $('#requests-table').on('click', '.btn-approve', function () {
            var id = $(this).data('id');
            Swal.fire({
                icon: 'question',
                title: 'Approve and schedule?',
                text: 'The system will set the harvest date from the 20-day cycle and assign an available driver and truck.',
                showCancelButton: true,
                confirmButtonText: 'Approve'
            }).then(function (result) {
                if (!result.isConfirmed) return;
                post({ action: 'approve_request', request_id: id }).done(function (res) {
                    requests.ajax.reload(null, false);
                    Swal.fire({ icon: res.success ? 'success' : 'warning', title: res.success ? 'Scheduled' : 'Schedule not created', text: res.message });
                }).fail(function (xhr) {
                    requests.ajax.reload(null, false);
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No schedule was created. The request is still pending, so you can approve it again.';
                    Swal.fire({ icon: 'warning', title: 'Schedule not created', text: msg });
                });
            });
        });
        $('#requests-table').on('click', '.btn-reject', function () {
            $('#reject_request_id').val($(this).data('id'));
            $('#reject_remarks').val('');
            $('#rejectModal').modal('show');
        });
        $('#reject-form').on('submit', function (event) {
            event.preventDefault();
            post({ action: 'reject_request', request_id: $('#reject_request_id').val(), remarks: $('#reject_remarks').val() })
                .done(function (res) {
                    $('#rejectModal').modal('hide');
                    requests.ajax.reload(null, false);
                    Swal.fire({ icon: 'success', title: 'Rejected', text: res.message });
                }).fail(fail);
        });
    }

    if (page === 'schedules') {
        var schedules = makeTable('#schedules-table', 'schedules', [
            { data: 'schedule_id' },
            { data: 'farmer_name' },
            { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
            { data: 'driver_name' },
            { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
            { data: 'estimated_volume' },
            { data: 'status', render: badge },
            { data: 'conflict_remarks', defaultContent: '' },
            { data: null, orderable: false, render: function (row) {
                if (row.status === 'completed' || row.status === 'cancelled') return '';
                return '<button class="btn btn-sm btn-primary btn-reassign" data-id="' + row.schedule_id + '">Assign</button> ' +
                    '<button class="btn btn-sm btn-outline-danger btn-cancel" data-id="' + row.schedule_id + '">Cancel</button>';
            } }
        ]);

        $('#schedules-table').on('click', '.btn-reassign', function () {
            var id = $(this).data('id');
            post({ action: 'assignment_options', schedule_id: id }).done(function (res) {
                $('#assign_schedule_id').val(id);
                $('#assign_requested_type').val(res.schedule.requested_truck_type);
                $('#assign-summary').text('Requested truck type: ' + res.schedule.requested_truck_type + '. Harvest volume: ' + res.schedule.estimated_volume + ' t.');
                var $drivers = $('#assign_driver').empty();
                res.drivers.forEach(function (driver) {
                    $drivers.append($('<option>', { value: driver.driver_id, text: driver.fullname + ' (' + driver.availability_status + ')' }));
                });
                var $trucks = $('#assign_truck').empty();
                res.trucks.forEach(function (truck) {
                    $trucks.append($('<option>', {
                        value: truck.truck_id,
                        text: truck.plate_number + ' · ' + truck.truck_type + ' · ' + truck.capacity_tons + ' t',
                        'data-type': truck.truck_type
                    }));
                });
                $drivers.val(String(res.schedule.driver_id));
                $trucks.val(String(res.schedule.truck_id));
                $('#assignModal').modal('show');
            }).fail(fail);
        });

        $('#assign-form').on('submit', function (event) {
            event.preventDefault();
            var selectedType = $('#assign_truck option:selected').data('type') || '';
            var requested = $('#assign_requested_type').val();
            var save = function () {
                post({
                    action: 'reassign',
                    schedule_id: $('#assign_schedule_id').val(),
                    driver_id: $('#assign_driver').val(),
                    truck_id: $('#assign_truck').val()
                }).done(function (res) {
                    $('#assignModal').modal('hide');
                    schedules.ajax.reload(null, false);
                    Swal.fire({ icon: res.success ? 'success' : 'warning', title: res.success ? 'Assignment saved' : 'Not assigned', text: res.message });
                }).fail(function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'The assignment was not changed. You can try again.';
                    Swal.fire({ icon: 'warning', title: 'Not assigned', text: msg });
                });
            };
            if (selectedType && requested && String(selectedType).toLowerCase() !== String(requested).toLowerCase()) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Truck type differs',
                    text: 'The farmer requested a ' + requested + '. Assign this ' + selectedType + ' anyway?',
                    showCancelButton: true,
                    confirmButtonText: 'Assign anyway'
                }).then(function (result) { if (result.isConfirmed) save(); });
                return;
            }
            save();
        });

        $('#schedules-table').on('click', '.btn-cancel', function () {
            var id = $(this).data('id');
            Swal.fire({
                title: 'Cancel this schedule?',
                input: 'text',
                inputPlaceholder: 'Reason',
                showCancelButton: true,
                confirmButtonText: 'Cancel schedule',
                inputValidator: function (value) { if (!value) return 'A reason is required.'; }
            }).then(function (result) {
                if (!result.isConfirmed) return;
                post({ action: 'cancel_schedule', schedule_id: id, remarks: result.value }).done(function (res) {
                    schedules.ajax.reload(null, false);
                    Swal.fire({ icon: 'success', title: 'Cancelled', text: res.message });
                }).fail(fail);
            });
        });
    }

    if (page === 'drivers') {
        makeTable('#drivers-table', 'drivers', [
            { data: 'fullname' },
            { data: 'email' },
            { data: 'contact_no' },
            { data: 'account_status', render: badge },
            { data: 'trips_this_month' },
            { data: null, orderable: false, render: function (row) {
                var options = ['available', 'assigned', 'unavailable', 'inactive'].map(function (status) {
                    return '<option value="' + status + '"' + (status === row.availability_status ? ' selected' : '') + '>' + status.replace('_', ' ') + '</option>';
                }).join('');
                return '<select class="form-control form-control-sm driver-status" data-id="' + row.driver_id + '">' + options + '</select>';
            } }
        ]);
        $('#drivers-table').on('change', '.driver-status', function () {
            var $select = $(this);
            post({ action: 'driver_availability', driver_id: $select.data('id'), availability_status: $select.val() })
                .done(function (res) { Swal.fire({ icon: 'success', title: 'Updated', text: res.message }); })
                .fail(function (xhr) { fail(xhr); $('#drivers-table').DataTable().ajax.reload(null, false); });
        });
    }

    if (page === 'trucks') {
        var trucks = makeTable('#trucks-table', 'trucks', [
            { data: 'plate_number' },
            { data: 'truck_type' },
            { data: 'capacity_tons' },
            { data: 'last_maintenance', defaultContent: '' },
            { data: 'total_trips' },
            { data: 'availability_status', render: badge },
            { data: null, orderable: false, render: function (row) {
                return '<button class="btn btn-sm btn-primary btn-truck-edit">Edit</button> ' +
                    '<button class="btn btn-sm btn-outline-secondary btn-maint" data-id="' + row.truck_id + '">History</button>';
            } }
        ]);
        function fillTruck(row) {
            $('#truck_id').val(row ? row.truck_id : 0);
            $('#plate_number').val(row ? row.plate_number : '');
            $('#truck_type').val(row ? row.truck_type : '');
            $('#capacity_tons').val(row ? row.capacity_tons : '');
            $('#last_maintenance').val(row && row.last_maintenance ? row.last_maintenance : '');
            $('#truck_status').val(row ? row.availability_status : 'available');
            $('#truckModal').modal('show');
        }
        $('#btn-truck-add').on('click', function () { fillTruck(null); });
        $('#trucks-table').on('click', '.btn-truck-edit', function () {
            fillTruck(trucks.row($(this).closest('tr')).data());
        });
        $('#truck-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'truck_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                $('#truckModal').modal('hide');
                trucks.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
            }).fail(fail);
        });
        function loadHistory(id) {
            post({ action: 'maintenance', truck_id: id }).done(function (res) {
                var $body = $('#maintenance-table tbody').empty();
                if (!res.data.length) {
                    $body.append('<tr><td colspan="3" class="text-muted">No maintenance records.</td></tr>');
                }
                res.data.forEach(function (item) {
                    $body.append('<tr><td>' + item.maintenance_date + '</td><td>' + $('<div>').text(item.description).html() + '</td><td>' + $('<div>').text(item.recorded_by || '').html() + '</td></tr>');
                });
            }).fail(fail);
        }
        $('#trucks-table').on('click', '.btn-maint', function () {
            var id = $(this).data('id');
            $('#maintenance_truck_id').val(id);
            $('#maintenance_date, #maintenance_description').val('');
            loadHistory(id);
            $('#maintenanceModal').modal('show');
        });
        $('#maintenance-form').on('submit', function (event) {
            event.preventDefault();
            post({
                action: 'maintenance_save',
                truck_id: $('#maintenance_truck_id').val(),
                maintenance_date: $('#maintenance_date').val(),
                description: $('#maintenance_description').val()
            }).done(function (res) {
                loadHistory($('#maintenance_truck_id').val());
                trucks.ajax.reload(null, false);
                $('#maintenance_description').val('');
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
            }).fail(fail);
        });
    }

    if (page === 'deliveries') {
        var deliveries = makeTable('#deliveries-table', 'deliveries', [
            { data: 'delivery_id' },
            { data: 'farmer_name' },
            { data: 'driver_name' },
            { data: 'plate_number' },
            { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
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
                if (!res.data.length) html = '<p class="text-muted mb-0">No tracking records.</p>';
                res.data.forEach(function (item) {
                    html += '<div class="mb-3"><div>' + badge(item.status) + ' <span class="text-muted">' + clock(item.updated_at) + '</span></div><div>' + $('<div>').text(item.remarks || '').html() + '</div><small class="text-muted">' + $('<div>').text(item.updated_by || '').html() + '</small></div>';
                });
                $('#track-body').html(html);
                $('#trackModal').modal('show');
            }).fail(fail);
        });
    }

    if (page === 'tickets') {
        var tickets = makeTable('#tickets-table', 'tickets', [
            { data: 'ticket_number' },
            { data: 'farmer_name' },
            { data: 'grade_class', defaultContent: '' },
            { data: 'net_weight' },
            { data: 'net_payable', defaultContent: '' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function () { return '<button class="btn btn-sm btn-outline-primary btn-ticket">View</button>'; } }
        ]);
        $('#tickets-table').on('click', '.btn-ticket', function () {
            var row = tickets.row($(this).closest('tr')).data();
            var lines = [
                ['Ticket', row.ticket_number],
                ['Registered', clock(row.date_time_registered)],
                ['Farmer', row.farmer_name],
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
                ['Incentives', row.total_incentives || ''],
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
            { data: null, render: function (row) { return row.recipient + ' (' + row.role + ')'; } },
            { data: 'notif_type', render: function (v) { return badge(v); } },
            { data: 'message' },
            { data: 'status', render: badge },
            { data: null, orderable: false, render: function (row) {
                var read = row.status === 'unread' && row.role === 'admin'
                    ? '<button class="btn btn-sm btn-outline-primary btn-note-read" data-id="' + row.notification_id + '">Read</button> '
                    : '';
                return read + '<button class="btn btn-sm btn-outline-danger btn-note-del" data-id="' + row.notification_id + '">Delete</button>';
            } }
        ]);
        $('#notifications-table').on('click', '.btn-note-read', function () {
            post({ action: 'notification_read', notification_id: $(this).data('id') }).done(function (res) {
                setUnread(res.unread);
                notes.ajax.reload(null, false);
            }).fail(fail);
        });
        $('#notifications-table').on('click', '.btn-note-del', function () {
            var id = $(this).data('id');
            Swal.fire({ title: 'Delete this notification?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' })
                .then(function (result) {
                    if (!result.isConfirmed) return;
                    post({ action: 'notification_delete', notification_id: id }).done(function (res) {
                        setUnread(res.unread);
                        notes.ajax.reload(null, false);
                    }).fail(fail);
                });
        });
        $('#btn-read-all').on('click', function () {
            post({ action: 'notifications_read_all' }).done(function (res) {
                setUnread(0);
                notes.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Updated', text: res.message });
            }).fail(fail);
        });
    }

    if (page === 'reports') {
        var reportColumns = {
            farmers: [
                { title: 'Name', data: 'fullname' }, { title: 'Email', data: 'email' }, { title: 'Contact', data: 'contact_no' },
                { title: 'Farm', data: 'farm_name' }, { title: 'Location', data: 'farm_location' }, { title: 'Km', data: 'distance_to_mill' }, { title: 'Tons', data: 'estimated_tons' },
                { title: 'Last harvest', data: 'last_harvest_date' }, { title: 'Next harvest', data: 'next_harvest_date' },
                { title: 'Farm status', data: 'farm_status' }, { title: 'Account', data: 'status' }
            ],
            hauling: [
                { title: 'Schedule', data: 'schedule_id' }, { title: 'Request', data: 'request_id' }, { title: 'Farmer', data: 'farmer_name' },
                { title: 'Location', data: 'farm_location' }, { title: 'Date', data: 'hauling_date' }, { title: 'Time', data: 'hauling_time' },
                { title: 'Tons', data: 'estimated_volume' }, { title: 'Km', data: 'distance_to_mill' }, { title: 'Driver', data: 'driver_name' },
                { title: 'Plate', data: 'plate_number' }, { title: 'Truck', data: 'truck_type' }, { title: 'Schedule', data: 'schedule_status' },
                { title: 'Departure', data: 'departure_time' }, { title: 'ETA', data: 'estimated_arrival' }, { title: 'Arrival', data: 'actual_arrival' },
                { title: 'Delivery', data: 'delivery_status' }
            ],
            assignments: [
                { title: 'Driver', data: 'driver_name' }, { title: 'Contact', data: 'contact_no' }, { title: 'Availability', data: 'availability_status' },
                { title: 'Date', data: 'hauling_date' }, { title: 'Time', data: 'hauling_time' }, { title: 'Farmer', data: 'farmer_name' },
                { title: 'Location', data: 'farm_location' }, { title: 'Plate', data: 'plate_number' }, { title: 'Assignment', data: 'assignment_status' }
            ],
            tickets: [
                { title: 'Ticket', data: 'ticket_number' }, { title: 'Registered', data: 'date_time_registered' }, { title: 'Farmer', data: 'farmer_name' },
                { title: 'Plate', data: 'plate_number' }, { title: 'Type', data: 'truck_type' }, { title: 'Farm', data: 'farm_location' },
                { title: 'Harvested', data: 'date_harvested' }, { title: 'Grade', data: 'grade_class' }, { title: 'Gross', data: 'gross_weight' },
                { title: 'Tare', data: 'tare_weight' }, { title: 'Net', data: 'net_weight' }, { title: 'Km', data: 'distance' },
                { title: 'Price/kg', data: 'ffb_price_per_kg' }, { title: 'Gross pay', data: 'gross_payment' }, { title: 'Incentives', data: 'total_incentives' },
                { title: 'Deductions', data: 'total_deductions' }, { title: 'Net payable', data: 'net_payable' }, { title: 'Status', data: 'status' }
            ],
            drivers: [
                { title: 'Name', data: 'fullname' }, { title: 'Email', data: 'email' }, { title: 'Contact', data: 'contact_no' },
                { title: 'Availability', data: 'availability_status' }, { title: 'Trips this month', data: 'trips_this_month' }, { title: 'Account', data: 'account_status' }
            ],
            trucks: [
                { title: 'Plate', data: 'plate_number' }, { title: 'Type', data: 'truck_type' }, { title: 'Capacity', data: 'capacity_tons' },
                { title: 'Last maintenance', data: 'last_maintenance' }, { title: 'Trips', data: 'total_trips' }, { title: 'Status', data: 'availability_status' }
            ]
        };
        var dateHints = {
            farmers: 'Dates filter by the day the farm record was created. Each farm is one row. Search filters the rows on this page.',
            hauling: 'Dates filter by the hauling date. Search filters the rows on this page.',
            assignments: 'Dates filter by the assignment trip date. Search filters the rows on this page.',
            tickets: 'Dates filter by the day the scale ticket was recorded. Search filters the rows on this page.',
            drivers: 'Dates filter by the day the driver record was created. Search filters the rows on this page.',
            trucks: 'Dates filter by the day the truck record was created. Search filters the rows on this page.'
        };
        var reportTable = null;
        function loadReport() {
            $('#date-hint').text(dateHints[$('#report-type').val()] || '');
            var type = $('#report-type').val();
            if (reportTable) {
                reportTable.destroy();
                $('#report-table').empty();
            }
            reportTable = $('#report-table').DataTable({
                processing: true,
                pageLength: 25,
                scrollX: true,
                columns: reportColumns[type],
                ajax: {
                    url: API,
                    type: 'POST',
                    data: function (d) {
                        d.csrf = CSRF;
                        d.action = 'report';
                        d.report = type;
                        d.date_from = $('#date-from').val();
                        d.date_to = $('#date-to').val();
                    },
                    dataSrc: function (json) {
                        if (!json.success) {
                            Swal.fire({ icon: 'warning', title: 'Report', text: json.message || 'The report could not be generated.' });
                            return [];
                        }
                        return json.data || [];
                    },
                    error: fail
                }
            });
        }
        $('#report-filters').on('submit', function (event) {
            event.preventDefault();
            loadReport();
        });
        $('#btn-print').on('click', function () {
            if (!reportTable) {
                return;
            }
            var from = $('#date-from').val();
            var to = $('#date-to').val();
            var range = (from || to) ? ' (' + (from || 'start') + ' to ' + (to || 'end') + ')' : '';
            $('#print-title').text($('#report-type option:selected').text() + range);
            var length = reportTable.page.len();
            reportTable.page.len(-1).draw(false);
            var restore = function () {
                window.removeEventListener('afterprint', restore);
                reportTable.page.len(length).draw(false);
            };
            window.addEventListener('afterprint', restore);
            window.print();
        });
        loadReport();
    }

    if (page === 'settings') {
        $('#settings-form').on('submit', function (event) {
            event.preventDefault();
            var payload = { action: 'settings_save' };
            $(this).serializeArray().forEach(function (item) { payload[item.name] = item.value; });
            post(payload).done(function (res) {
                Swal.fire({ icon: 'success', title: 'Rates saved', text: res.message });
            }).fail(fail);
        });
    }
})(jQuery);
