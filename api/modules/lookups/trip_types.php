<?php
// Trip type master: /lookups/trip-types

function trip_types_handle($request_method, $trip_type_id)
{
    if ($request_method === 'GET' && $trip_type_id === null) {
        trip_types_list();
    } elseif ($request_method === 'GET') {
        trip_types_get($trip_type_id);
    } elseif ($request_method === 'POST' && $trip_type_id === null) {
        trip_types_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $trip_type_id !== null) {
        trip_types_update($trip_type_id);
    } elseif ($request_method === 'DELETE' && $trip_type_id !== null) {
        trip_types_delete($trip_type_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function trip_types_validate($input_data, $trip_type_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 100, true, $validation_errors);
    $clean_data['is_active'] = validate_yes_no($input_data, 'is_active', '1', $validation_errors);

    if ($clean_data['name'] !== null && is_value_taken('trip_types', 'name', $clean_data['name'], $trip_type_id)) {
        $validation_errors['name'] = 'Already exists';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function trip_types_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'is_active' => (bool)$row['is_active'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function trip_types_find($trip_type_id)
{
    $trip_type = db_fetch_one('SELECT * FROM trip_types WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($trip_type_id, org_id()));
    if (!$trip_type) {
        json_response(404, array('success' => false, 'message' => 'Trip type not found'));
    }
    return $trip_type;
}

function trip_types_list()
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
    if (get_param('is_active') !== '') {
        $where_sql .= ' AND is_active = ?';
        $bind_values[] = get_param('is_active');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM trip_types' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM trip_types' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('trip_types_format', $rows), $total_records, $page_number, $records_per_page);
}

function trip_types_get($trip_type_id)
{
    json_response(200, array('success' => true, 'data' => trip_types_format(trip_types_find($trip_type_id))));
}

function trip_types_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = trip_types_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO trip_types (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_trip_type_id = (int)db_last_id();
    audit_log('create', 'trip_types', $new_trip_type_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Trip type created',
        'data' => trip_types_format(trip_types_find($new_trip_type_id)),
    ));
}

function trip_types_update($trip_type_id)
{
    $existing_trip_type = trip_types_find($trip_type_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_trip_type, $request_data);
    list($clean_data, $validation_errors) = trip_types_validate($input_data, $trip_type_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $trip_type_id;
    $update_sql = 'UPDATE trip_types SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'trip_types', $trip_type_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Trip type updated',
        'data' => trip_types_format(trip_types_find($trip_type_id)),
    ));
}

// Soft delete: the row stays in the database for history
function trip_types_delete($trip_type_id)
{
    $trip_type = trip_types_find($trip_type_id);
    db_execute('UPDATE trip_types SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($trip_type_id));
    audit_log('delete', 'trip_types', $trip_type_id);
    json_response(200, array('success' => true, 'message' => 'Trip type deleted'));
}
