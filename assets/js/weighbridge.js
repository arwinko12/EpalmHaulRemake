(function ($) {
    var API = $('meta[name="api"]').attr('content');
    var CSRF = $('meta[name="csrf-token"]').attr('content');
    var page = document.body.dataset.page;

    function fail(xhr) {
        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'The action could not be completed.';
        Swal.fire({ icon: xhr.status === 422 ? 'warning' : 'error', title: xhr.status === 422 ? 'Check the ticket' : 'Unable to continue', text: msg });
    }

    function post(data) {
        data.csrf = CSRF;
        return $.ajax({ url: API, method: 'POST', dataType: 'json', data: data });
    }

    function badge(status) {
        var map = { scheduled: 'primary', in_transit: 'info', arrived: 'warning', completed: 'success', cancelled: 'secondary', draft: 'secondary', computed: 'info', sent: 'success', unread: 'warning', read: 'secondary' };
        return '<span class="badge badge-' + (map[status] || 'secondary') + '">' + String(status || '').replace(/_/g, ' ') + '</span>';
    }

    function clock(value) { return value ? String(value).substring(0, 16).replace('T', ' ') : ''; }
    function time(value) { return value ? String(value).substring(0, 5) : ''; }
    function setUnread(count) {
        $('#nav-unread').text(count > 0 ? count : '');
        $('#side-unread').text(count > 0 ? count : '');
    }

    function printHref(ticketId) {
        return API.replace(/\/ajax\/weighbridge\.php$/, '/weighbridge/print.php') + '?id=' + encodeURIComponent(ticketId);
    }

    function weightValue(raw) {
        var value = String(raw || '').trim();
        if (!/^\d+(\.\d{1,2})?$/.test(value)) return null;
        var number = Math.round(parseFloat(value) * 100);
        return number > 0 ? number : null;
    }

    function localNet() {
        var gross = weightValue($('#gross_weight').val());
        var tare = weightValue($('#tare_weight').val());
        var valid = gross !== null && tare !== null && tare < gross;
        $('#gross_weight, #tare_weight').removeClass('is-invalid');
        if (!valid) {
            $('#net_weight').val('');
            if ($('#gross_weight').val() !== '' && gross === null) $('#gross_weight').addClass('is-invalid');
            if ($('#tare_weight').val() !== '' && (tare === null || (gross !== null && tare >= gross))) $('#tare_weight').addClass('is-invalid');
            return null;
        }
        var net = ((gross - tare) / 100).toFixed(2);
        $('#net_weight').val(net);
        return net;
    }

    function linesTable(lines) {
        var html = '<table class="table table-sm mb-0">';
        lines.forEach(function (line) {
            html += '<tr><th style="width:34%">' + line[0] + '</th><td>' + $('<div>').text(line[1] == null ? '' : line[1]).html() + '</td></tr>';
        });
        return html + '</table>';
    }

    function showTicket(row) {
        $('#view-ticket-body').html(linesTable([
            ['Ticket', row.ticket_number],
            ['Farmer', row.farmer_name],
            ['Farm', row.farm_name || row.farm_location],
            ['Driver', row.driver_name],
            ['Truck', (row.plate_number || '') + ' · ' + (row.truck_type || '')],
            ['Date harvested', row.date_harvested || ''],
            ['Grade', row.grade_class || ''],
            ['Gross kg', row.gross_weight],
            ['Tare kg', row.tare_weight],
            ['Net kg', row.net_weight],
            ['Weighbridge operator', row.weighed_by || ''],
            ['Date recorded', clock(row.date_recorded || row.date_time_registered)],
            ['Status', String(row.status || row.ticket_status || '').replace(/_/g, ' ')]
        ]));
        $('#view-ticket-print').attr('href', printHref(row.ticket_id));
        $('#viewTicketModal').modal('show');
    }

    function showDelivery(row) {
        $('#view-delivery-body').html(linesTable([
            ['Delivery', row.delivery_id],
            ['Schedule', row.schedule_id],
            ['Haul', (row.hauling_date || '') + ' ' + time(row.hauling_time || '')],
            ['Status', String(row.delivery_status || '').replace(/_/g, ' ')],
            ['Arrival', clock(row.actual_arrival)],
            ['Farmer', row.farmer_name],
            ['Farm', row.farm_name || row.farm_location],
            ['Driver', row.driver_name],
            ['Truck', (row.plate_number || '') + ' · ' + (row.truck_type || '')],
            ['Ticket', row.ticket_number || ''],
            ['Net kg', row.net_weight || row.net_weight_kg || '']
        ]));
        $('#viewDeliveryModal').modal('show');
    }

    function ticketButtons(row) {
        if (!row.ticket_id) return '';
        return '<button type="button" class="btn btn-sm btn-outline-primary btn-view-ticket">View</button> '
            + '<a class="btn btn-sm btn-outline-secondary" target="_blank" href="' + printHref(row.ticket_id) + '">Print</a> '
            + '<button type="button" class="btn btn-sm btn-outline-info btn-view-delivery">Delivery</button>';
    }

    $(document).on('click', '.btn-view-ticket', function () {
        var row = $(this).closest('table').DataTable().row($(this).closest('tr')).data();
        if (row) showTicket(row);
    });
    $(document).on('click', '.btn-view-delivery', function () {
        var row = $(this).closest('table').DataTable().row($(this).closest('tr')).data();
        if (row) showDelivery(row);
    });

    function showBreakdown(pay) {
        var lines = [
            ['Net weight (kg)', pay.net_weight],
            ['Price per kg', pay.ffb_price_per_kg],
            ['Gross payment', pay.gross_payment],
            ['Loyalty bonus', pay.loyalty_bonus],
            ['Quality bonus', pay.quality_bonus],
            ['Total incentives', pay.total_incentives],
            ['Haulage rate / ton / km', pay.haulage_rate_per_ton_per_km],
            ['Delivery tons', pay.delivery_tons],
            ['Distance km', pay.distance_km],
            ['Haulage deduction', pay.haulage_deduction],
            ['Total deductions', pay.total_deductions],
            ['Net payable', pay.net_payable]
        ];
        var html = '';
        lines.forEach(function (line) {
            html += '<tr><th>' + line[0] + '</th><td>' + $('<div>').text(line[1]).html() + '</td></tr>';
        });
        $('#breakdown-table').html(html);
        $('#breakdown').removeClass('d-none');
    }

    function formPayload(action) {
        var payload = { action: action };
        $('#ticket-form').serializeArray().forEach(function (item) { payload[item.name] = item.value; });
        return payload;
    }

    if (page === 'deliveries') {
        var deliveries = $('#deliveries-table').DataTable({
            processing: true, pageLength: 10, autoWidth: false, order: [],
            ajax: {
                url: API, type: 'POST',
                data: function (d) { d.csrf = CSRF; d.action = 'deliveries'; },
                dataSrc: function (json) { return json.data || []; },
                error: fail
            },
            columns: [
                { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
                { data: 'farmer_name' },
                { data: 'driver_name' },
                { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
                { data: 'farm_location' },
                { data: 'delivery_status', render: badge },
                { data: 'actual_arrival', render: clock, defaultContent: '' },
                { data: null, orderable: false, render: function (row) {
                    var html = row.actual_arrival ? '' : '<button class="btn btn-sm btn-success btn-arrive" data-id="' + row.delivery_id + '">Record arrival</button>';
                    if (row.ticket_id) {
                        html += (html ? ' ' : '') + '<button type="button" class="btn btn-sm btn-outline-primary btn-view-ticket">View ticket</button>';
                    }
                    return html;
                } }
            ]
        });
        $('#deliveries-table').on('click', '.btn-arrive', function () {
            var id = $(this).data('id');
            Swal.fire({ title: 'Record this truck arrival?', icon: 'question', showCancelButton: true, confirmButtonText: 'Record' })
                .then(function (result) {
                    if (!result.isConfirmed) return;
                    post({ action: 'arrival', delivery_id: id }).done(function (res) {
                        deliveries.ajax.reload(null, false);
                        Swal.fire({ icon: 'success', title: 'Arrival recorded', text: res.message });
                    }).fail(fail);
                });
        });
    }

    if (page === 'tickets') {
        var open = $('#open-table').DataTable({
            processing: true, pageLength: 10, autoWidth: false, order: [],
            ajax: {
                url: API, type: 'POST',
                data: function (d) { d.csrf = CSRF; d.action = 'deliveries'; },
                dataSrc: function (json) { return json.data || []; },
                error: fail
            },
            columns: [
                { data: null, render: function (row) { return row.hauling_date + ' ' + time(row.hauling_time); } },
                { data: 'farmer_name' },
                { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
                { data: 'distance_to_mill' },
                { data: 'actual_arrival', render: clock, defaultContent: '' },
                { data: 'ticket_number', defaultContent: '' },
                { data: null, orderable: false, render: function (row) {
                    if (!row.actual_arrival) return '<span class="text-muted">Record arrival first</span>';
                    var label = row.ticket_id ? 'Edit' : 'Create ticket';
                    var html = '<button class="btn btn-sm btn-primary btn-ticket">' + label + '</button>';
                    if (row.ticket_status === 'computed') {
                        html += ' <button class="btn btn-sm btn-success btn-send" data-id="' + row.ticket_id + '">Send</button>';
                    }
                    return html;
                } }
            ]
        });

        var recorded = $('#tickets-table').DataTable({
            processing: true, pageLength: 10, autoWidth: false, scrollX: true, order: [],
            ajax: {
                url: API, type: 'POST',
                data: function (d) { d.csrf = CSRF; d.action = 'tickets'; },
                dataSrc: function (json) { return json.data || []; },
                error: fail
            },
            columns: [
                { data: 'ticket_number' },
                { data: 'farmer_name' },
                { data: 'farm_name' },
                { data: 'date_harvested', defaultContent: '' },
                { data: 'grade_class', defaultContent: '' },
                { data: 'gross_weight' },
                { data: 'tare_weight' },
                { data: 'net_weight' },
                { data: 'driver_name' },
                { data: null, render: function (row) { return row.plate_number + ' · ' + row.truck_type; } },
                { data: 'weighed_by', defaultContent: '' },
                { data: 'date_recorded', render: clock },
                { data: null, orderable: false, render: ticketButtons }
            ]
        });

        function fillContext(row) {
            $('#ctx-schedule').text('#' + row.schedule_id + ' · ' + row.hauling_date + ' ' + time(row.hauling_time));
            $('#ctx-farmer').text(row.farmer_name || '');
            var farm = row.farm_name || '';
            if (row.farm_location && row.farm_location !== row.farm_name) {
                farm += (farm ? ' · ' : '') + row.farm_location;
            }
            $('#ctx-farm').text(farm);
            $('#ctx-driver').text(row.driver_name || '');
            $('#ctx-truck').text((row.plate_number || '') + ' · ' + (row.truck_type || ''));
        }

        function openTicket(row) {
            $('#ticket_id').val(row.ticket_id || 0);
            $('#delivery_id').val(row.delivery_id);
            $('#distance').val(row.distance_to_mill);
            $('#date_harvested').val(row.date_harvested || row.harvest_date || row.hauling_date || '');
            $('#grade_class').val(row.grade_class || 'A');
            $('#gross_weight').val(row.ticket_id ? row.gross_weight : '');
            $('#tare_weight').val(row.ticket_id ? row.tare_weight : '');
            $('#gross_weight, #tare_weight').removeClass('is-invalid');
            $('#breakdown').addClass('d-none');
            $('#btn-send').toggleClass('d-none', row.ticket_status !== 'computed').data('id', row.ticket_id || 0);
            fillContext(row);
            localNet();
            if (row.ticket_id) {
                $('#ticket_number').val(row.ticket_number || '');
            } else {
                $('#ticket_number').val('Assigning...');
                post({ action: 'next_ticket_number' }).done(function (res) {
                    if (!$('#ticket_id').val() || $('#ticket_id').val() === '0') {
                        $('#ticket_number').val(res.ticket_number || '');
                    }
                }).fail(function () {
                    $('#ticket_number').val('');
                });
            }
            $('#ticketModal').modal('show');
        }

        $('#open-table').on('click', '.btn-ticket', function () {
            openTicket(open.row($(this).closest('tr')).data());
        });
        $('#gross_weight, #tare_weight').on('input', function () {
            $('#breakdown').addClass('d-none');
            localNet();
        });
        $('#btn-preview').on('click', function () {
            if (!localNet()) {
                Swal.fire({ icon: 'warning', title: 'Check the weights', text: 'Gross and tare must be positive numbers, and tare must be less than gross.' });
                return;
            }
            post(formPayload('preview')).done(function (res) {
                showBreakdown(res.breakdown);
                $('#net_weight').val(res.breakdown.net_weight);
            }).fail(fail);
        });
        $('#ticket-form').on('submit', function (event) {
            event.preventDefault();
            if (!localNet()) {
                Swal.fire({ icon: 'warning', title: 'Check the weights', text: 'Gross and tare must be positive numbers, and tare must be less than gross. Net weight is not saved until it is greater than zero.' });
                return;
            }
            post(formPayload('ticket_save')).done(function (res) {
                if (res.breakdown) showBreakdown(res.breakdown);
                $('#ticket_id').val(res.ticket_id);
                $('#ticket_number').val(res.ticket_number || $('#ticket_number').val());
                $('#net_weight').val(res.net_weight || $('#net_weight').val());
                $('#btn-send').toggleClass('d-none', res.status !== 'computed').data('id', res.ticket_id);
                open.ajax.reload(null, false);
                recorded.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Ticket saved', text: res.message });
            }).fail(fail);
        });
        function send(id) {
            Swal.fire({ title: 'Send this breakdown to the farmer?', icon: 'question', showCancelButton: true, confirmButtonText: 'Send' })
                .then(function (result) {
                    if (!result.isConfirmed) return;
                    post({ action: 'ticket_send', ticket_id: id }).done(function (res) {
                        $('#ticketModal').modal('hide');
                        open.ajax.reload(null, false);
                        recorded.ajax.reload(null, false);
                        Swal.fire({ icon: 'success', title: 'Sent', text: res.message });
                    }).fail(fail);
                });
        }
        $('#open-table').on('click', '.btn-send', function () { send($(this).data('id')); });
        $('#btn-send').on('click', function () { send($(this).data('id')); });
    }

    if (page === 'history') {
        post({ action: 'history' }).done(function (res) {
            $('#delivery-history').DataTable({
                data: res.deliveries || [], pageLength: 10, order: [],
                columns: [
                    { data: 'hauling_date' }, { data: 'farmer_name' }, { data: 'driver_name' }, { data: 'plate_number' },
                    { data: 'departure_time', render: clock, defaultContent: '' },
                    { data: 'actual_arrival', render: clock, defaultContent: '' },
                    { data: 'delivery_status', render: badge },
                    { data: null, orderable: false, render: function (row) {
                        return row.ticket_id ? '<button type="button" class="btn btn-sm btn-outline-primary btn-view-ticket">View ticket</button>' : '';
                    } }
                ]
            });
            $('#ticket-history').DataTable({
                data: res.tickets || [], pageLength: 10, order: [],
                columns: [
                    { data: 'ticket_number' }, { data: 'farmer_name' }, { data: 'net_weight' },
                    { data: 'total_deductions', defaultContent: '' }, { data: 'net_payable', defaultContent: '' },
                    { data: 'status', render: badge },
                    { data: null, orderable: false, render: ticketButtons }
                ]
            });
        }).fail(fail);
    }

    if (page === 'notifications') {
        var notes = $('#notifications-table').DataTable({
            processing: true, pageLength: 10, order: [],
            ajax: {
                url: API, type: 'POST',
                data: function (d) { d.csrf = CSRF; d.action = 'notifications'; },
                dataSrc: function (json) { return json.data || []; },
                error: fail
            },
            columns: [
                { data: 'created_at', render: clock },
                { data: 'notif_type', render: badge },
                { data: 'message' },
                { data: 'status', render: badge },
                { data: null, orderable: false, render: function (row) {
                    return row.status === 'unread' ? '<button class="btn btn-sm btn-outline-primary btn-note-read" data-id="' + row.notification_id + '">Read</button>' : '';
                } }
            ]
        });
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
