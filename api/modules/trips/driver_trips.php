<?php
// Driver trip execution & active-trip GPS upload:
// GET  /driver/trips
// GET  /driver/trips/{id}
// POST /driver/trips/{id}/reached-pickup | start | stop-event | pause | resume | complete | cancel | locations

require_once __DIR__ . '/../drivers/driver_app.php';
require_once __DIR__ . '/../bookings/fare_calculator.php';

function driver_trips_handle($request_method, $trip_id = null, $action = '')
{
    list($user, $driver) = driver_app_require_driver();

    if ($request_method === 'GET' && $trip_id === null && $action === '') {
        driver_trips_list($driver);
    } elseif ($request_method === 'GET' && $trip_id !== null && $action === '') {
        driver_trips_get($driver, $trip_id);
    } elseif ($request_method === 'POST' && $trip_id !== null && $action !== '') {
        if ($action === 'reached-pickup') {
            driver_trips_reached_pickup($user, $driver, $trip_id);
        } elseif ($action === 'start') {
            driver_trips_start($user, $driver, $trip_id);
        } elseif ($action === 'stop-event') {
            driver_trips_stop_event($user, $driver, $trip_id);
        } elseif ($action === 'pause') {
            driver_trips_pause($user, $driver, $trip_id);
        } elseif ($action === 'resume') {
            driver_trips_resume($user, $driver, $trip_id);
        } elseif ($action === 'complete') {
            driver_trips_complete($user, $driver, $trip_id);
        } elseif ($action === 'cancel') {
            driver_trips_cancel($user, $driver, $trip_id);
        } elseif ($action === 'locations') {
            driver_trips_upload_locations($driver, $trip_id);
        } else {
            fail(404, 'Not found');
        }
    } else {
        fail(405, 'Method not allowed');
    }
}

function driver_trips_find($driver, $trip_id, $for_update = false)
{
    $lock = $for_update ? ' FOR UPDATE' : '';
    $row = db_fetch_one(
        'SELECT * FROM trips WHERE id = ? AND driver_id = ?' . $lock,
        'ii',
        array((int)$trip_id, (int)$driver['id'])
    );
    if (!$row) {
        fail(404, 'Trip not found');
    }
    return $row;
}

function driver_trips_log_status($trip_id, $status, $notes, $lat, $lng, $actor_id, $recorded_at = null)
{
    $ts = $recorded_at ?: gmdate('Y-m-d H:i:s');
    db_execute(
        'INSERT INTO trip_status_logs (trip_id, status, notes, lat, lng, actor_id, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        'issddis',
        array((int)$trip_id, $status, $notes, $lat, $lng, (int)$actor_id, $ts)
    );
}

function driver_trips_read_coords($input, &$errors)
{
    $lat = fare_validate_coord($input, 'lat', -90, 90, $errors);
    $lng = fare_validate_coord($input, 'lng', -180, 180, $errors);
    return array($lat, $lng);
}

function driver_trips_list($driver)
{
    $status = get_param('status');
    $where = 't.driver_id = ?';
    $types = 'i';
    $params = array((int)$driver['id']);
    if ($status !== '') {
        $where .= ' AND t.status = ?';
        $types .= 's';
        $params[] = $status;
    }

    $rows = db_fetch_all(
        "SELECT t.id, t.booking_id, t.assignment_id, t.vehicle_id, t.status,
                t.start_odometer, t.end_odometer, t.actual_distance_km,
                t.started_at, t.completed_at, t.cancelled_at,
                b.booking_number, b.pickup_datetime, b.return_datetime,
                b.pickup_address, b.destination_address, b.passenger_count,
                c.name AS customer_name,
                COALESCE(cc_sel.mobile, cc_pri.mobile) AS customer_mobile,
                v.registration_number, v.make, v.model
         FROM trips t
         JOIN bookings b ON b.id = t.booking_id
         JOIN customers c ON c.id = b.customer_id
         LEFT JOIN customer_contacts cc_sel ON cc_sel.id = b.contact_id AND cc_sel.deleted_at IS NULL
         LEFT JOIN customer_contacts cc_pri ON cc_pri.id = (
             SELECT id FROM customer_contacts WHERE customer_id = c.id AND deleted_at IS NULL ORDER BY is_primary DESC, id ASC LIMIT 1
         )
         JOIN vehicles v ON v.id = t.vehicle_id
         WHERE $where
         ORDER BY t.id DESC",
        $types,
        $params
    );
    ok($rows);
}

