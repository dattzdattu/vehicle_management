<?php
// Booking driver & vehicle assignment engine:
// GET  /bookings/{id}/assignments
// POST /bookings/{id}/assign
// POST /bookings/{id}/reassign
// POST /bookings/{id}/cancel-assignment

require_once __DIR__ . '/../availability/availability.php';

function assignments_handle($request_method, $booking_id, $action)
{
    $booking = db_fetch_one('SELECT * FROM bookings WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array((int)$booking_id, org_id()));
    if (!$booking) {
        fail(404, 'Booking not found');
    }

    if ($action === 'assignments' && $request_method === 'GET') {
        $rows = db_fetch_all(
            'SELECT a.*, d.full_name AS driver_name, d.mobile AS driver_mobile,
                    v.registration_number, v.make, v.model
             FROM assignments a
             JOIN drivers d ON d.id = a.driver_id
             JOIN vehicles v ON v.id = a.vehicle_id
             WHERE a.booking_id = ?
             ORDER BY a.id DESC',
            'i',
            array((int)$booking_id)
        );
        ok($rows);
    } elseif ($action === 'assign' && $request_method === 'POST') {
        assignments_assign($booking);
    } elseif ($action === 'reassign' && $request_method === 'POST') {
        assignments_reassign($booking);
    } elseif ($action === 'cancel-assignment' && $request_method === 'POST') {
        assignments_cancel($booking);
    } else {
        fail(405, 'Method not allowed');
    }
}

function assignments_lookup_driver_payment($category_id, $trip_type_id, $pickup_date)
{
    $rule = db_fetch_one(
        "SELECT * FROM driver_payment_rules
         WHERE organization_id = ? AND deleted_at IS NULL AND category_id = ? AND trip_type_id = ?
           AND effective_from <= ? AND COALESCE(effective_to, '9999-12-31') >= ?
         ORDER BY effective_from DESC LIMIT 1",
        'iiiss',
        array(org_id(), (int)$category_id, (int)$trip_type_id, $pickup_date, $pickup_date)
    );
    if (!$rule) {
        return array(null, 0.0, null);
    }
    return array((int)$rule['id'], (float)$rule['amount'], json_encode($rule));
}

function assignments_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'booking_id' => (int)$row['booking_id'],
        'driver_id' => (int)$row['driver_id'],
        'vehicle_id' => (int)$row['vehicle_id'],
        'status' => $row['status'],
        'window_start' => $row['window_start'],
        'window_end' => $row['window_end'],
        'driver_payment_rule_id' => to_whole_number($row['driver_payment_rule_id']),
        'driver_fixed_amount' => to_amount($row['driver_fixed_amount']),
        'assigned_by' => (int)$row['assigned_by'],
        'assigned_at' => $row['assigned_at'],
        'responded_at' => $row['responded_at'],
        'rejection_reason' => $row['rejection_reason'],
        'cancelled_at' => $row['cancelled_at'],
        'cancel_reason' => $row['cancel_reason'],
    );
}

