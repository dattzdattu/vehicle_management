<?php
// Admin live trip monitoring & route playback:
// GET  /admin/active-trips
// GET  /admin/trips
// GET  /admin/trips/{id}
// GET  /admin/trips/{id}/locations
// POST /admin/trips/{id}/correct

function admin_trips_handle($request_method, $resource, $trip_id = null, $action = '')
{
    if ($resource === 'active-trips' && $request_method === 'GET' && $trip_id === null) {
        admin_trips_active();
    }

    if ($resource === 'trips') {
        if ($request_method === 'GET' && $trip_id === null) {
            admin_trips_list();
        } elseif ($request_method === 'GET' && $trip_id !== null && $action === '') {
            admin_trips_get($trip_id);
        } elseif ($request_method === 'GET' && $trip_id !== null && $action === 'locations') {
            admin_trips_locations($trip_id);
        } elseif ($request_method === 'POST' && $trip_id !== null && $action === 'correct') {
            admin_trips_correct($trip_id);
        }
    }

    fail(405, 'Method not allowed');
}

function admin_trips_stale_minutes()
{
    $row = db_fetch_one("SELECT setting_value FROM system_settings WHERE organization_id = ? AND setting_key = 'gps_stale_minutes'", 'i', array(org_id()));
    $val = ($row && ctype_digit((string)$row['setting_value'])) ? (int)$row['setting_value'] : 5;
    return max(1, $val);
}

function admin_trips_find($trip_id)
{
    $row = db_fetch_one('SELECT * FROM trips WHERE id = ? AND organization_id = ?', 'ii', array((int)$trip_id, org_id()));
    if (!$row) {
        fail(404, 'Trip not found');
    }
    return $row;
}

function admin_trips_active()
{
    $stale_min = admin_trips_stale_minutes();
    $rows = db_fetch_all(
        "SELECT t.id, t.booking_id, t.driver_id, t.vehicle_id, t.status,
                t.start_odometer, t.started_at, t.last_lat, t.last_lng, t.last_location_at,
                TIMESTAMPDIFF(MINUTE, t.started_at, UTC_TIMESTAMP()) AS elapsed_minutes,
                CASE
                    WHEN t.status <> 'In Progress' THEN 0
                    WHEN t.last_location_at IS NULL THEN 1
                    WHEN TIMESTAMPDIFF(MINUTE, t.last_location_at, UTC_TIMESTAMP()) > ? THEN 1
                    ELSE 0
                END AS is_gps_stale,
                b.booking_number, b.pickup_datetime, b.pickup_address, b.destination_address,
                b.estimated_distance_km, b.estimated_duration_min,
                c.name AS customer_name,
                COALESCE(cc_sel.mobile, cc_pri.mobile) AS customer_mobile,
                d.full_name AS driver_name, d.mobile AS driver_mobile,
                v.registration_number, v.make, v.model
         FROM trips t
         JOIN bookings b ON b.id = t.booking_id
         JOIN customers c ON c.id = b.customer_id
         LEFT JOIN customer_contacts cc_sel ON cc_sel.id = b.contact_id AND cc_sel.deleted_at IS NULL
         LEFT JOIN customer_contacts cc_pri ON cc_pri.id = (
             SELECT id FROM customer_contacts WHERE customer_id = c.id AND deleted_at IS NULL ORDER BY is_primary DESC, id ASC LIMIT 1
         )
         JOIN drivers d ON d.id = t.driver_id
         JOIN vehicles v ON v.id = t.vehicle_id
         WHERE t.organization_id = ? AND t.status IN ('Reached Pickup', 'In Progress', 'Paused')
         ORDER BY t.id DESC",
        'ii',
        array($stale_min, org_id())
    );

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['booking_id'] = (int)$r['booking_id'];
        $r['driver_id'] = (int)$r['driver_id'];
        $r['vehicle_id'] = (int)$r['vehicle_id'];
        $r['last_lat'] = to_amount($r['last_lat']);
        $r['last_lng'] = to_amount($r['last_lng']);
        $r['elapsed_minutes'] = to_whole_number($r['elapsed_minutes']);
        $r['is_gps_stale'] = (bool)$r['is_gps_stale'];
    }

    ok(array('gps_stale_minutes' => $stale_min, 'active_trips' => $rows));
}

