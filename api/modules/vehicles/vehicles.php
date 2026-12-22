<?php
// Vehicle master. "assigned" and "on_trip" will be set by the assignment and trip modules.

function vehicles_handle($request_method, $vehicle_id)
{
    if ($request_method === 'GET' && $vehicle_id === null) {
        vehicles_list();
    } elseif ($request_method === 'GET') {
        vehicles_get($vehicle_id);
    } elseif ($request_method === 'POST' && $vehicle_id === null) {
        vehicles_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $vehicle_id !== null) {
        vehicles_update($vehicle_id);
    } elseif ($request_method === 'DELETE' && $vehicle_id !== null) {
        vehicles_delete($vehicle_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function vehicles_validate($input_data, $vehicle_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['registration_number'] = validate_text($input_data, 'registration_number', 20, true, $validation_errors);
    $clean_data['category_id'] = validate_record_id($input_data, 'category_id', 'vehicle_categories', $validation_errors);
    $clean_data['make'] = validate_text($input_data, 'make', 80, true, $validation_errors);
    $clean_data['model'] = validate_text($input_data, 'model', 80, true, $validation_errors);
    $clean_data['year'] = validate_whole_number($input_data, 'year', false, null, $validation_errors);
    $clean_data['seating_capacity'] = validate_whole_number($input_data, 'seating_capacity', true, null, $validation_errors);
    $clean_data['luggage_capacity'] = validate_whole_number($input_data, 'luggage_capacity', false, '0', $validation_errors);
    $clean_data['fuel_type'] = validate_choice($input_data, 'fuel_type', array('petrol', 'diesel', 'cng', 'electric', 'hybrid'), null, $validation_errors);
    $clean_data['colour'] = validate_text($input_data, 'colour', 40, false, $validation_errors);
    $clean_data['odometer'] = validate_whole_number($input_data, 'odometer', false, '0', $validation_errors);
    $clean_data['base_location'] = validate_text($input_data, 'base_location', 150, false, $validation_errors);
    $clean_data['status'] = validate_choice($input_data, 'status', array('available', 'under_maintenance', 'unavailable', 'retired', 'inactive'), 'available', $validation_errors);

    if ($clean_data['registration_number'] !== null && is_value_taken('vehicles', 'registration_number', $clean_data['registration_number'], $vehicle_id)) {
        $validation_errors['registration_number'] = 'Already exists';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function vehicles_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'registration_number' => $row['registration_number'],
        'category_id' => to_whole_number($row['category_id']),
        'make' => $row['make'],
        'model' => $row['model'],
        'year' => to_whole_number($row['year']),
        'seating_capacity' => to_whole_number($row['seating_capacity']),
        'luggage_capacity' => to_whole_number($row['luggage_capacity']),
        'fuel_type' => $row['fuel_type'],
        'colour' => $row['colour'],
        'odometer' => to_whole_number($row['odometer']),
        'base_location' => $row['base_location'],
        'status' => $row['status'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function vehicles_find($vehicle_id)
{
    $vehicle = db_fetch_one('SELECT * FROM vehicles WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($vehicle_id, org_id()));
    if (!$vehicle) {
        json_response(404, array('success' => false, 'message' => 'Vehicle not found'));
    }
    return $vehicle;
}

function vehicles_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());

    if ($search_text !== '') {
        $where_sql .= ' AND (registration_number LIKE ? OR make LIKE ? OR model LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
    }
    if (get_param('category_id') !== '') {
        $where_sql .= ' AND category_id = ?';
        $bind_values[] = get_param('category_id');
    }
    if (get_param('status') !== '') {
        $where_sql .= ' AND status = ?';
        $bind_values[] = get_param('status');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM vehicles' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM vehicles' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('vehicles_format', $rows), $total_records, $page_number, $records_per_page);
}

function vehicles_get($vehicle_id)
{
    json_response(200, array('success' => true, 'data' => vehicles_format(vehicles_find($vehicle_id))));
}

function vehicles_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = vehicles_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO vehicles (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_vehicle_id = (int)db_last_id();
    audit_log('create', 'vehicles', $new_vehicle_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Vehicle created',
        'data' => vehicles_format(vehicles_find($new_vehicle_id)),
    ));
}

function vehicles_update($vehicle_id)
{
    $existing_vehicle = vehicles_find($vehicle_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_vehicle, $request_data);
    list($clean_data, $validation_errors) = vehicles_validate($input_data, $vehicle_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $vehicle_id;
    $update_sql = 'UPDATE vehicles SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'vehicles', $vehicle_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Vehicle updated',
        'data' => vehicles_format(vehicles_find($vehicle_id)),
    ));
}

// Soft delete: the row stays in the database for history
function vehicles_delete($vehicle_id)
{
    $vehicle = vehicles_find($vehicle_id);
    db_execute('UPDATE vehicles SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($vehicle_id));
    audit_log('delete', 'vehicles', $vehicle_id);
    json_response(200, array('success' => true, 'message' => 'Vehicle deleted'));
}