function assignments_assign($booking)
{
    if (!in_array($booking['status'], array('Confirmed', 'Awaiting Assignment'), true)) {
        fail(409, 'Booking must be Confirmed or Awaiting Assignment before assigning (current: ' . $booking['status'] . ')');
    }

    $input = get_json_input();
    $errors = array();
    $driver_id = validate_record_id($input, 'driver_id', 'drivers', $errors);
    $vehicle_id = validate_record_id($input, 'vehicle_id', 'vehicles', $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    list($window_start, $window_end) = availability_window_for_booking($booking);
    $pickup_date = substr($booking['pickup_datetime'], 0, 10);
    $user = auth_require();

    db_begin();
    // Lock driver, vehicle, and booking rows to prevent simultaneous double-booking
    $driver = db_fetch_one('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL FOR UPDATE', 'i', array((int)$driver_id));
    $vehicle = db_fetch_one('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL FOR UPDATE', 'i', array((int)$vehicle_id));
    $locked_booking = db_fetch_one('SELECT * FROM bookings WHERE id = ? FOR UPDATE', 'i', array((int)$booking['id']));

    $active = db_fetch_one("SELECT id FROM assignments WHERE booking_id = ? AND status IN ('Pending', 'Accepted') LIMIT 1", 'i', array((int)$booking['id']));
    if ($active || !in_array($locked_booking['status'], array('Confirmed', 'Awaiting Assignment'), true)) {
        fail(409, 'Booking already has an active assignment; use reassign instead');
    }

    $driver_reason = availability_check_driver($driver, $window_start, $window_end, $pickup_date);
    if ($driver_reason !== null) {
        fail(409, 'Driver unavailable: ' . $driver_reason);
    }
    $vehicle_reason = availability_check_vehicle($vehicle, $window_start, $window_end, $pickup_date, (int)$booking['category_id'], (int)$booking['passenger_count']);
    if ($vehicle_reason !== null) {
        fail(409, 'Vehicle unavailable: ' . $vehicle_reason);
    }

    list($pay_rule_id, $pay_amount, $pay_snapshot) = assignments_lookup_driver_payment($booking['category_id'], $booking['trip_type_id'], $pickup_date);

    db_execute(
        "INSERT INTO assignments (
            organization_id, booking_id, driver_id, vehicle_id, status, window_start, window_end,
            driver_payment_rule_id, driver_fixed_amount, payment_rule_snapshot_json,
            assigned_by, assigned_at
         ) VALUES (?, ?, ?, ?, 'Pending', ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
        'iiiissidsi',
        array(
            org_id(),
            (int)$booking['id'],
            (int)$driver_id,
            (int)$vehicle_id,
            $window_start,
            $window_end,
            $pay_rule_id,
            $pay_amount,
            $pay_snapshot,
            (int)$user['id'],
        )
    );
    $assignment_id = (int)db_last_id();

    db_execute("UPDATE bookings SET status = 'Assigned' WHERE id = ?", 'i', array((int)$booking['id']));
    audit_log('assign', 'booking', (int)$booking['id'], array('assignment_id' => $assignment_id, 'driver_id' => (int)$driver_id, 'vehicle_id' => (int)$vehicle_id));
    db_commit();

    $row = db_fetch_one('SELECT * FROM assignments WHERE id = ?', 'i', array($assignment_id));
    ok(assignments_format($row), null, 201);
}

function assignments_reassign($booking)
{
    if (in_array($booking['status'], array('In Progress', 'Completed', 'Cancelled'), true)) {
        fail(409, 'Cannot reassign a booking that is ' . $booking['status']);
    }

    $input = get_json_input();
    $errors = array();
    $driver_id = validate_record_id($input, 'driver_id', 'drivers', $errors);
    $vehicle_id = validate_record_id($input, 'vehicle_id', 'vehicles', $errors);
    $reason = validate_text($input, 'reason', 500, true, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    list($window_start, $window_end) = availability_window_for_booking($booking);
    $pickup_date = substr($booking['pickup_datetime'], 0, 10);
    $user = auth_require();

    db_begin();
    $driver = db_fetch_one('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL FOR UPDATE', 'i', array((int)$driver_id));
    $vehicle = db_fetch_one('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL FOR UPDATE', 'i', array((int)$vehicle_id));

    $current = db_fetch_one("SELECT * FROM assignments WHERE booking_id = ? AND status IN ('Pending', 'Accepted') ORDER BY id DESC LIMIT 1 FOR UPDATE", 'i', array((int)$booking['id']));
    $ignore_id = $current ? (int)$current['id'] : 0;

    $driver_reason = availability_check_driver($driver, $window_start, $window_end, $pickup_date, $ignore_id);
    if ($driver_reason !== null) {
        fail(409, 'Driver unavailable: ' . $driver_reason);
    }
    $vehicle_reason = availability_check_vehicle($vehicle, $window_start, $window_end, $pickup_date, (int)$booking['category_id'], (int)$booking['passenger_count'], $ignore_id);
    if ($vehicle_reason !== null) {
        fail(409, 'Vehicle unavailable: ' . $vehicle_reason);
    }

    if ($current) {
        db_execute(
            "UPDATE assignments SET status = 'Reassigned', cancelled_by = ?, cancelled_at = UTC_TIMESTAMP(), cancel_reason = ? WHERE id = ?",
            'isi',
            array((int)$user['id'], $reason, (int)$current['id'])
        );
        db_execute(
            "UPDATE trips SET status = 'Cancelled', cancelled_at = UTC_TIMESTAMP() WHERE assignment_id = ? AND status = 'Assigned'",
            'i',
            array((int)$current['id'])
        );
    }

    list($pay_rule_id, $pay_amount, $pay_snapshot) = assignments_lookup_driver_payment($booking['category_id'], $booking['trip_type_id'], $pickup_date);
    db_execute(
        "INSERT INTO assignments (
            organization_id, booking_id, driver_id, vehicle_id, status, window_start, window_end,
            driver_payment_rule_id, driver_fixed_amount, payment_rule_snapshot_json,
            assigned_by, assigned_at
         ) VALUES (?, ?, ?, ?, 'Pending', ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
        'iiiissidsi',
        array(
            org_id(),
            (int)$booking['id'],
            (int)$driver_id,
            (int)$vehicle_id,
            $window_start,
            $window_end,
            $pay_rule_id,
            $pay_amount,
            $pay_snapshot,
            (int)$user['id'],
        )
    );
    $new_id = (int)db_last_id();

    db_execute("UPDATE bookings SET status = 'Assigned' WHERE id = ?", 'i', array((int)$booking['id']));
    audit_log('reassign', 'booking', (int)$booking['id'], array('old_assignment_id' => $ignore_id, 'new_assignment_id' => $new_id, 'reason' => $reason));
    db_commit();

    $row = db_fetch_one('SELECT * FROM assignments WHERE id = ?', 'i', array($new_id));
    ok(assignments_format($row), null, 201);
}

function assignments_cancel($booking)
{
    if (in_array($booking['status'], array('In Progress', 'Completed', 'Cancelled'), true)) {
        fail(409, 'Cannot cancel assignment when booking is ' . $booking['status']);
    }

    $input = get_json_input();
    $errors = array();
    $reason = validate_text($input, 'reason', 500, true, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $user = auth_require();
    db_begin();
    $current = db_fetch_one("SELECT * FROM assignments WHERE booking_id = ? AND status IN ('Pending', 'Accepted') ORDER BY id DESC LIMIT 1 FOR UPDATE", 'i', array((int)$booking['id']));
    if (!$current) {
        fail(404, 'No active assignment found for this booking');
    }

    db_execute(
        "UPDATE assignments SET status = 'Cancelled', cancelled_by = ?, cancelled_at = UTC_TIMESTAMP(), cancel_reason = ? WHERE id = ?",
        'isi',
        array((int)$user['id'], $reason, (int)$current['id'])
    );
    db_execute(
        "UPDATE trips SET status = 'Cancelled', cancelled_at = UTC_TIMESTAMP() WHERE assignment_id = ? AND status = 'Assigned'",
        'i',
        array((int)$current['id'])
    );
    db_execute("UPDATE bookings SET status = 'Confirmed' WHERE id = ?", 'i', array((int)$booking['id']));
    audit_log('cancel_assignment', 'booking', (int)$booking['id'], array('assignment_id' => (int)$current['id'], 'reason' => $reason));
    db_commit();

    ok(null, 'Assignment cancelled');
}