function admin_trips_list()
{
    $page = max(1, (int)get_param('page', '1'));
    $per_page = min(100, max(1, (int)get_param('per_page', '20')));
    $offset = ($page - 1) * $per_page;

    $where = array('t.organization_id = ?');
    $types = 'i';
    $params = array(org_id());

    if (get_param('status') !== '') {
        $where[] = 't.status = ?';
        $types .= 's';
        $params[] = get_param('status');
    }
    if (get_param('driver_id') !== '' && ctype_digit(get_param('driver_id'))) {
        $where[] = 't.driver_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('driver_id');
    }
    if (get_param('vehicle_id') !== '' && ctype_digit(get_param('vehicle_id'))) {
        $where[] = 't.vehicle_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('vehicle_id');
    }
    if (get_param('date_from') !== '') {
        $where[] = 'DATE(b.pickup_datetime) >= ?';
        $types .= 's';
        $params[] = get_param('date_from');
    }
    if (get_param('date_to') !== '') {
        $where[] = 'DATE(b.pickup_datetime) <= ?';
        $types .= 's';
        $params[] = get_param('date_to');
    }
    if (get_param('search') !== '') {
        $like = '%' . get_param('search') . '%';
        $where[] = '(b.booking_number LIKE ? OR d.full_name LIKE ? OR v.registration_number LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_row = db_fetch_one(
        "SELECT COUNT(*) AS total FROM trips t
         JOIN bookings b ON b.id = t.booking_id
         JOIN drivers d ON d.id = t.driver_id
         JOIN vehicles v ON v.id = t.vehicle_id
         WHERE $where_sql",
        $types,
        $params
    );
    $total = $count_row ? (int)$count_row['total'] : 0;

    $list_types = $types . 'ii';
    $list_params = array_merge($params, array($per_page, $offset));
    $rows = db_fetch_all(
        "SELECT t.*, b.booking_number, b.pickup_datetime, b.pickup_address, b.destination_address,
                b.estimated_distance_km, c.name AS customer_name,
                d.full_name AS driver_name, v.registration_number
         FROM trips t
         JOIN bookings b ON b.id = t.booking_id
         JOIN customers c ON c.id = b.customer_id
         JOIN drivers d ON d.id = t.driver_id
         JOIN vehicles v ON v.id = t.vehicle_id
         WHERE $where_sql
         ORDER BY t.id DESC LIMIT ? OFFSET ?",
        $list_types,
        $list_params
    );

    send_list_response($rows, $total, $page, $per_page);
}

function admin_trips_get($trip_id)
{
    $trip = admin_trips_find($trip_id);
    $booking = db_fetch_one(
        'SELECT b.booking_number, b.pickup_datetime, b.return_datetime, b.pickup_address, b.destination_address,
                b.estimated_distance_km, b.estimated_duration_min, b.final_quoted_fare,
                c.id AS customer_id, c.name AS customer_name,
                COALESCE(cc_sel.mobile, cc_pri.mobile) AS customer_mobile,
                COALESCE(cc_sel.email, cc_pri.email) AS customer_email
         FROM bookings b
         JOIN customers c ON c.id = b.customer_id
         LEFT JOIN customer_contacts cc_sel ON cc_sel.id = b.contact_id AND cc_sel.deleted_at IS NULL
         LEFT JOIN customer_contacts cc_pri ON cc_pri.id = (
             SELECT id FROM customer_contacts WHERE customer_id = c.id AND deleted_at IS NULL ORDER BY is_primary DESC, id ASC LIMIT 1
         )
         WHERE b.id = ?',
        'i',
        array((int)$trip['booking_id'])
    );
    if ($booking) {
        $booking['customer_code'] = sprintf('CUS%05d', (int)$booking['customer_id']);
    }
    $driver = db_fetch_one('SELECT id, full_name, mobile FROM drivers WHERE id = ?', 'i', array((int)$trip['driver_id']));
    $vehicle = db_fetch_one('SELECT id, registration_number, make, model FROM vehicles WHERE id = ?', 'i', array((int)$trip['vehicle_id']));
    $logs = db_fetch_all('SELECT id, status, notes, lat, lng, actor_id, recorded_at FROM trip_status_logs WHERE trip_id = ? ORDER BY recorded_at ASC, id ASC', 'i', array((int)$trip_id));
    $audits = db_fetch_all("SELECT id, user_id, action, details, created_at FROM audit_logs WHERE entity = 'trip' AND entity_id = ? ORDER BY id DESC", 'i', array((int)$trip_id));

    ok(array(
        'trip' => $trip,
        'booking' => $booking,
        'driver' => $driver,
        'vehicle' => $vehicle,
        'status_logs' => $logs,
        'audit_history' => $audits,
    ));
}

