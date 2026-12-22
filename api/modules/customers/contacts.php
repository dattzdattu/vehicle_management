<?php
// Contact persons of a customer: /customers/{customer_id}/contacts

function contacts_handle($request_method, $customer_id, $contact_id)
{
    if ($request_method === 'GET' && $contact_id === null) {
        contacts_list($customer_id);
    } elseif ($request_method === 'GET') {
        contacts_get($customer_id, $contact_id);
    } elseif ($request_method === 'POST' && $contact_id === null) {
        contacts_create($customer_id);
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $contact_id !== null) {
        contacts_update($customer_id, $contact_id);
    } elseif ($request_method === 'DELETE' && $contact_id !== null) {
        contacts_delete($customer_id, $contact_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function contacts_validate($input_data, $customer_id, $contact_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 150, true, $validation_errors);
    $clean_data['designation'] = validate_text($input_data, 'designation', 100, false, $validation_errors);
    $clean_data['mobile'] = validate_text($input_data, 'mobile', 20, true, $validation_errors);
    $clean_data['alternate_mobile'] = validate_text($input_data, 'alternate_mobile', 20, false, $validation_errors);
    $clean_data['email'] = validate_email($input_data, 'email', false, $validation_errors);
    $clean_data['is_primary'] = validate_yes_no($input_data, 'is_primary', '0', $validation_errors);

    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function contacts_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'designation' => $row['designation'],
        'mobile' => $row['mobile'],
        'alternate_mobile' => $row['alternate_mobile'],
        'email' => $row['email'],
        'is_primary' => (bool)$row['is_primary'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function contacts_find($customer_id, $contact_id)
{
    $contact = db_fetch_one('SELECT * FROM customer_contacts WHERE id = ? AND deleted_at IS NULL AND customer_id = ?', 'ii', array($contact_id, $customer_id));
    if (!$contact) {
        json_response(404, array('success' => false, 'message' => 'Contact not found'));
    }
    return $contact;
}

function contacts_list($customer_id)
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
        $where_sql .= ' AND (name LIKE ? OR mobile LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM customer_contacts' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM customer_contacts' . $where_sql . ' ORDER BY is_primary DESC, id ASC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('contacts_format', $rows), $total_records, $page_number, $records_per_page);
}

function contacts_get($customer_id, $contact_id)
{
    json_response(200, array('success' => true, 'data' => contacts_format(contacts_find($customer_id, $contact_id))));
}

function contacts_create($customer_id)
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = contacts_validate($request_data, $customer_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }
    $clean_data['customer_id'] = $customer_id;

    db_begin();
    $customer = customers_find($customer_id);
    if ($customer['customer_type'] === 'individual'
        && db_fetch_one('SELECT id FROM customer_contacts WHERE customer_id = ? AND deleted_at IS NULL', 'i', array($customer_id))) {
        json_response(409, array('success' => false, 'message' => 'An individual has one contact'));
    }
    contacts_stop_if_duplicate($clean_data, $customer_id, $request_data);
    if ($clean_data['is_primary'] === '1') {
        db_execute('UPDATE customer_contacts SET is_primary = 0 WHERE customer_id = ?', 'i', array($customer_id));
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO customer_contacts (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_contact_id = (int)db_last_id();
    audit_log('create', 'customer_contacts', $new_contact_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Contact created',
        'data' => contacts_format(contacts_find($customer_id, $new_contact_id)),
    ));
}

function contacts_update($customer_id, $contact_id)
{
    $existing_contact = contacts_find($customer_id, $contact_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_contact, $request_data);
    list($clean_data, $validation_errors) = contacts_validate($input_data, $customer_id, $contact_id);
    if ($existing_contact['is_primary'] && $clean_data['is_primary'] !== '1') {
        $validation_errors['is_primary'] = 'Make another contact primary instead';
    }
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    contacts_stop_if_duplicate($clean_data, $customer_id, $request_data);
    if ($clean_data['is_primary'] === '1') {
        db_execute('UPDATE customer_contacts SET is_primary = 0 WHERE customer_id = ?', 'i', array($customer_id));
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $contact_id;
    $update_sql = 'UPDATE customer_contacts SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'customer_contacts', $contact_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Contact updated',
        'data' => contacts_format(contacts_find($customer_id, $contact_id)),
    ));
}

// Soft delete: the row stays in the database for history
function contacts_delete($customer_id, $contact_id)
{
    $contact = contacts_find($customer_id, $contact_id);
    if ($contact['is_primary']) {
        json_response(409, array('success' => false, 'message' => 'Make another contact primary before deleting this one'));
    }
    db_execute('UPDATE customer_contacts SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($contact_id));
    audit_log('delete', 'customer_contacts', $contact_id);
    json_response(200, array('success' => true, 'message' => 'Contact deleted'));
}

// Warns when another customer has the same mobile or email. Send "allow_duplicate": true to override.
function contacts_stop_if_duplicate($contact_data, $customer_id, $request_data)
{
    if (!empty($request_data['allow_duplicate']) && auth_can('customers.override_duplicate')) {
        return;
    }
    $duplicate_customer = db_fetch_one(
        'SELECT contact.customer_id, customer.name FROM customer_contacts contact
         JOIN customers customer ON customer.id = contact.customer_id
         WHERE contact.deleted_at IS NULL AND customer.deleted_at IS NULL AND customer.organization_id = ? AND contact.customer_id <> ?
           AND (contact.mobile = ? OR contact.email = ?) LIMIT 1',
        'iiss',
        array(org_id(), $customer_id, $contact_data['mobile'], $contact_data['email'])
    );
    if ($duplicate_customer) {
        json_response(409, array(
            'success' => false,
            'code' => 'duplicate_customer',
            'message' => 'A customer with this mobile or email already exists',
            'data' => array('customer_id' => (int)$duplicate_customer['customer_id'], 'name' => $duplicate_customer['name']),
        ));
    }
}
