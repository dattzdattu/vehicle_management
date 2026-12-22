<?php
// Availability search & driver/vehicle unavailability blocks

function availability_get_buffer_minutes()
{
    $row = db_fetch_one("SELECT setting_value FROM system_settings WHERE organization_id = ? AND setting_key = 'turnaround_buffer_minutes'", 'i', array(org_id()));
    $val = ($row && ctype_digit((string)$row['setting_value'])) ? (int)$row['setting_value'] : 30;
    return max(0, $val);
}

function availability_window_for_booking($booking_row)
{
    $buffer_min = availability_get_buffer_minutes();
    $start = new DateTime($booking_row['pickup_datetime']);
    $start->modify('-' . $buffer_min . ' minutes');

    if (!empty($booking_row['return_datetime'])) {
        $end = new DateTime($booking_row['return_datetime']);
    } else {
        $duration_min = max(30, (int)$booking_row['estimated_duration_min']);
        $end = new DateTime($booking_row['pickup_datetime']);
        $end->modify('+' . $duration_min . ' minutes');
    }
    $end->modify('+' . $buffer_min . ' minutes');

    return array($start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'));
}

function availability_parse_dt($value, $field_name, &$errors)
{
    $raw = trim((string)$value);
    if ($raw === '') {
        $errors[$field_name] = 'This field is required';
        return null;
    }
    $norm = str_replace('T', ' ', $raw);
    if (strlen($norm) === 16) {
        $norm .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $norm);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $norm) {
        $errors[$field_name] = 'Use format YYYY-MM-DD HH:MM:SS';
        return null;
    }
    return $norm;
}

// Returns null if driver is available, otherwise a human-readable reason string
function availability_check_driver($driver_row, $window_start, $window_end, $pickup_date, $ignore_assignment_id = 0)
{
    if (in_array($driver_row['status'], array('suspended', 'inactive'), true)) {
        return 'Driver status is ' . $driver_row['status'];
    }
    if (!empty($driver_row['licence_expiry']) && $driver_row['licence_expiry'] < $pickup_date) {
        return 'Licence expired on ' . $driver_row['licence_expiry'];
    }

    $unavail = db_fetch_one(
        "SELECT id, type, start_datetime, end_datetime, reason FROM driver_unavailability
         WHERE driver_id = ? AND deleted_at IS NULL AND status = 'approved'
           AND start_datetime < ? AND end_datetime > ? LIMIT 1",
        'iss',
        array((int)$driver_row['id'], $window_end, $window_start)
    );
    if ($unavail) {
        return 'On ' . $unavail['type'] . ' (' . $unavail['start_datetime'] . ' to ' . $unavail['end_datetime'] . ')'
            . ($unavail['reason'] ? ': ' . $unavail['reason'] : '');
    }

    $overlap = db_fetch_one(
        "SELECT a.id, a.window_start, a.window_end, b.booking_number
         FROM assignments a JOIN bookings b ON b.id = a.booking_id
         WHERE a.driver_id = ? AND a.id <> ? AND a.status IN ('Pending', 'Accepted')
           AND a.window_start < ? AND a.window_end > ? LIMIT 1",
        'iiss',
        array((int)$driver_row['id'], (int)$ignore_assignment_id, $window_end, $window_start)
    );
    if ($overlap) {
        return 'Overlapping assignment ' . $overlap['booking_number'] . ' (' . $overlap['window_start'] . ' to ' . $overlap['window_end'] . ')';
    }

    return null;
}

