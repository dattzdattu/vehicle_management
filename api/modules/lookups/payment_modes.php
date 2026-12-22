<?php
// Payment mode master: /lookups/payment-modes

function payment_modes_handle($request_method, $payment_mode_id)
{
    if ($request_method === 'GET' && $payment_mode_id === null) {
        payment_modes_list();
    } elseif ($request_method === 'GET') {
        payment_modes_get($payment_mode_id);
    } elseif ($request_method === 'POST' && $payment_mode_id === null) {
        payment_modes_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $payment_mode_id !== null) {
        payment_modes_update($payment_mode_id);
    } elseif ($request_method === 'DELETE' && $payment_mode_id !== null) {
        payment_modes_delete($payment_mode_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function payment_modes_validate($input_data, $payment_mode_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 100, true, $validation_errors);
    $clean_data['is_active'] = validate_yes_no($input_data, 'is_active', '1', $validation_errors);

    if ($clean_data['name'] !== null && is_value_taken('payment_modes', 'name', $clean_data['name'], $payment_mode_id)) {
        $validation_errors['name'] = 'Already exists';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function payment_modes_format($row)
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
function payment_modes_find($payment_mode_id)
{
    $payment_mode = db_fetch_one('SELECT * FROM payment_modes WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($payment_mode_id, org_id()));
    if (!$payment_mode) {
        json_response(404, array('success' => false, 'message' => 'Payment mode not found'));
    }
    return $payment_mode;
}

function payment_modes_list()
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
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM payment_modes' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM payment_modes' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('payment_modes_format', $rows), $total_records, $page_number, $records_per_page);
}

function payment_modes_get($payment_mode_id)
{
    json_response(200, array('success' => true, 'data' => payment_modes_format(payment_modes_find($payment_mode_id))));
}

function payment_modes_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = payment_modes_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO payment_modes (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_payment_mode_id = (int)db_last_id();
    audit_log('create', 'payment_modes', $new_payment_mode_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Payment mode created',
        'data' => payment_modes_format(payment_modes_find($new_payment_mode_id)),
    ));
}

function payment_modes_update($payment_mode_id)
{
    $existing_payment_mode = payment_modes_find($payment_mode_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_payment_mode, $request_data);
    list($clean_data, $validation_errors) = payment_modes_validate($input_data, $payment_mode_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $payment_mode_id;
    $update_sql = 'UPDATE payment_modes SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'payment_modes', $payment_mode_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Payment mode updated',
        'data' => payment_modes_format(payment_modes_find($payment_mode_id)),
    ));
}

// Soft delete: the row stays in the database for history
function payment_modes_delete($payment_mode_id)
{
    $payment_mode = payment_modes_find($payment_mode_id);
    db_execute('UPDATE payment_modes SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($payment_mode_id));
    audit_log('delete', 'payment_modes', $payment_mode_id);
    json_response(200, array('success' => true, 'message' => 'Payment mode deleted'));
}