function admin_trips_locations($trip_id)
{
    admin_trips_find($trip_id);
    $rows = db_fetch_all(
        'SELECT id, lat, lng, accuracy, speed, heading, recorded_at
         FROM trip_locations WHERE trip_id = ? ORDER BY recorded_at ASC, id ASC',
        'i',
        array((int)$trip_id)
    );
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['lat'] = (float)$r['lat'];
        $r['lng'] = (float)$r['lng'];
        $r['accuracy'] = to_amount($r['accuracy']);
        $r['speed'] = to_amount($r['speed']);
        $r['heading'] = to_amount($r['heading']);
    }
    ok($rows);
}

function admin_trips_correct($trip_id)
{
    $user = auth_require();
    $trip = admin_trips_find($trip_id);

    $input = get_json_input();
    $errors = array();
    $reason = validate_text($input, 'reason', 500, true, $errors);
    $start_odo = validate_whole_number($input, 'start_odometer', false, $trip['start_odometer'] !== null ? (string)$trip['start_odometer'] : '', $errors);
    $end_odo = validate_whole_number($input, 'end_odometer', false, $trip['end_odometer'] !== null ? (string)$trip['end_odometer'] : '', $errors);
    $status = validate_choice($input, 'status', array('Assigned', 'Reached Pickup', 'In Progress', 'Paused', 'Completed', 'Cancelled'), $trip['status'], $errors);

    if ($start_odo !== '' && $end_odo !== '' && (int)$end_odo < (int)$start_odo) {
        $errors['end_odometer'] = 'End odometer cannot be less than start odometer';
    }
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $actual_km = ($start_odo !== '' && $end_odo !== '') ? round((int)$end_odo - (int)$start_odo, 2) : $trip['actual_distance_km'];

    db_begin();
    db_execute(
        'UPDATE trips SET start_odometer = ?, end_odometer = ?, actual_distance_km = ?, status = ? WHERE id = ?',
        'iidsi',
        array(
            $start_odo !== '' ? (int)$start_odo : null,
            $end_odo !== '' ? (int)$end_odo : null,
            $actual_km,
            $status,
            (int)$trip_id,
        )
    );
    if ($end_odo !== '') {
        db_execute('UPDATE vehicles SET odometer = ? WHERE id = ?', 'ii', array((int)$end_odo, (int)$trip['vehicle_id']));
    }
    $booking_status_map = array(
        'Assigned' => 'Assigned',
        'Reached Pickup' => 'Assigned',
        'In Progress' => 'In Progress',
        'Paused' => 'In Progress',
        'Completed' => 'Completed',
        'Cancelled' => 'Cancelled',
    );
    if (isset($booking_status_map[$status])) {
        db_execute('UPDATE bookings SET status = ? WHERE id = ?', 'si', array($booking_status_map[$status], (int)$trip['booking_id']));
    }
    audit_log('admin_correct_trip', 'trip', (int)$trip_id, array(
        'reason' => $reason,
        'old' => array('start_odometer' => $trip['start_odometer'], 'end_odometer' => $trip['end_odometer'], 'status' => $trip['status']),
        'new' => array('start_odometer' => $start_odo, 'end_odometer' => $end_odo, 'status' => $status),
    ));
    db_commit();

    admin_trips_get($trip_id);
}