// Returns null if vehicle is available, otherwise a human-readable reason string
function availability_check_vehicle($vehicle_row, $window_start, $window_end, $pickup_date, $category_id = null, $passenger_count = 0, $ignore_assignment_id = 0)
{
    if (in_array($vehicle_row['status'], array('under_maintenance', 'retired', 'inactive', 'unavailable'), true)) {
        return 'Vehicle status is ' . $vehicle_row['status'];
    }
    if ($category_id !== null && (int)$vehicle_row['category_id'] !== (int)$category_id) {
        return 'Vehicle category does not match booking';
    }
    if ($passenger_count > 0 && (int)$vehicle_row['seating_capacity'] < (int)$passenger_count) {
        return 'Seating capacity (' . $vehicle_row['seating_capacity'] . ') is less than ' . $passenger_count . ' passengers';
    }

    $expired_doc = db_fetch_one(
        "SELECT document_type, expiry_date FROM vehicle_documents
         WHERE vehicle_id = ? AND deleted_at IS NULL
           AND document_type IN ('insurance', 'permit', 'fitness', 'puc')
           AND expiry_date IS NOT NULL AND expiry_date < ?
         ORDER BY expiry_date ASC LIMIT 1",
        'is',
        array((int)$vehicle_row['id'], $pickup_date)
    );
    if ($expired_doc) {
        return ucfirst($expired_doc['document_type']) . ' expired on ' . $expired_doc['expiry_date'];
    }

    $unavail = db_fetch_one(
        "SELECT id, type, start_datetime, end_datetime, reason FROM vehicle_unavailability
         WHERE vehicle_id = ? AND deleted_at IS NULL
           AND start_datetime < ? AND end_datetime > ? LIMIT 1",
        'iss',
        array((int)$vehicle_row['id'], $window_end, $window_start)
    );
    if ($unavail) {
        return ucfirst($unavail['type']) . ' block (' . $unavail['start_datetime'] . ' to ' . $unavail['end_datetime'] . ')'
            . ($unavail['reason'] ? ': ' . $unavail['reason'] : '');
    }

    $overlap = db_fetch_one(
        "SELECT a.id, a.window_start, a.window_end, b.booking_number
         FROM assignments a JOIN bookings b ON b.id = a.booking_id
         WHERE a.vehicle_id = ? AND a.id <> ? AND a.status IN ('Pending', 'Accepted')
           AND a.window_start < ? AND a.window_end > ? LIMIT 1",
        'iiss',
        array((int)$vehicle_row['id'], (int)$ignore_assignment_id, $window_end, $window_start)
    );
    if ($overlap) {
        return 'Overlapping assignment ' . $overlap['booking_number'] . ' (' . $overlap['window_start'] . ' to ' . $overlap['window_end'] . ')';
    }

    return null;
}

