<?php
// Vehicle category master (Sedan, SUV ...)

function vehicle_categories_handle($request_method, $vehicle_category_id)
{
    if ($request_method === 'GET' && $vehicle_category_id === null) {
        vehicle_categories_list();
    } elseif ($request_method === 'GET') {
        vehicle_categories_get($vehicle_category_id);
    } elseif ($request_method === 'POST' && $vehicle_category_id === null) {
        vehicle_categories_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $vehicle_category_id !== null) {
        vehicle_categories_update($vehicle_category_id);
    } elseif ($request_method === 'DELETE' && $vehicle_category_id !== null) {
        vehicle_categories_delete($vehicle_category_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function vehicle_categories_validate($input_data, $vehicle_category_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 80, true, $validation_errors);
    $clean_data['seating_capacity'] = validate_whole_number($input_data, 'seating_capacity', true, null, $validation_errors);
    $clean_data['luggage_capacity'] = validate_whole_number($input_data, 'luggage_capacity', false, '0', $validation_errors);
    $clean_data['is_active'] = validate_yes_no($input_data, 'is_active', '1', $validation_errors);

    if ($clean_data['name'] !== null && is_value_taken('vehicle_categories', 'name', $clean_data['name'], $vehicle_category_id)) {
        $validation_errors['name'] = 'Already exists';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function vehicle_categories_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'seating_capacity' => to_whole_number($row['seating_capacity']),
        'luggage_capacity' => to_whole_number($row['luggage_capacity']),
        'is_active' => (bool)$row['is_active'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function vehicle_categories_find($vehicle_category_id)
{
    $vehicle_category = db_fetch_one('SELECT * FROM vehicle_categories WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($vehicle_category_id, org_id()));
    if (!$vehicle_category) {
        json_response(404, array('success' => false, 'message' => 'Vehicle category not found'));
    }
    return $vehicle_category;
}

function vehicle_categories_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());

    if ($search_text !== '') {
        $where_sql .= ' AND (name LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM vehicle_categories' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM vehicle_categories' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('vehicle_categories_format', $rows), $total_records, $page_number, $records_per_page);
}

function vehicle_categories_get($vehicle_category_id)
{
    json_response(200, array('success' => true, 'data' => vehicle_categories_format(vehicle_categories_find($vehicle_category_id))));
}

function vehicle_categories_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = vehicle_categories_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO vehicle_categories (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_vehicle_category_id = (int)db_last_id();
    audit_log('create', 'vehicle_categories', $new_vehicle_category_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Vehicle category created',
        'data' => vehicle_categories_format(vehicle_categories_find($new_vehicle_category_id)),
    ));
}

function vehicle_categories_update($vehicle_category_id)
{
    $existing_vehicle_category = vehicle_categories_find($vehicle_category_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_vehicle_category, $request_data);
    list($clean_data, $validation_errors) = vehicle_categories_validate($input_data, $vehicle_category_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $vehicle_category_id;
    $update_sql = 'UPDATE vehicle_categories SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'vehicle_categories', $vehicle_category_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Vehicle category updated',
        'data' => vehicle_categories_format(vehicle_categories_find($vehicle_category_id)),
    ));
}

// Soft delete: the row stays in the database for history
function vehicle_categories_delete($vehicle_category_id)
{
    $vehicle_category = vehicle_categories_find($vehicle_category_id);
    if (db_fetch_one('SELECT id FROM vehicles WHERE category_id = ? AND deleted_at IS NULL LIMIT 1', 'i', array($vehicle_category_id))) {
        json_response(409, array('success' => false, 'message' => 'Vehicles are using this category'));
    }
    db_execute('UPDATE vehicle_categories SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($vehicle_category_id));
    audit_log('delete', 'vehicle_categories', $vehicle_category_id);
    json_response(200, array('success' => true, 'message' => 'Vehicle category deleted'));
}
