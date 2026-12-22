<?php
// Customer master. Contacts and addresses are stored in their own tables.
require_once __DIR__ . '/contacts.php';
require_once __DIR__ . '/addresses.php';

function customers_handle($request_method, $customer_id)
{
    if ($request_method === 'GET' && $customer_id === null) {
        customers_list();
    } elseif ($request_method === 'GET') {
        customers_get($customer_id);
    } elseif ($request_method === 'POST' && $customer_id === null) {
        customers_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $customer_id !== null) {
        customers_update($customer_id);
    } elseif ($request_method === 'DELETE' && $customer_id !== null) {
        customers_delete($customer_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function customers_validate($input_data, $customer_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['customer_type'] = validate_choice($input_data, 'customer_type', array('individual', 'corporate'), 'individual', $validation_errors);
    $clean_data['name'] = validate_text($input_data, 'name', 200, true, $validation_errors);
    $clean_data['gstin'] = validate_text($input_data, 'gstin', 15, false, $validation_errors);
    $clean_data['source'] = validate_choice($input_data, 'source', array('phone', 'whatsapp', 'email', 'website', 'walk_in', 'other'), 'phone', $validation_errors);
    $clean_data['status'] = validate_choice($input_data, 'status', array('active', 'inactive'), 'active', $validation_errors);
    $clean_data['notes'] = validate_text($input_data, 'notes', 5000, false, $validation_errors);

    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function customers_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'customer_type' => $row['customer_type'],
        'name' => $row['name'],
        'gstin' => $row['gstin'],
        'source' => $row['source'],
        'status' => $row['status'],
        'notes' => $row['notes'],
        'customer_code' => sprintf('CUS%05d', $row['id']),
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function customers_find($customer_id)
{
    $customer = db_fetch_one('SELECT * FROM customers WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($customer_id, org_id()));
    if (!$customer) {
        json_response(404, array('success' => false, 'message' => 'Customer not found'));
    }
    return $customer;
}

function customers_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());

    // Search by customer name, code, or any contact's name, mobile or email
    if ($search_text !== '') {
        $where_sql .= ' AND (name LIKE ? OR id = ? OR EXISTS (SELECT 1 FROM customer_contacts contact WHERE contact.customer_id = customers.id
            AND contact.deleted_at IS NULL AND (contact.name LIKE ? OR contact.mobile LIKE ? OR contact.email LIKE ?)))';
        $like_text = '%' . $search_text . '%';
        $customer_code_number = (int)preg_replace('/^CUS0*/i', '', $search_text);
        array_push($bind_values, $like_text, $customer_code_number, $like_text, $like_text, $like_text);
    }
    if (get_param('customer_type') !== '') {
        $where_sql .= ' AND customer_type = ?';
        $bind_values[] = get_param('customer_type');
    }
    if (get_param('status') !== '') {
        $where_sql .= ' AND status = ?';
        $bind_values[] = get_param('status');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM customers' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM customers' . $where_sql . ' ORDER BY name ASC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('customers_format', $rows), $total_records, $page_number, $records_per_page);
}

function customers_get($customer_id)
{
    $customer = customers_format(customers_find($customer_id));
    $customer['contacts'] = array_map('contacts_format', db_fetch_all(
        'SELECT * FROM customer_contacts WHERE customer_id = ? AND deleted_at IS NULL ORDER BY is_primary DESC, id', 'i', array($customer_id)));
    $customer['addresses'] = array_map('addresses_format', db_fetch_all(
        'SELECT * FROM customer_addresses WHERE customer_id = ? AND deleted_at IS NULL ORDER BY is_primary DESC, id', 'i', array($customer_id)));
    json_response(200, array('success' => true, 'data' => $customer));
}

// Creates the customer with contacts[] and addresses[] in one transaction
function customers_create()
{
    $request_data = get_json_input();
    list($customer_data, $validation_errors) = customers_validate($request_data);

    $contact_list = customers_validate_child_list($request_data, 'contacts', 'contacts_validate', $validation_errors);
    $address_list = customers_validate_child_list($request_data, 'addresses', 'addresses_validate', $validation_errors);

    if (count($contact_list) === 0) {
        $validation_errors['contacts'] = 'At least one contact is required';
    } elseif ($customer_data['customer_type'] === 'individual' && count($contact_list) > 1) {
        $validation_errors['contacts'] = 'An individual has one contact';
    }
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }
    foreach ($contact_list as $contact_data) {
        contacts_stop_if_duplicate($contact_data, 0, $request_data);
    }

    db_begin();
    $customer_data['organization_id'] = org_id();
    $customer_data['created_by'] = auth_require()['id'];
    $customer_id = customers_insert_row('customers', $customer_data);
    foreach ($contact_list as $contact_data) {
        $contact_data['customer_id'] = $customer_id;
        customers_insert_row('customer_contacts', $contact_data);
    }
    foreach ($address_list as $address_data) {
        $address_data['customer_id'] = $customer_id;
        customers_insert_row('customer_addresses', $address_data);
    }
    audit_log('create', 'customers', $customer_id, $customer_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Customer created',
        'data' => customers_format(customers_find($customer_id)),
    ));
}

function customers_update($customer_id)
{
    $existing_customer = customers_find($customer_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_customer, $request_data);
    list($clean_data, $validation_errors) = customers_validate($input_data, $customer_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $customer_id;
    $update_sql = 'UPDATE customers SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'customers', $customer_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Customer updated',
        'data' => customers_format(customers_find($customer_id)),
    ));
}

// Soft delete: the row stays in the database for history
function customers_delete($customer_id)
{
    $customer = customers_find($customer_id);
    db_execute('UPDATE customers SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($customer_id));
    audit_log('delete', 'customers', $customer_id);
    json_response(200, array('success' => true, 'message' => 'Customer deleted'));
}

// Validates contacts[] or addresses[] and makes exactly one of them primary
function customers_validate_child_list($request_data, $list_name, $validate_function, &$validation_errors)
{
    $submitted_items = (isset($request_data[$list_name]) && is_array($request_data[$list_name])) ? array_values($request_data[$list_name]) : array();
    $primary_position = 0;
    foreach ($submitted_items as $position => $item) {
        if (!empty($item['is_primary'])) {
            $primary_position = $position;
        }
    }

    $clean_items = array();
    foreach ($submitted_items as $position => $item) {
        list($clean_item, $item_errors) = $validate_function(is_array($item) ? $item : array(), 0);
        foreach ($item_errors as $field_name => $error_message) {
            $validation_errors["$list_name.$position.$field_name"] = $error_message;
        }
        $clean_item['is_primary'] = $position === $primary_position ? '1' : '0';
        $clean_items[] = $clean_item;
    }
    return $clean_items;
}

function customers_insert_row($table_name, $row_data)
{
    $column_names = array_keys($row_data);
    $insert_sql = 'INSERT INTO ' . $table_name . ' (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($row_data)), array_values($row_data));
    return (int)db_last_id();
}
