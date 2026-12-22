<?php
// Driver mobile app endpoints:
// GET/POST /driver/availability
// GET      /driver/assignments
// POST     /driver/assignments/{id}/accept
// POST     /driver/assignments/{id}/reject

require_once __DIR__ . '/../availability/availability.php';

function driver_app_require_driver()
{
    $user = auth_require();
    $driver = db_fetch_one('SELECT * FROM drivers WHERE user_id = ? AND deleted_at IS NULL', 'i', array((int)$user['id']));
    if (!$driver) {
        fail(403, 'This login is not linked to a driver');
    }
    return array($user, $driver);
}

function driver_app_handle($request_method, $sub_resource, $record_id = null, $action = '')
{
    list($user, $driver) = driver_app_require_driver();

    if ($sub_resource === 'availability') {
        if ($request_method === 'GET' && $record_id === null) {
            $rows = db_fetch_all(
                'SELECT id, type, start_datetime, end_datetime, reason, status, created_at
                 FROM driver_unavailability WHERE driver_id = ? AND deleted_at IS NULL ORDER BY start_datetime DESC',
                'i',
                array((int)$driver['id'])
            );
            ok($rows);
        } elseif ($request_method === 'POST' && $record_id === null) {
            $input = get_json_input();
            $errors = array();
            $type = validate_choice($input, 'type', array('leave', 'unavailable'), 'leave', $errors);
            $start = availability_parse_dt(read_field($input, 'start_datetime'), 'start_datetime', $errors);
            $end = availability_parse_dt(read_field($input, 'end_datetime'), 'end_datetime', $errors);
            $reason = validate_text($input, 'reason', 255, true, $errors);
            if ($start && $end && $end <= $start) {
                $errors['end_datetime'] = 'Must be after start_datetime';
            }
            if (count($errors) > 0) {
                validation_failed($errors);
            }

            db_execute(
                "INSERT INTO driver_unavailability (organization_id, driver_id, type, start_datetime, end_datetime, reason, status, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)",
                'iissssi',
                array(org_id(), (int)$driver['id'], $type, $start, $end, $reason, (int)$user['id'])
            );
            $id = (int)db_last_id();
            audit_log('driver_request_unavailability', 'driver_unavailability', $id, array('driver_id' => (int)$driver['id']));
            ok(db_fetch_one('SELECT id, type, start_datetime, end_datetime, reason, status, created_at FROM driver_unavailability WHERE id = ?', 'i', array($id)), null, 201);
        }
        fail(405, 'Method not allowed');
    }

    if ($sub_resource === 'assignments') {
        if ($request_method === 'GET' && $record_id === null) {
            $status_filter = get_param('status');
            $where = 'a.driver_id = ?';
            $types = 'i';
            $params = array((int)$driver['id']);
            if ($status_filter !== '') {
                $where .= ' AND a.status = ?';
                $types .= 's';
                $params[] = $status_filter;
            }
            $rows = db_fetch_all(
                "SELECT a.id, a.booking_id, a.status, a.driver_fixed_amount, a.assigned_at, a.responded_at, a.rejection_reason,
                        b.booking_number, b.pickup_datetime, b.return_datetime, b.pickup_address, b.destination_address,
                        b.passenger_count, b.luggage_details, b.customer_instructions,
                        c.name AS customer_name,
                        COALESCE(cc_sel.mobile, cc_pri.mobile) AS customer_mobile,
                        v.registration_number, v.make, v.model
                 FROM assignments a
                 JOIN bookings b ON b.id = a.booking_id
                 JOIN customers c ON c.id = b.customer_id
                 LEFT JOIN customer_contacts cc_sel ON cc_sel.id = b.contact_id AND cc_sel.deleted_at IS NULL
                 LEFT JOIN customer_contacts cc_pri ON cc_pri.id = (
                     SELECT id FROM customer_contacts WHERE customer_id = c.id AND deleted_at IS NULL ORDER BY is_primary DESC, id ASC LIMIT 1
                 )
                 JOIN vehicles v ON v.id = a.vehicle_id
                 WHERE $where
                 ORDER BY a.id DESC",
                $types,
                $params
            );
            ok($rows);
        }

        if ($request_method === 'POST' && $record_id !== null && $action === 'accept') {
            driver_app_accept($user, $driver, $record_id);
        } elseif ($request_method === 'POST' && $record_id !== null && $action === 'reject') {
            driver_app_reject($user, $driver, $record_id);
        }
        fail(405, 'Method not allowed');
    }

    fail(404, 'Not found');
}

function driver_app_accept($user, $driver, $assignment_id)
{
    db_begin();
    $assignment = db_fetch_one(
        'SELECT * FROM assignments WHERE id = ? AND driver_id = ? FOR UPDATE',
        'ii',
        array((int)$assignment_id, (int)$driver['id'])
    );
    if (!$assignment) {
        fail(404, 'Assignment not found');
    }
    if ($assignment['status'] !== 'Pending') {
        fail(409, 'Only Pending assignments can be accepted (current: ' . $assignment['status'] . ')');
    }
    $booking = db_fetch_one('SELECT status, deleted_at FROM bookings WHERE id = ? FOR UPDATE', 'i', array((int)$assignment['booking_id']));
    if (!$booking || $booking['deleted_at'] !== null || $booking['status'] === 'Cancelled') {
        fail(409, 'Cannot accept an assignment for a cancelled booking');
    }

    db_execute(
        "UPDATE assignments SET status = 'Accepted', responded_at = UTC_TIMESTAMP() WHERE id = ?",
        'i',
        array((int)$assignment_id)
    );
    db_execute(
        "INSERT INTO trips (organization_id, booking_id, assignment_id, driver_id, vehicle_id, status) VALUES (?, ?, ?, ?, ?, 'Assigned')",
        'iiiii',
        array(org_id(), (int)$assignment['booking_id'], (int)$assignment_id, (int)$driver['id'], (int)$assignment['vehicle_id'])
    );
    $trip_id = (int)db_last_id();

    audit_log('driver_accept_assignment', 'assignment', (int)$assignment_id, array('trip_id' => $trip_id, 'driver_id' => (int)$driver['id']));
    db_commit();

    ok(array('assignment_id' => (int)$assignment_id, 'status' => 'Accepted', 'trip_id' => $trip_id));
}

function driver_app_reject($user, $driver, $assignment_id)
{
    $input = get_json_input();
    $errors = array();
    $reason = validate_text($input, 'reason', 500, true, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $assignment = db_fetch_one(
        'SELECT * FROM assignments WHERE id = ? AND driver_id = ? FOR UPDATE',
        'ii',
        array((int)$assignment_id, (int)$driver['id'])
    );
    if (!$assignment) {
        fail(404, 'Assignment not found');
    }
    if ($assignment['status'] !== 'Pending') {
        fail(409, 'Only Pending assignments can be rejected (current: ' . $assignment['status'] . ')');
    }

    db_execute(
        "UPDATE assignments SET status = 'Rejected', responded_at = UTC_TIMESTAMP(), rejection_reason = ? WHERE id = ?",
        'si',
        array($reason, (int)$assignment_id)
    );
    db_execute(
        "UPDATE bookings SET status = 'Awaiting Assignment' WHERE id = ? AND status = 'Assigned'",
        'i',
        array((int)$assignment['booking_id'])
    );

    audit_log('driver_reject_assignment', 'assignment', (int)$assignment_id, array('booking_id' => (int)$assignment['booking_id'], 'reason' => $reason));
    db_commit();

    ok(array('assignment_id' => (int)$assignment_id, 'status' => 'Rejected', 'booking_status' => 'Awaiting Assignment'));
}

