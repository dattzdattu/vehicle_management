<?php
// Addresses of a customer: /customers/{customer_id}/addresses

function addresses_handle($request_method, $customer_id, $address_id)
{
    if ($request_method === 'GET' && $address_id === null) {
        addresses_list($customer_id);
    } elseif ($request_method === 'GET') {
        addresses_get($customer_id, $address_id);
    } elseif ($request_method === 'POST' && $address_id === null) {
        addresses_create($customer_id);
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $address_id !== null) {
        addresses_update($customer_id, $address_id);
    } elseif ($request_method === 'DELETE' && $address_id !== null) {
        addresses_delete($customer_id, $address_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function addresses_validate($input_data, $customer_id, $address_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['address_type'] = validate_choice($input_data, 'address_type', array('billing', 'pickup', 'office', 'other'), 'billing', $validation_errors);
    $clean_data['line1'] = validate_text($input_data, 'line1', 255, true, $validation_errors);
    $clean_data['line2'] = validate_text($input_data, 'line2', 255, false, $validation_errors);
    $clean_data['city'] = validate_text($input_data, 'city', 100, true, $validation_errors);
    $clean_data['state'] = validate_text($input_data, 'state', 100, false, $validation_errors);
    $clean_data['country'] = validate_text($input_data, 'country', 100, false, $validation_errors);
    $clean_data['pincode'] = validate_text($input_data, 'pincode', 12, false, $validation_errors);
    $clean_data['is_primary'] = validate_yes_no($input_data, 'is_primary', '0', $validation_errors);

    if ($clean_data['country'] === null) {
        $clean_data['country'] = 'India';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function addresses_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'address_type' => $row['address_type'],
        'line1' => $row['line1'],
        'line2' => $row['line2'],
        'city' => $row['city'],
        'state' => $row['state'],
        'country' => $row['country'],
        'pincode' => $row['pincode'],
        'is_primary' => (bool)$row['is_primary'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function addresses_find($customer_id, $address_id)
{
    $address = db_fetch_one('SELECT * FROM customer_addresses WHERE id = ? AND deleted_at IS NULL AND customer_id = ?', 'ii', array($address_id, $customer_id));
    if (!$address) {
        json_response(404, array('success' => false, 'message' => 'Address not found'));
    }
    return $address;
}

function addresses_list($customer_id)
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE deleted_at IS NULL';
    $bind_values = array();
    $where_sql .= ' AND customer_id = ?';
    $bind_values[] = $customer_id;

    if ($search_text !== '') {
        $where_sql .= ' AND (line1 LIKE ? OR city LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM customer_addresses' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM customer_addresses' . $where_sql . ' ORDER BY is_primary DESC, id ASC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('addresses_format', $rows), $total_records, $page_number, $records_per_page);
}

function addresses_get($customer_id, $address_id)
{
    json_response(200, array('success' => true, 'data' => addresses_format(addresses_find($customer_id, $address_id))));
}

function addresses_create($customer_id)
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = addresses_validate($request_data, $customer_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }
    $clean_data['customer_id'] = $customer_id;

    db_begin();
    if ($clean_data['is_primary'] === '1') {
        db_execute('UPDATE customer_addresses SET is_primary = 0 WHERE customer_id = ?', 'i', array($customer_id));
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO customer_addresses (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_address_id = (int)db_last_id();
    audit_log('create', 'customer_addresses', $new_address_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Address created',
        'data' => addresses_format(addresses_find($customer_id, $new_address_id)),
    ));
}

function addresses_update($customer_id, $address_id)
{
    $existing_address = addresses_find($customer_id, $address_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_address, $request_data);
    list($clean_data, $validation_errors) = addresses_validate($input_data, $customer_id, $address_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    if ($clean_data['is_primary'] === '1') {
        db_execute('UPDATE customer_addresses SET is_primary = 0 WHERE customer_id = ?', 'i', array($customer_id));
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $address_id;
    $update_sql = 'UPDATE customer_addresses SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'customer_addresses', $address_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Address updated',
        'data' => addresses_format(addresses_find($customer_id, $address_id)),
    ));
}

// Soft delete: the row stays in the database for history
function addresses_delete($customer_id, $address_id)
{
    $address = addresses_find($customer_id, $address_id);
    db_execute('UPDATE customer_addresses SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($address_id));
    audit_log('delete', 'customer_addresses', $address_id);
    json_response(200, array('success' => true, 'message' => 'Address deleted'));
}
