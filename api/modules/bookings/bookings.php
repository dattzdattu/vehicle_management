<?php
// Bookings:
// GET/POST /bookings | GET/PUT/PATCH /bookings/{id}
// POST /bookings/{id}/confirm | cancel | duplicate

require_once __DIR__ . '/fare_calculator.php';
require_once __DIR__ . '/../availability/availability.php';

function bookings_handle($request_method, $booking_id, $action = '')
{
    if ($booking_id !== null && $action !== '') {
        if ($action === 'confirm' && $request_method === 'POST') {
            bookings_confirm($booking_id);
        } elseif ($action === 'cancel' && $request_method === 'POST') {
            bookings_cancel($booking_id);
        } elseif ($action === 'duplicate' && $request_method === 'POST') {
            bookings_duplicate($booking_id);
        } else {
            fail(405, 'Method not allowed');
        }
    }

    if ($request_method === 'GET' && $booking_id === null) {
        bookings_list();
    } elseif ($request_method === 'GET' && $booking_id !== null) {
        bookings_get($booking_id);
    } elseif ($request_method === 'POST' && $booking_id === null) {
        bookings_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $booking_id !== null) {
        bookings_update($booking_id);
    } else {
        fail(405, 'Method not allowed');
    }
}

function bookings_find($booking_id)
{
    $row = db_fetch_one('SELECT * FROM bookings WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array((int)$booking_id, org_id()));
    if (!$row) {
        fail(404, 'Booking not found');
    }
    return $row;
}

function bookings_generate_number()
{
    $org_id = org_id();
    $setting = db_fetch_one("SELECT setting_value FROM system_settings WHERE organization_id = ? AND setting_key = 'booking_prefix'", 'i', array($org_id));
    $prefix = ($setting && trim($setting['setting_value']) !== '') ? trim($setting['setting_value']) : 'BKG';
    $year = gmdate('Y');
    $row = db_fetch_one('SELECT COUNT(*) AS cnt FROM bookings WHERE organization_id = ?', 'i', array($org_id));
    $seq = ($row ? (int)$row['cnt'] : 0) + 1;
    return $prefix . '-' . $year . '-' . str_pad((string)$seq, 5, '0', STR_PAD_LEFT);
}

function bookings_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'booking_number' => $row['booking_number'],
        'customer_id' => to_whole_number($row['customer_id']),
        'contact_id' => to_whole_number($row['contact_id']),
        'booking_source' => $row['booking_source'],
        'trip_type_id' => to_whole_number($row['trip_type_id']),
        'category_id' => to_whole_number($row['category_id']),
        'status' => $row['status'],
        'pickup_datetime' => $row['pickup_datetime'],
        'return_datetime' => $row['return_datetime'],
        'package_hours' => to_amount($row['package_hours']),
        'package_km' => to_amount($row['package_km']),
        'pickup_address' => $row['pickup_address'],
        'pickup_lat' => to_amount($row['pickup_lat']),
        'pickup_lng' => to_amount($row['pickup_lng']),
        'destination_address' => $row['destination_address'],
        'destination_lat' => to_amount($row['destination_lat']),
        'destination_lng' => to_amount($row['destination_lng']),
        'flight_train_number' => $row['flight_train_number'],
        'passenger_count' => to_whole_number($row['passenger_count']),
        'luggage_details' => $row['luggage_details'],
        'special_requirements' => $row['special_requirements'],
        'customer_instructions' => $row['customer_instructions'],
        'emergency_contact' => $row['emergency_contact'],
        'estimated_distance_km' => to_amount($row['estimated_distance_km']),
        'estimated_duration_min' => to_whole_number($row['estimated_duration_min']),
        'estimated_fare' => to_amount($row['estimated_fare']),
        'discount_amount' => to_amount($row['discount_amount']),
        'final_quoted_fare' => to_amount($row['final_quoted_fare']),
        'confirmed_at' => $row['confirmed_at'],
        'cancelled_at' => $row['cancelled_at'],
        'cancellation_reason_id' => to_whole_number($row['cancellation_reason_id']),
        'cancellation_notes' => $row['cancellation_notes'],
        'created_by' => to_whole_number($row['created_by']),
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

function bookings_format_fare($row)
{
    if (!$row) {
        return null;
    }
    return array(
        'id' => (int)$row['id'],
        'pricing_rule_id' => (int)$row['pricing_rule_id'],
        'distance_km' => to_amount($row['distance_km']),
        'duration_min' => (int)$row['duration_min'],
        'distance_source' => $row['distance_source'],
        'base_fare' => to_amount($row['base_fare']),
        'included_km' => to_amount($row['included_km']),
        'extra_km' => to_amount($row['extra_km']),
        'extra_km_charge' => to_amount($row['extra_km_charge']),
        'hourly_charge' => to_amount($row['hourly_charge']),
        'driver_allowance' => to_amount($row['driver_allowance']),
        'night_surcharge' => to_amount($row['night_surcharge']),
        'hill_surcharge' => to_amount($row['hill_surcharge']),
        'extra_stop_charge' => to_amount($row['extra_stop_charge']),
        'waiting_charge' => to_amount($row['waiting_charge']),
        'toll_parking_assumption' => to_amount($row['toll_parking_assumption']),
        'subtotal' => to_amount($row['subtotal']),
        'minimum_fare_applied' => (bool)$row['minimum_fare_applied'],
        'discount_amount' => to_amount($row['discount_amount']),
        'discount_reason' => $row['discount_reason'],
        'tax_percent' => to_amount($row['tax_percent']),
        'tax_amount' => to_amount($row['tax_amount']),
        'total_fare' => to_amount($row['total_fare']),
        'created_at' => $row['created_at'],
    );
}

function bookings_validate($input_data)
{
    $errors = array();
    $clean = array();

    $clean['customer_id'] = validate_record_id($input_data, 'customer_id', 'customers', $errors);
    $clean['contact_id'] = null;
    $contact_raw = read_field($input_data, 'contact_id');
    if ($contact_raw !== '') {
        if (!ctype_digit($contact_raw) || !db_fetch_one('SELECT id FROM customer_contacts WHERE id = ? AND customer_id = ? AND deleted_at IS NULL', 'ii', array((int)$contact_raw, (int)$clean['customer_id']))) {
            $errors['contact_id'] = 'Select a valid contact for this customer';
        } else {
            $clean['contact_id'] = (int)$contact_raw;
        }
    }

    $clean['booking_source'] = validate_choice($input_data, 'booking_source', array('phone', 'whatsapp', 'email', 'walk_in', 'website'), 'phone', $errors);
    $clean['pickup_address'] = validate_text($input_data, 'pickup_address', 500, true, $errors);
    $clean['destination_address'] = validate_text($input_data, 'destination_address', 500, true, $errors);
    $clean['pickup_lat'] = fare_validate_coord($input_data, 'pickup_lat', -90, 90, $errors);
    $clean['pickup_lng'] = fare_validate_coord($input_data, 'pickup_lng', -180, 180, $errors);
    $clean['destination_lat'] = fare_validate_coord($input_data, 'destination_lat', -90, 90, $errors);
    $clean['destination_lng'] = fare_validate_coord($input_data, 'destination_lng', -180, 180, $errors);
    $clean['flight_train_number'] = validate_text($input_data, 'flight_train_number', 60, false, $errors);
    $clean['passenger_count'] = validate_whole_number($input_data, 'passenger_count', false, '1', $errors);
    $clean['luggage_details'] = validate_text($input_data, 'luggage_details', 255, false, $errors);
    $clean['special_requirements'] = validate_text($input_data, 'special_requirements', 1000, false, $errors);
    $clean['customer_instructions'] = validate_text($input_data, 'customer_instructions', 1000, false, $errors);
    $clean['emergency_contact'] = validate_text($input_data, 'emergency_contact', 30, false, $errors);

    $clean['package_hours'] = validate_amount($input_data, 'package_hours', false, null, $errors);
    $clean['package_km'] = validate_amount($input_data, 'package_km', false, null, $errors);

    $stops = array();
    if (isset($input_data['stops']) && is_array($input_data['stops'])) {
        foreach ($input_data['stops'] as $idx => $stop) {
            if (!is_array($stop)) {
                continue;
            }
            $addr = isset($stop['stop_address']) ? trim((string)$stop['stop_address']) : '';
            if ($addr === '') {
                $errors['stops.' . $idx . '.stop_address'] = 'Stop address is required';
                continue;
            }
            $stops[] = array(
                'stop_order' => $idx + 1,
                'stop_address' => mb_substr($addr, 0, 500),
                'lat' => isset($stop['lat']) && is_numeric($stop['lat']) ? round((float)$stop['lat'], 7) : null,
                'lng' => isset($stop['lng']) && is_numeric($stop['lng']) ? round((float)$stop['lng'], 7) : null,
                'notes' => isset($stop['notes']) ? mb_substr(trim((string)$stop['notes']), 0, 255) : null,
            );
        }
    }
    $clean['stops'] = $stops;

    $fare = fare_calculate($input_data, $errors);
    $clean['trip_type_id'] = isset($input_data['trip_type_id']) ? (int)$input_data['trip_type_id'] : 0;
    $clean['category_id'] = isset($input_data['category_id']) ? (int)$input_data['category_id'] : 0;
    $clean['pickup_datetime'] = fare_parse_datetime($input_data, 'pickup_datetime', true, $errors);
    $clean['return_datetime'] = fare_parse_datetime($input_data, 'return_datetime', false, $errors);
    $clean['fare'] = $fare;

    return array($clean, $errors);
}

function bookings_save_stops($booking_id, $stops)
{
    db_execute('UPDATE booking_stops SET deleted_at = UTC_TIMESTAMP() WHERE booking_id = ? AND deleted_at IS NULL', 'i', array((int)$booking_id));
    foreach ($stops as $stop) {
        db_execute(
            'INSERT INTO booking_stops (booking_id, stop_order, stop_address, lat, lng, notes) VALUES (?, ?, ?, ?, ?, ?)',
            'iisdds',
            array((int)$booking_id, (int)$stop['stop_order'], $stop['stop_address'], $stop['lat'], $stop['lng'], $stop['notes'])
        );
    }
}

function bookings_save_fare_snapshot($booking_id, $fare, $user_id)
{
    db_execute(
        'INSERT INTO booking_fare_breakdown (
            booking_id, pricing_rule_id, rule_snapshot_json, distance_km, duration_min, distance_source,
            base_fare, included_km, extra_km, extra_km_charge, hourly_charge, driver_allowance,
            night_surcharge, hill_surcharge, extra_stop_charge, waiting_charge, toll_parking_assumption,
            subtotal, minimum_fare_applied, discount_amount, discount_reason, tax_percent, tax_amount,
            total_fare, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'iisdisddddddddddddidsdddi',
        array(
            (int)$booking_id,
            (int)$fare['pricing_rule_id'],
            json_encode($fare['rule_snapshot']),
            $fare['distance_km'],
            $fare['duration_min'],
            $fare['distance_source'],
            $fare['base_fare'],
            $fare['included_km'],
            $fare['extra_km'],
            $fare['extra_km_charge'],
            $fare['hourly_charge'],
            $fare['driver_allowance'],
            $fare['night_surcharge'],
            $fare['hill_surcharge'],
            $fare['extra_stop_charge'],
            $fare['waiting_charge'],
            $fare['toll_parking_assumption'],
            $fare['subtotal'],
            $fare['minimum_fare_applied'],
            $fare['discount_amount'],
            $fare['discount_reason'],
            $fare['tax_percent'],
            $fare['tax_amount'],
            $fare['total_fare'],
            (int)$user_id,
        )
    );
}

function bookings_list()
{
    $page = max(1, (int)(get_param('page', '1')));
    $per_page = min(100, max(1, (int)(get_param('per_page', '20'))));
    $offset = ($page - 1) * $per_page;

    $where = array('b.organization_id = ?', 'b.deleted_at IS NULL');
    $types = 'i';
    $params = array(org_id());

    if (get_param('status') !== '') {
        $where[] = 'b.status = ?';
        $types .= 's';
        $params[] = get_param('status');
    }
    if (get_param('customer_id') !== '' && ctype_digit(get_param('customer_id'))) {
        $where[] = 'b.customer_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('customer_id');
    }
    if (get_param('trip_type_id') !== '' && ctype_digit(get_param('trip_type_id'))) {
        $where[] = 'b.trip_type_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('trip_type_id');
    }
    if (get_param('category_id') !== '' && ctype_digit(get_param('category_id'))) {
        $where[] = 'b.category_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('category_id');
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
        $where[] = '(b.booking_number LIKE ? OR b.pickup_address LIKE ? OR b.destination_address LIKE ? OR c.name LIKE ?)';
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_row = db_fetch_one(
        "SELECT COUNT(*) AS total FROM bookings b JOIN customers c ON c.id = b.customer_id WHERE $where_sql",
        $types,
        $params
    );
    $total = $count_row ? (int)$count_row['total'] : 0;

    $list_types = $types . 'ii';
    $list_params = array_merge($params, array($per_page, $offset));
    $rows = db_fetch_all(
        "SELECT b.*, c.name AS customer_name,
                COALESCE(cc_sel.mobile, cc_pri.mobile) AS customer_mobile,
                tt.name AS trip_type_name, vc.name AS category_name
         FROM bookings b
         JOIN customers c ON c.id = b.customer_id
         LEFT JOIN customer_contacts cc_sel ON cc_sel.id = b.contact_id AND cc_sel.deleted_at IS NULL
         LEFT JOIN customer_contacts cc_pri ON cc_pri.id = (
             SELECT id FROM customer_contacts WHERE customer_id = c.id AND deleted_at IS NULL ORDER BY is_primary DESC, id ASC LIMIT 1
         )
         JOIN trip_types tt ON tt.id = b.trip_type_id
         JOIN vehicle_categories vc ON vc.id = b.category_id
         WHERE $where_sql
         ORDER BY b.id DESC LIMIT ? OFFSET ?",
        $list_types,
        $list_params
    );

    $formatted = array();
    foreach ($rows as $row) {
        $item = bookings_format($row);
        $item['customer_code'] = sprintf('CUS%05d', (int)$row['customer_id']);
        $item['customer_name'] = $row['customer_name'];
        $item['customer_mobile'] = $row['customer_mobile'];
        $item['trip_type_name'] = $row['trip_type_name'];
        $item['category_name'] = $row['category_name'];
        $formatted[] = $item;
    }
    send_list_response($formatted, $total, $page, $per_page);
}

function bookings_get($booking_id, $status_code = 200)
{
    $row = bookings_find($booking_id);
    $data = bookings_format($row);

    $customer = db_fetch_one('SELECT id, customer_type, name FROM customers WHERE id = ?', 'i', array((int)$row['customer_id']));
    if ($customer) {
        $contact = null;
        if (!empty($row['contact_id'])) {
            $contact = db_fetch_one('SELECT mobile, email FROM customer_contacts WHERE id = ? AND deleted_at IS NULL', 'i', array((int)$row['contact_id']));
        }
        if (!$contact) {
            $contact = db_fetch_one('SELECT mobile, email FROM customer_contacts WHERE customer_id = ? AND deleted_at IS NULL ORDER BY is_primary DESC, id ASC LIMIT 1', 'i', array((int)$row['customer_id']));
        }
        $customer['id'] = (int)$customer['id'];
        $customer['customer_code'] = sprintf('CUS%05d', $customer['id']);
        $customer['mobile'] = $contact ? $contact['mobile'] : null;
        $customer['email'] = $contact ? $contact['email'] : null;
    }
    $stops = db_fetch_all('SELECT id, stop_order, stop_address, lat, lng, notes FROM booking_stops WHERE booking_id = ? AND deleted_at IS NULL ORDER BY stop_order ASC', 'i', array((int)$booking_id));
    $fare = db_fetch_one('SELECT * FROM booking_fare_breakdown WHERE booking_id = ? ORDER BY id DESC LIMIT 1', 'i', array((int)$booking_id));
    $attachments = db_fetch_all('SELECT id, title, file_name, mime_type, created_at FROM booking_attachments WHERE booking_id = ? AND deleted_at IS NULL ORDER BY id DESC', 'i', array((int)$booking_id));
    $history = db_fetch_all("SELECT id, user_id, action, details, created_at FROM audit_logs WHERE entity = 'booking' AND entity_id = ? ORDER BY id DESC", 'i', array((int)$booking_id));

    $data['customer'] = $customer;
    $data['stops'] = $stops;
    $data['fare_breakdown'] = bookings_format_fare($fare);
    $data['attachments'] = $attachments;
    $data['audit_history'] = $history;

    ok($data, null, $status_code);
}

function bookings_create()
{
    $user = auth_require();
    $input = get_json_input();
    list($clean, $errors) = bookings_validate($input);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $is_enquiry = read_field($input, 'is_enquiry') === '1';
    $status = $is_enquiry ? 'New' : 'Confirmed';
    $confirmed_at = $is_enquiry ? null : gmdate('Y-m-d H:i:s');
    $confirmed_by = $is_enquiry ? null : (int)$user['id'];

    $fare = $clean['fare'];
    $estimated_fare = round($fare['total_fare'] + $fare['discount_amount'], 2);

    db_begin();
    $booking_number = bookings_generate_number();
    db_execute(
        'INSERT INTO bookings (
            organization_id, booking_number, customer_id, contact_id, booking_source, trip_type_id, category_id, status,
            pickup_datetime, return_datetime, package_hours, package_km,
            pickup_address, pickup_lat, pickup_lng, destination_address, destination_lat, destination_lng,
            flight_train_number, passenger_count, luggage_details, special_requirements, customer_instructions,
            emergency_contact, estimated_distance_km, estimated_duration_min, estimated_fare,
            discount_amount, final_quoted_fare, confirmed_at, confirmed_by, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'isiisiisssddsddsddsissssdddddsii',
        array(
            org_id(),
            $booking_number,
            (int)$clean['customer_id'],
            $clean['contact_id'],
            $clean['booking_source'],
            (int)$clean['trip_type_id'],
            (int)$clean['category_id'],
            $status,
            $clean['pickup_datetime'],
            $clean['return_datetime'],
            $clean['package_hours'],
            $clean['package_km'],
            $clean['pickup_address'],
            $clean['pickup_lat'],
            $clean['pickup_lng'],
            $clean['destination_address'],
            $clean['destination_lat'],
            $clean['destination_lng'],
            $clean['flight_train_number'],
            (int)$clean['passenger_count'],
            $clean['luggage_details'],
            $clean['special_requirements'],
            $clean['customer_instructions'],
            $clean['emergency_contact'],
            $fare['distance_km'],
            $fare['duration_min'],
            $estimated_fare,
            $fare['discount_amount'],
            $fare['total_fare'],
            $confirmed_at,
            $confirmed_by,
            (int)$user['id'],
        )
    );
    $booking_id = (int)db_last_id();
    bookings_save_stops($booking_id, $clean['stops']);
    bookings_save_fare_snapshot($booking_id, $fare, $user['id']);
    audit_log('create', 'booking', $booking_id, array('status' => $status, 'final_quoted_fare' => $fare['total_fare']));
    db_commit();

    bookings_get($booking_id, 201);
}

function bookings_update($booking_id)
{
    $user = auth_require();
    $existing = bookings_find($booking_id);
    if (in_array($existing['status'], array('In Progress', 'Completed', 'Cancelled'), true)) {
        fail(409, 'Cannot edit a booking that is ' . $existing['status']);
    }

    $raw_input = get_json_input();
    $existing_stops = db_fetch_all('SELECT stop_order, stop_address, lat, lng, notes FROM booking_stops WHERE booking_id = ? AND deleted_at IS NULL ORDER BY stop_order ASC', 'i', array((int)$booking_id));
    $input = array_merge($existing, $raw_input);
    if (!array_key_exists('stops', $raw_input)) {
        $input['stops'] = $existing_stops;
    }

    list($clean, $errors) = bookings_validate($input);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $fare = $clean['fare'];
    $estimated_fare = round($fare['total_fare'] + $fare['discount_amount'], 2);

    db_begin();
    $active_assignment = db_fetch_one(
        "SELECT * FROM assignments WHERE booking_id = ? AND status IN ('Pending', 'Accepted') ORDER BY id DESC LIMIT 1 FOR UPDATE",
        'i',
        array((int)$booking_id)
    );
    if ($active_assignment) {
        $needs_recheck = ($clean['pickup_datetime'] !== $existing['pickup_datetime'])
            || ($clean['return_datetime'] !== $existing['return_datetime'])
            || ((int)$fare['duration_min'] !== (int)$existing['estimated_duration_min'])
            || ((int)$clean['category_id'] !== (int)$existing['category_id'])
            || ((int)$clean['passenger_count'] !== (int)$existing['passenger_count']);

        if ($needs_recheck) {
            $updated_for_window = array(
                'pickup_datetime' => $clean['pickup_datetime'],
                'return_datetime' => $clean['return_datetime'],
                'estimated_duration_min' => $fare['duration_min'],
            );
            list($window_start, $window_end) = availability_window_for_booking($updated_for_window);
            $pickup_date = substr($clean['pickup_datetime'], 0, 10);

            $driver = db_fetch_one('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL FOR UPDATE', 'i', array((int)$active_assignment['driver_id']));
            $vehicle = db_fetch_one('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL FOR UPDATE', 'i', array((int)$active_assignment['vehicle_id']));
            if (!$driver || !$vehicle) {
                fail(409, 'Assigned driver or vehicle no longer exists');
            }
            $driver_reason = availability_check_driver($driver, $window_start, $window_end, $pickup_date, (int)$active_assignment['id']);
            if ($driver_reason !== null) {
                fail(409, 'Assigned driver unavailable for updated booking: ' . $driver_reason);
            }
            $vehicle_reason = availability_check_vehicle($vehicle, $window_start, $window_end, $pickup_date, (int)$clean['category_id'], (int)$clean['passenger_count'], (int)$active_assignment['id']);
            if ($vehicle_reason !== null) {
                fail(409, 'Assigned vehicle unavailable for updated booking: ' . $vehicle_reason);
            }
            db_execute('UPDATE assignments SET window_start = ?, window_end = ? WHERE id = ?', 'ssi', array($window_start, $window_end, (int)$active_assignment['id']));
        }
    }
    db_execute(
        'UPDATE bookings SET
            customer_id = ?, contact_id = ?, booking_source = ?, trip_type_id = ?, category_id = ?,
            pickup_datetime = ?, return_datetime = ?, package_hours = ?, package_km = ?,
            pickup_address = ?, pickup_lat = ?, pickup_lng = ?,
            destination_address = ?, destination_lat = ?, destination_lng = ?,
            flight_train_number = ?, passenger_count = ?, luggage_details = ?,
            special_requirements = ?, customer_instructions = ?, emergency_contact = ?,
            estimated_distance_km = ?, estimated_duration_min = ?, estimated_fare = ?,
            discount_amount = ?, final_quoted_fare = ?
         WHERE id = ?',
        'iisiissddsddsddsissssdddddi',
        array(
            (int)$clean['customer_id'],
            $clean['contact_id'],
            $clean['booking_source'],
            (int)$clean['trip_type_id'],
            (int)$clean['category_id'],
            $clean['pickup_datetime'],
            $clean['return_datetime'],
            $clean['package_hours'],
            $clean['package_km'],
            $clean['pickup_address'],
            $clean['pickup_lat'],
            $clean['pickup_lng'],
            $clean['destination_address'],
            $clean['destination_lat'],
            $clean['destination_lng'],
            $clean['flight_train_number'],
            (int)$clean['passenger_count'],
            $clean['luggage_details'],
            $clean['special_requirements'],
            $clean['customer_instructions'],
            $clean['emergency_contact'],
            $fare['distance_km'],
            $fare['duration_min'],
            $estimated_fare,
            $fare['discount_amount'],
            $fare['total_fare'],
            (int)$booking_id,
        )
    );
    bookings_save_stops($booking_id, $clean['stops']);
    bookings_save_fare_snapshot($booking_id, $fare, $user['id']);
    audit_log('update', 'booking', (int)$booking_id, array('old_fare' => $existing['final_quoted_fare'], 'new_fare' => $fare['total_fare']));
    db_commit();

    bookings_get($booking_id);
}

function bookings_confirm($booking_id)
{
    $user = auth_require();
    $existing = bookings_find($booking_id);
    if ($existing['status'] !== 'New') {
        fail(409, 'Only New bookings can be confirmed');
    }

    db_execute(
        "UPDATE bookings SET status = 'Confirmed', confirmed_at = UTC_TIMESTAMP(), confirmed_by = ? WHERE id = ?",
        'ii',
        array((int)$user['id'], (int)$booking_id)
    );
    audit_log('confirm', 'booking', (int)$booking_id, array('previous_status' => $existing['status']));
    bookings_get($booking_id);
}

function bookings_cancel($booking_id)
{
    $user = auth_require();
    bookings_find($booking_id);

    $input = get_json_input();
    $errors = array();
    $reason_id = validate_record_id($input, 'cancellation_reason_id', 'cancellation_reasons', $errors);
    $notes = validate_text($input, 'cancellation_notes', 1000, false, $errors);
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $existing = db_fetch_one('SELECT * FROM bookings WHERE id = ? AND organization_id = ? AND deleted_at IS NULL FOR UPDATE', 'ii', array((int)$booking_id, org_id()));
    if (!$existing) {
        fail(404, 'Booking not found');
    }
    if (in_array($existing['status'], array('Completed', 'Cancelled'), true)) {
        fail(409, 'Booking is already ' . $existing['status']);
    }
    $active_trip = db_fetch_one(
        "SELECT id, status FROM trips WHERE booking_id = ? AND status IN ('In Progress', 'Paused') LIMIT 1 FOR UPDATE",
        'i',
        array((int)$booking_id)
    );
    if ($active_trip) {
        fail(409, 'Cannot cancel booking while trip is ' . $active_trip['status']);
    }

    $cancel_reason_text = $notes ? $notes : 'Booking cancelled';
    db_execute(
        "UPDATE assignments SET status = 'Cancelled', cancelled_by = ?, cancelled_at = UTC_TIMESTAMP(), cancel_reason = ?
         WHERE booking_id = ? AND status IN ('Pending', 'Accepted')",
        'isi',
        array((int)$user['id'], $cancel_reason_text, (int)$booking_id)
    );
    db_execute(
        "UPDATE trips SET status = 'Cancelled', cancelled_at = UTC_TIMESTAMP(), cancel_reason = ?
         WHERE booking_id = ? AND status IN ('Assigned', 'Reached Pickup')",
        'si',
        array($cancel_reason_text, (int)$booking_id)
    );
    db_execute(
        "UPDATE bookings SET status = 'Cancelled', cancelled_at = UTC_TIMESTAMP(), cancelled_by = ?,
         cancellation_reason_id = ?, cancellation_notes = ? WHERE id = ?",
        'iisi',
        array((int)$user['id'], (int)$reason_id, $notes, (int)$booking_id)
    );
    audit_log('cancel', 'booking', (int)$booking_id, array('reason_id' => (int)$reason_id, 'notes' => $notes));
    db_commit();

    bookings_get($booking_id);
}

function bookings_duplicate($booking_id)
{
    $user = auth_require();
    $existing = bookings_find($booking_id);
    $stops = db_fetch_all('SELECT stop_order, stop_address, lat, lng, notes FROM booking_stops WHERE booking_id = ? AND deleted_at IS NULL ORDER BY stop_order ASC', 'i', array((int)$booking_id));
    $fare = db_fetch_one('SELECT * FROM booking_fare_breakdown WHERE booking_id = ? ORDER BY id DESC LIMIT 1', 'i', array((int)$booking_id));

    db_begin();
    $new_number = bookings_generate_number();
    db_execute(
        "INSERT INTO bookings (
            organization_id, booking_number, customer_id, contact_id, booking_source, trip_type_id, category_id, status,
            pickup_datetime, return_datetime, package_hours, package_km,
            pickup_address, pickup_lat, pickup_lng, destination_address, destination_lat, destination_lng,
            flight_train_number, passenger_count, luggage_details, special_requirements, customer_instructions,
            emergency_contact, estimated_distance_km, estimated_duration_min, estimated_fare,
            discount_amount, final_quoted_fare, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'New', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'isiisiissddsddsddsissssdddddi',
        array(
            org_id(),
            $new_number,
            (int)$existing['customer_id'],
            $existing['contact_id'],
            $existing['booking_source'],
            (int)$existing['trip_type_id'],
            (int)$existing['category_id'],
            $existing['pickup_datetime'],
            $existing['return_datetime'],
            $existing['package_hours'],
            $existing['package_km'],
            $existing['pickup_address'],
            $existing['pickup_lat'],
            $existing['pickup_lng'],
            $existing['destination_address'],
            $existing['destination_lat'],
            $existing['destination_lng'],
            $existing['flight_train_number'],
            (int)$existing['passenger_count'],
            $existing['luggage_details'],
            $existing['special_requirements'],
            $existing['customer_instructions'],
            $existing['emergency_contact'],
            $existing['estimated_distance_km'],
            $existing['estimated_duration_min'],
            $existing['estimated_fare'],
            $existing['discount_amount'],
            $existing['final_quoted_fare'],
            (int)$user['id'],
        )
    );
    $new_id = (int)db_last_id();
    bookings_save_stops($new_id, $stops);
    if ($fare) {
        $fare['rule_snapshot'] = json_decode($fare['rule_snapshot_json'], true);
        bookings_save_fare_snapshot($new_id, $fare, $user['id']);
    }
    audit_log('duplicate', 'booking', $new_id, array('source_booking_id' => (int)$booking_id));
    db_commit();

    bookings_get($new_id, 201);
}