function driver_trips_get($driver, $trip_id)
{
    $trip = driver_trips_find($driver, $trip_id);
    $booking = db_fetch_one(
        'SELECT b.booking_number, b.pickup_datetime, b.return_datetime, b.pickup_address, b.pickup_lat, b.pickup_lng,
                b.destination_address, b.destination_lat, b.destination_lng, b.passenger_count, b.luggage_details,
                b.special_requirements, b.customer_instructions, b.emergency_contact, b.estimated_distance_km,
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
    $vehicle = db_fetch_one('SELECT id, registration_number, make, model, colour, odometer FROM vehicles WHERE id = ?', 'i', array((int)$trip['vehicle_id']));
    $stops = db_fetch_all('SELECT id, stop_order, stop_address, lat, lng, notes FROM booking_stops WHERE booking_id = ? AND deleted_at IS NULL ORDER BY stop_order ASC', 'i', array((int)$trip['booking_id']));
    $logs = db_fetch_all('SELECT id, status, notes, lat, lng, recorded_at FROM trip_status_logs WHERE trip_id = ? ORDER BY recorded_at ASC, id ASC', 'i', array((int)$trip_id));

    ok(array(
        'trip' => $trip,
        'booking' => $booking,
        'vehicle' => $vehicle,
        'stops' => $stops,
        'status_logs' => $logs,
    ));
}

function driver_trips_reached_pickup($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    $notes = validate_text($input, 'notes', 500, false, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $trip = driver_trips_find($driver, $trip_id, true);
    if ($trip['status'] !== 'Assigned') {
        fail(409, 'Trip must be Assigned to mark Reached Pickup (current: ' . $trip['status'] . ')');
    }
    db_execute("UPDATE trips SET status = 'Reached Pickup' WHERE id = ?", 'i', array((int)$trip_id));
    driver_trips_log_status($trip_id, 'Reached Pickup', $notes, $lat, $lng, $user['id']);
    audit_log('trip_reached_pickup', 'trip', (int)$trip_id);
    db_commit();

    driver_trips_get($driver, $trip_id);
}

function driver_trips_start($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    $start_odo = validate_whole_number($input, 'start_odometer', true, null, $errors);
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    $notes = validate_text($input, 'notes', 500, false, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $trip = driver_trips_find($driver, $trip_id, true);
    if (!in_array($trip['status'], array('Assigned', 'Reached Pickup'), true)) {
        fail(409, 'Trip cannot be started from status ' . $trip['status']);
    }
    $booking = db_fetch_one('SELECT status, deleted_at FROM bookings WHERE id = ? FOR UPDATE', 'i', array((int)$trip['booking_id']));
    if (!$booking || $booking['deleted_at'] !== null || $booking['status'] === 'Cancelled') {
        fail(409, 'Cannot start a cancelled booking');
    }
    $active_conflict = db_fetch_one(
        "SELECT id FROM trips WHERE id <> ? AND (driver_id = ? OR vehicle_id = ?) AND status IN ('In Progress', 'Paused') LIMIT 1 FOR UPDATE",
        'iii',
        array((int)$trip_id, (int)$driver['id'], (int)$trip['vehicle_id'])
    );
    if ($active_conflict) {
        fail(409, 'Driver or vehicle already has an active trip in progress');
    }
    $vehicle = db_fetch_one('SELECT odometer FROM vehicles WHERE id = ? FOR UPDATE', 'i', array((int)$trip['vehicle_id']));
    if ($vehicle && $vehicle['odometer'] !== null && (int)$start_odo < (int)$vehicle['odometer']) {
        validation_failed(array('start_odometer' => 'Start odometer cannot be less than vehicle odometer (' . $vehicle['odometer'] . ')'));
    }
    db_execute(
        "UPDATE trips SET status = 'In Progress', start_odometer = ?, started_at = UTC_TIMESTAMP(),
         last_lat = COALESCE(?, last_lat), last_lng = COALESCE(?, last_lng),
         last_location_at = IF(? IS NOT NULL, UTC_TIMESTAMP(), last_location_at)
         WHERE id = ?",
        'iddsi',
        array((int)$start_odo, $lat, $lng, $lat, (int)$trip_id)
    );
    db_execute("UPDATE bookings SET status = 'In Progress' WHERE id = ?", 'i', array((int)$trip['booking_id']));
    driver_trips_log_status($trip_id, 'In Progress', $notes, $lat, $lng, $user['id']);
    audit_log('trip_start', 'trip', (int)$trip_id, array('start_odometer' => (int)$start_odo));
    db_commit();

    driver_trips_get($driver, $trip_id);
}

function driver_trips_stop_event($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    $event = validate_choice($input, 'event', array('reached', 'departed'), null, $errors);
    $stop_id = validate_whole_number($input, 'stop_id', false, '', $errors);
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    $notes = validate_text($input, 'notes', 500, false, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $trip = driver_trips_find($driver, $trip_id);
    if ($trip['status'] !== 'In Progress') {
        fail(409, 'Trip must be In Progress for stop updates');
    }

    $label = 'Stop ' . ucfirst($event) . ($stop_id !== '' ? ' #' . $stop_id : '');
    driver_trips_log_status($trip_id, $label, $notes, $lat, $lng, $user['id']);
    driver_trips_get($driver, $trip_id);
}

function driver_trips_pause($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    $reason = validate_text($input, 'reason', 500, true, $errors);
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $trip = driver_trips_find($driver, $trip_id, true);
    if ($trip['status'] !== 'In Progress') {
        fail(409, 'Only In Progress trips can be paused');
    }
    db_execute("UPDATE trips SET status = 'Paused' WHERE id = ?", 'i', array((int)$trip_id));
    driver_trips_log_status($trip_id, 'Paused', $reason, $lat, $lng, $user['id']);
    audit_log('trip_pause', 'trip', (int)$trip_id, array('reason' => $reason));
    db_commit();

    driver_trips_get($driver, $trip_id);
}

function driver_trips_resume($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    $notes = validate_text($input, 'notes', 500, false, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $trip = driver_trips_find($driver, $trip_id, true);
    if ($trip['status'] !== 'Paused') {
        fail(409, 'Only Paused trips can be resumed');
    }
    db_execute("UPDATE trips SET status = 'In Progress' WHERE id = ?", 'i', array((int)$trip_id));
    driver_trips_log_status($trip_id, 'In Progress', $notes ? $notes : 'Resumed', $lat, $lng, $user['id']);
    audit_log('trip_resume', 'trip', (int)$trip_id);
    db_commit();

    driver_trips_get($driver, $trip_id);
}

function driver_trips_complete($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    $end_odo = validate_whole_number($input, 'end_odometer', true, null, $errors);
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    $notes = validate_text($input, 'notes', 500, false, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $trip = driver_trips_find($driver, $trip_id, true);
    if (!in_array($trip['status'], array('In Progress', 'Paused'), true)) {
        fail(409, 'Only In Progress or Paused trips can be completed');
    }
    if ((int)$end_odo < (int)$trip['start_odometer']) {
        validation_failed(array('end_odometer' => 'End odometer cannot be less than start odometer (' . $trip['start_odometer'] . ')'));
    }

    $actual_km = round((int)$end_odo - (int)$trip['start_odometer'], 2);
    db_execute(
        "UPDATE trips SET status = 'Completed', end_odometer = ?, actual_distance_km = ?,
         completed_at = UTC_TIMESTAMP(), completion_notes = ? WHERE id = ?",
        'idsi',
        array((int)$end_odo, $actual_km, $notes, (int)$trip_id)
    );
    db_execute("UPDATE vehicles SET odometer = ? WHERE id = ?", 'ii', array((int)$end_odo, (int)$trip['vehicle_id']));
    db_execute("UPDATE bookings SET status = 'Completed' WHERE id = ?", 'i', array((int)$trip['booking_id']));
    driver_trips_log_status($trip_id, 'Completed', $notes, $lat, $lng, $user['id']);
    audit_log('trip_complete', 'trip', (int)$trip_id, array('end_odometer' => (int)$end_odo, 'actual_distance_km' => $actual_km));
    db_commit();

    driver_trips_get($driver, $trip_id);
}

function driver_trips_cancel($user, $driver, $trip_id)
{
    $input = get_json_input();
    $errors = array();
    $reason = validate_text($input, 'reason', 500, true, $errors);
    list($lat, $lng) = driver_trips_read_coords($input, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $trip = driver_trips_find($driver, $trip_id, true);
    if (in_array($trip['status'], array('Completed', 'Cancelled'), true)) {
        fail(409, 'Trip is already ' . $trip['status']);
    }
    db_execute(
        "UPDATE trips SET status = 'Cancelled', cancelled_at = UTC_TIMESTAMP(), cancel_reason = ? WHERE id = ?",
        'si',
        array($reason, (int)$trip_id)
    );
    db_execute(
        "UPDATE assignments SET status = 'Cancelled', cancelled_by = ?, cancelled_at = UTC_TIMESTAMP(), cancel_reason = ? WHERE id = ?",
        'isi',
        array((int)$user['id'], $reason, (int)$trip['assignment_id'])
    );
    db_execute("UPDATE bookings SET status = 'Awaiting Assignment' WHERE id = ? AND status NOT IN ('Completed', 'Cancelled')", 'i', array((int)$trip['booking_id']));
    driver_trips_log_status($trip_id, 'Cancelled', $reason, $lat, $lng, $user['id']);
    audit_log('trip_cancel', 'trip', (int)$trip_id, array('reason' => $reason));
    db_commit();

    driver_trips_get($driver, $trip_id);
}

// Accepts single point OR {"locations": [{lat, lng, accuracy, speed, heading, recorded_at}, ...]}
function driver_trips_upload_locations($driver, $trip_id)
{
    $trip = driver_trips_find($driver, $trip_id);
    if ($trip['status'] !== 'In Progress') {
        fail(409, 'GPS tracking is only allowed while trip is In Progress (current: ' . $trip['status'] . ')');
    }

    $input = get_json_input();
    $points = isset($input['locations']) && is_array($input['locations']) ? $input['locations'] : array($input);
    if (count($points) === 0 || count($points) > 100) {
        validation_failed(array('locations' => 'Provide 1 to 100 GPS points'));
    }

    $clean_points = array();
    $errors = array();
    foreach ($points as $idx => $pt) {
        if (!is_array($pt)) {
            continue;
        }
        $pt_errors = array();
        $lat = fare_validate_coord($pt, 'lat', -90, 90, $pt_errors);
        $lng = fare_validate_coord($pt, 'lng', -180, 180, $pt_errors);
        if ($lat === null || $lng === null) {
            $errors['locations.' . $idx] = 'Valid lat and lng are required';
            continue;
        }
        $accuracy = isset($pt['accuracy']) && is_numeric($pt['accuracy']) ? round((float)$pt['accuracy'], 2) : null;
        $speed = isset($pt['speed']) && is_numeric($pt['speed']) ? round((float)$pt['speed'], 2) : null;
        $heading = isset($pt['heading']) && is_numeric($pt['heading']) ? round((float)$pt['heading'], 2) : null;
        $recorded_at = fare_parse_datetime($pt, 'recorded_at', false, $pt_errors);
        if (count($pt_errors) > 0) {
            $errors['locations.' . $idx] = reset($pt_errors);
            continue;
        }
        $clean_points[] = array(
            'lat' => $lat,
            'lng' => $lng,
            'accuracy' => $accuracy,
            'speed' => $speed,
            'heading' => $heading,
            'recorded_at' => $recorded_at ?: gmdate('Y-m-d H:i:s'),
        );
    }

    if (count($errors) > 0 || count($clean_points) === 0) {
        validation_failed($errors ? $errors : array('locations' => 'No valid GPS points'));
    }

    db_begin();
    $latest = null;
    foreach ($clean_points as $p) {
        db_execute(
            'INSERT INTO trip_locations (trip_id, lat, lng, accuracy, speed, heading, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'iddddds',
            array((int)$trip_id, $p['lat'], $p['lng'], $p['accuracy'], $p['speed'], $p['heading'], $p['recorded_at'])
        );
        if ($latest === null || $p['recorded_at'] >= $latest['recorded_at']) {
            $latest = $p;
        }
    }
    if ($latest !== null) {
        db_execute(
            'UPDATE trips SET last_lat = ?, last_lng = ?, last_location_at = ? WHERE id = ? AND (last_location_at IS NULL OR last_location_at <= ?)',
            'ddsis',
            array($latest['lat'], $latest['lng'], $latest['recorded_at'], (int)$trip_id, $latest['recorded_at'])
        );
    }
    db_commit();

    ok(array('saved_count' => count($clean_points), 'last_location' => $latest), null, 201);
}