// GET /availability?booking_id=...  OR  ?start_datetime=...&end_datetime=...&category_id=...&passenger_count=...
function availability_handle($request_method)
{
    if ($request_method !== 'GET') {
        fail(405, 'Method not allowed');
    }

    $booking_id = get_param('booking_id');
    $category_id = null;
    $passenger_count = 0;

    if ($booking_id !== '') {
        if (!ctype_digit($booking_id)) {
            fail(422, 'Invalid booking_id');
        }
        $booking = db_fetch_one('SELECT * FROM bookings WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array((int)$booking_id, org_id()));
        if (!$booking) {
            fail(404, 'Booking not found');
        }
        list($window_start, $window_end) = availability_window_for_booking($booking);
        $pickup_date = substr($booking['pickup_datetime'], 0, 10);
        $category_id = (int)$booking['category_id'];
        $passenger_count = (int)$booking['passenger_count'];
    } else {
        $errors = array();
        $window_start = availability_parse_dt(get_param('start_datetime'), 'start_datetime', $errors);
        $window_end = availability_parse_dt(get_param('end_datetime'), 'end_datetime', $errors);
        if (count($errors) > 0) {
            validation_failed($errors);
        }
        if ($window_end <= $window_start) {
            validation_failed(array('end_datetime' => 'Must be after start_datetime'));
        }
        $pickup_date = substr($window_start, 0, 10);
        if (get_param('category_id') !== '' && ctype_digit(get_param('category_id'))) {
            $category_id = (int)get_param('category_id');
        }
        if (get_param('passenger_count') !== '' && ctype_digit(get_param('passenger_count'))) {
            $passenger_count = (int)get_param('passenger_count');
        }
    }

    $drivers = db_fetch_all('SELECT * FROM drivers WHERE organization_id = ? AND deleted_at IS NULL ORDER BY full_name ASC', 'i', array(org_id()));
    $available_drivers = array();
    $unavailable_drivers = array();
    foreach ($drivers as $d) {
        $reason = availability_check_driver($d, $window_start, $window_end, $pickup_date);
        $item = array(
            'id' => (int)$d['id'],
            'full_name' => $d['full_name'],
            'mobile' => $d['mobile'],
            'licence_class' => $d['licence_class'],
            'licence_expiry' => $d['licence_expiry'],
            'status' => $d['status'],
        );
        if ($reason === null) {
            $available_drivers[] = $item;
        } else {
            $item['unavailable_reason'] = $reason;
            $unavailable_drivers[] = $item;
        }
    }

    $vehicles = db_fetch_all(
        'SELECT v.*, vc.name AS category_name FROM vehicles v
         JOIN vehicle_categories vc ON vc.id = v.category_id
         WHERE v.organization_id = ? AND v.deleted_at IS NULL ORDER BY v.registration_number ASC',
        'i',
        array(org_id())
    );
    $available_vehicles = array();
    $unavailable_vehicles = array();
    foreach ($vehicles as $v) {
        $reason = availability_check_vehicle($v, $window_start, $window_end, $pickup_date, $category_id, $passenger_count);
        $item = array(
            'id' => (int)$v['id'],
            'registration_number' => $v['registration_number'],
            'category_id' => (int)$v['category_id'],
            'category_name' => $v['category_name'],
            'make' => $v['make'],
            'model' => $v['model'],
            'seating_capacity' => (int)$v['seating_capacity'],
            'status' => $v['status'],
        );
        if ($reason === null) {
            $available_vehicles[] = $item;
        } else {
            $item['unavailable_reason'] = $reason;
            $unavailable_vehicles[] = $item;
        }
    }

    ok(array(
        'window_start' => $window_start,
        'window_end' => $window_end,
        'available_drivers' => $available_drivers,
        'unavailable_drivers' => $unavailable_drivers,
        'available_vehicles' => $available_vehicles,
        'unavailable_vehicles' => $unavailable_vehicles,
    ));
}

// /drivers/{driver_id}/unavailability[/{block_id}[/approve|reject]]
function driver_unavailability_handle($request_method, $driver_id, $block_id = null, $action = '')
{
    $driver = db_fetch_one('SELECT id FROM drivers WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array((int)$driver_id, org_id()));
    if (!$driver) {
        fail(404, 'Driver not found');
    }

    if ($block_id !== null && $action !== '') {
        if ($request_method !== 'POST' || !in_array($action, array('approve', 'reject'), true)) {
            fail(405, 'Method not allowed');
        }
        $block = db_fetch_one('SELECT * FROM driver_unavailability WHERE id = ? AND driver_id = ? AND deleted_at IS NULL', 'ii', array((int)$block_id, (int)$driver_id));
        if (!$block) {
            fail(404, 'Unavailability record not found');
        }
        $user = auth_require();
        $new_status = $action === 'approve' ? 'approved' : 'rejected';
        db_execute(
            'UPDATE driver_unavailability SET status = ?, approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE id = ?',
            'sii',
            array($new_status, (int)$user['id'], (int)$block_id)
        );
        audit_log($action . '_driver_unavailability', 'driver_unavailability', (int)$block_id, array('driver_id' => (int)$driver_id));
        ok(db_fetch_one('SELECT * FROM driver_unavailability WHERE id = ?', 'i', array((int)$block_id)));
    }

    if ($request_method === 'GET' && $block_id === null) {
        $rows = db_fetch_all('SELECT * FROM driver_unavailability WHERE driver_id = ? AND deleted_at IS NULL ORDER BY start_datetime DESC', 'i', array((int)$driver_id));
        ok($rows);
    } elseif ($request_method === 'POST' && $block_id === null) {
        $user = auth_require();
        $input = get_json_input();
        $errors = array();
        $type = validate_choice($input, 'type', array('leave', 'unavailable'), 'unavailable', $errors);
        $start = availability_parse_dt(read_field($input, 'start_datetime'), 'start_datetime', $errors);
        $end = availability_parse_dt(read_field($input, 'end_datetime'), 'end_datetime', $errors);
        $reason = validate_text($input, 'reason', 255, false, $errors);
        if ($start && $end && $end <= $start) {
            $errors['end_datetime'] = 'Must be after start_datetime';
        }
        if (count($errors) > 0) {
            validation_failed($errors);
        }

        db_execute(
            "INSERT INTO driver_unavailability (organization_id, driver_id, type, start_datetime, end_datetime, reason, status, requested_by, approved_by, approved_at)
             VALUES (?, ?, ?, ?, ?, ?, 'approved', ?, ?, UTC_TIMESTAMP())",
            'iissssii',
            array(org_id(), (int)$driver_id, $type, $start, $end, $reason, (int)$user['id'], (int)$user['id'])
        );
        $id = (int)db_last_id();
        audit_log('create_driver_unavailability', 'driver_unavailability', $id, array('driver_id' => (int)$driver_id));
        ok(db_fetch_one('SELECT * FROM driver_unavailability WHERE id = ?', 'i', array($id)), null, 201);
    } elseif ($request_method === 'DELETE' && $block_id !== null) {
        $block = db_fetch_one('SELECT id FROM driver_unavailability WHERE id = ? AND driver_id = ? AND deleted_at IS NULL', 'ii', array((int)$block_id, (int)$driver_id));
        if (!$block) {
            fail(404, 'Unavailability record not found');
        }
        db_execute('UPDATE driver_unavailability SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array((int)$block_id));
        ok(null, 'Deleted');
    } else {
        fail(405, 'Method not allowed');
    }
}

// /vehicles/{vehicle_id}/unavailability[/{block_id}]
function vehicle_unavailability_handle($request_method, $vehicle_id, $block_id = null)
{
    $vehicle = db_fetch_one('SELECT id FROM vehicles WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array((int)$vehicle_id, org_id()));
    if (!$vehicle) {
        fail(404, 'Vehicle not found');
    }

    if ($request_method === 'GET' && $block_id === null) {
        $rows = db_fetch_all('SELECT * FROM vehicle_unavailability WHERE vehicle_id = ? AND deleted_at IS NULL ORDER BY start_datetime DESC', 'i', array((int)$vehicle_id));
        ok($rows);
    } elseif ($request_method === 'POST' && $block_id === null) {
        $user = auth_require();
        $input = get_json_input();
        $errors = array();
        $type = validate_choice($input, 'type', array('maintenance', 'unavailable'), 'maintenance', $errors);
        $start = availability_parse_dt(read_field($input, 'start_datetime'), 'start_datetime', $errors);
        $end = availability_parse_dt(read_field($input, 'end_datetime'), 'end_datetime', $errors);
        $reason = validate_text($input, 'reason', 255, false, $errors);
        if ($start && $end && $end <= $start) {
            $errors['end_datetime'] = 'Must be after start_datetime';
        }
        if (count($errors) > 0) {
            validation_failed($errors);
        }

        db_execute(
            'INSERT INTO vehicle_unavailability (organization_id, vehicle_id, type, start_datetime, end_datetime, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'iissssi',
            array(org_id(), (int)$vehicle_id, $type, $start, $end, $reason, (int)$user['id'])
        );
        $id = (int)db_last_id();
        audit_log('create_vehicle_unavailability', 'vehicle_unavailability', $id, array('vehicle_id' => (int)$vehicle_id));
        ok(db_fetch_one('SELECT * FROM vehicle_unavailability WHERE id = ?', 'i', array($id)), null, 201);
    } elseif ($request_method === 'DELETE' && $block_id !== null) {
        $block = db_fetch_one('SELECT id FROM vehicle_unavailability WHERE id = ? AND vehicle_id = ? AND deleted_at IS NULL', 'ii', array((int)$block_id, (int)$vehicle_id));
        if (!$block) {
            fail(404, 'Unavailability record not found');
        }
        db_execute('UPDATE vehicle_unavailability SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array((int)$block_id));
        ok(null, 'Deleted');
    } else {
        fail(405, 'Method not allowed');
    }
}

