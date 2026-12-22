<?php
// Cancellation reason master: /lookups/cancellation-reasons

function cancellation_reasons_handle($request_method, $cancellation_reason_id)
{
    if ($request_method === 'GET' && $cancellation_reason_id === null) {
        cancellation_reasons_list();
    } elseif ($request_method === 'GET') {
        cancellation_reasons_get($cancellation_reason_id);
    } elseif ($request_method === 'POST' && $cancellation_reason_id === null) {
        cancellation_reasons_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $cancellation_reason_id !== null) {
        cancellation_reasons_update($cancellation_reason_id);
    } elseif ($request_method === 'DELETE' && $cancellation_reason_id !== null) {
        cancellation_reasons_delete($cancellation_reason_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function cancellation_reasons_validate($input_data, $cancellation_reason_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 100, true, $validation_errors);
    $clean_data['is_active'] = validate_yes_no($input_data, 'is_active', '1', $validation_errors);

    if ($clean_data['name'] !== null && is_value_taken('cancellation_reasons', 'name', $clean_data['name'], $cancellation_reason_id)) {
        $validation_errors['name'] = 'Already exists';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function cancellation_reasons_format($row)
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
function cancellation_reasons_find($cancellation_reason_id)
{
    $cancellation_reason = db_fetch_one('SELECT * FROM cancellation_reasons WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($cancellation_reason_id, org_id()));
    if (!$cancellation_reason) {
        json_response(404, array('success' => false, 'message' => 'Cancellation reason not found'));
    }
    return $cancellation_reason;
}

function cancellation_reasons_list()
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
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM cancellation_reasons' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM cancellation_reasons' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('cancellation_reasons_format', $rows), $total_records, $page_number, $records_per_page);
}

function cancellation_reasons_get($cancellation_reason_id)
{
    json_response(200, array('success' => true, 'data' => cancellation_reasons_format(cancellation_reasons_find($cancellation_reason_id))));
}

function cancellation_reasons_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = cancellation_reasons_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO cancellation_reasons (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_cancellation_reason_id = (int)db_last_id();
    audit_log('create', 'cancellation_reasons', $new_cancellation_reason_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Cancellation reason created',
        'data' => cancellation_reasons_format(cancellation_reasons_find($new_cancellation_reason_id)),
    ));
}

function cancellation_reasons_update($cancellation_reason_id)
{
    $existing_cancellation_reason = cancellation_reasons_find($cancellation_reason_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_cancellation_reason, $request_data);
    list($clean_data, $validation_errors) = cancellation_reasons_validate($input_data, $cancellation_reason_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $cancellation_reason_id;
    $update_sql = 'UPDATE cancellation_reasons SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'cancellation_reasons', $cancellation_reason_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Cancellation reason updated',
        'data' => cancellation_reasons_format(cancellation_reasons_find($cancellation_reason_id)),
    ));
}

// Soft delete: the row stays in the database for history
function cancellation_reasons_delete($cancellation_reason_id)
{
    $cancellation_reason = cancellation_reasons_find($cancellation_reason_id);
    db_execute('UPDATE cancellation_reasons SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($cancellation_reason_id));
    audit_log('delete', 'cancellation_reasons', $cancellation_reason_id);
    json_response(200, array('success' => true, 'message' => 'Cancellation reason deleted'));
}
