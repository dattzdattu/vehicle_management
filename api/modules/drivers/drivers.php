<?php
// Driver master. Send "password" to also create the app login (the mobile number is the login).

function drivers_handle($request_method, $driver_id)
{
    if ($request_method === 'GET' && $driver_id === null) {
        drivers_list();
    } elseif ($request_method === 'GET') {
        drivers_get($driver_id);
    } elseif ($request_method === 'POST' && $driver_id === null) {
        drivers_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $driver_id !== null) {
        drivers_update($driver_id);
    } elseif ($request_method === 'DELETE' && $driver_id !== null) {
        drivers_delete($driver_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function drivers_validate($input_data, $driver_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['full_name'] = validate_text($input_data, 'full_name', 150, true, $validation_errors);
    $clean_data['mobile'] = validate_text($input_data, 'mobile', 20, true, $validation_errors);
    $clean_data['email'] = validate_email($input_data, 'email', false, $validation_errors);
    $clean_data['address'] = validate_text($input_data, 'address', 500, false, $validation_errors);
    $clean_data['emergency_name'] = validate_text($input_data, 'emergency_name', 150, false, $validation_errors);
    $clean_data['emergency_mobile'] = validate_text($input_data, 'emergency_mobile', 20, false, $validation_errors);
    $clean_data['joining_date'] = validate_date($input_data, 'joining_date', false, $validation_errors);
    $clean_data['employment_type'] = validate_choice($input_data, 'employment_type', array('employee', 'contract'), 'employee', $validation_errors);
    $clean_data['licence_number'] = validate_text($input_data, 'licence_number', 40, true, $validation_errors);
    $clean_data['licence_class'] = validate_text($input_data, 'licence_class', 40, true, $validation_errors);
    $clean_data['licence_issue'] = validate_date($input_data, 'licence_issue', false, $validation_errors);
    $clean_data['licence_expiry'] = validate_date($input_data, 'licence_expiry', true, $validation_errors);
    $clean_data['status'] = validate_choice($input_data, 'status', array('available', 'on_leave', 'unavailable', 'suspended', 'inactive'), 'available', $validation_errors);
    $clean_data['notes'] = validate_text($input_data, 'notes', 2000, false, $validation_errors);

    if ($clean_data['mobile'] !== null && is_value_taken('drivers', 'mobile', $clean_data['mobile'], $driver_id)) {
        $validation_errors['mobile'] = 'Already exists';
    }
    if ($clean_data['licence_number'] !== null && is_value_taken('drivers', 'licence_number', $clean_data['licence_number'], $driver_id)) {
        $validation_errors['licence_number'] = 'Already exists';
    }
    $new_password = isset($input_data['password']) ? $input_data['password'] : '';
    if ($new_password !== '' && !is_valid_password($new_password)) {
        $validation_errors['password'] = 'Use 8 to 72 characters';
    }
    $linked_driver = $driver_id === null ? null : db_fetch_one('SELECT user_id FROM drivers WHERE id = ? AND organization_id = ?', 'ii', array($driver_id, org_id()));
    $login_user_id = $linked_driver ? (int)$linked_driver['user_id'] : 0;
    if (($new_password !== '' || $login_user_id > 0)
        && db_fetch_one('SELECT id FROM users WHERE (mobile = ? OR email = ?) AND id <> ?', 'ssi', array($clean_data['mobile'], $clean_data['email'], $login_user_id))) {
        $validation_errors['mobile'] = 'Mobile or email is used by another login';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function drivers_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'full_name' => $row['full_name'],
        'mobile' => $row['mobile'],
        'email' => $row['email'],
        'address' => $row['address'],
        'emergency_name' => $row['emergency_name'],
        'emergency_mobile' => $row['emergency_mobile'],
        'joining_date' => $row['joining_date'],
        'employment_type' => $row['employment_type'],
        'licence_number' => $row['licence_number'],
        'licence_class' => $row['licence_class'],
        'licence_issue' => $row['licence_issue'],
        'licence_expiry' => $row['licence_expiry'],
        'status' => $row['status'],
        'notes' => $row['notes'],
        'driver_code' => sprintf('DRV%04d', $row['id']),
        'has_login' => $row['user_id'] !== null,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function drivers_find($driver_id)
{
    $driver = db_fetch_one('SELECT * FROM drivers WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($driver_id, org_id()));
    if (!$driver) {
        json_response(404, array('success' => false, 'message' => 'Driver not found'));
    }
    return $driver;
}

function drivers_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());

    if ($search_text !== '') {
        $where_sql .= ' AND (full_name LIKE ? OR mobile LIKE ? OR licence_number LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
    }
    if (get_param('status') !== '') {
        $where_sql .= ' AND status = ?';
        $bind_values[] = get_param('status');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM drivers' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM drivers' . $where_sql . ' ORDER BY full_name ASC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('drivers_format', $rows), $total_records, $page_number, $records_per_page);
}

function drivers_get($driver_id)
{
    json_response(200, array('success' => true, 'data' => drivers_format(drivers_find($driver_id))));
}

function drivers_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = drivers_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    $org_row = db_fetch_one('SELECT max_drivers FROM organizations WHERE id = ?', 'i', array(org_id()));
    $drv_count = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE organization_id = ? AND deleted_at IS NULL', 'i', array(org_id()));
    if ($org_row && (int)$drv_count['cnt'] >= (int)$org_row['max_drivers']) {
        fail(409, 'Driver limit (' . $org_row['max_drivers'] . ') reached for your current plan');
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    if (!empty($request_data['password'])) {
        $clean_data['user_id'] = drivers_save_login($clean_data, $request_data['password'], 0);
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO drivers (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_driver_id = (int)db_last_id();
    audit_log('create', 'drivers', $new_driver_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Driver created',
        'data' => drivers_format(drivers_find($new_driver_id)),
    ));
}

function drivers_update($driver_id)
{
    $existing_driver = drivers_find($driver_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_driver, $request_data);
    list($clean_data, $validation_errors) = drivers_validate($input_data, $driver_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $login_user_id = (int)$existing_driver['user_id'];
    $new_password = isset($request_data['password']) ? $request_data['password'] : '';
    if ($login_user_id > 0 || $new_password !== '') {
        $clean_data['user_id'] = drivers_save_login($clean_data, $new_password, $login_user_id);
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $driver_id;
    $update_sql = 'UPDATE drivers SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'drivers', $driver_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Driver updated',
        'data' => drivers_format(drivers_find($driver_id)),
    ));
}

// Soft delete: the row stays in the database for history
function drivers_delete($driver_id)
{
    $driver = drivers_find($driver_id);
    if ($driver['user_id']) {
        db_execute('UPDATE users SET status = 0 WHERE id = ?', 'i', array($driver['user_id']));
        auth_revoke_sessions((int)$driver['user_id']);
    }
    db_execute('UPDATE drivers SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($driver_id));
    audit_log('delete', 'drivers', $driver_id);
    json_response(200, array('success' => true, 'message' => 'Driver deleted'));
}

// Creates or updates the driver's app login. Returns the user id.
function drivers_save_login($driver_data, $new_password, $login_user_id)
{
    $login_status = in_array($driver_data['status'], array('suspended', 'inactive'), true) ? 0 : 1;

    if ($login_user_id === 0) {
        $driver_role = db_fetch_one("SELECT id FROM roles WHERE code = 'driver'");
        db_execute(
            'INSERT INTO users (organization_id, name, mobile, email, password_hash, role_id, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'issssii',
            array(org_id(), $driver_data['full_name'], $driver_data['mobile'], $driver_data['email'],
                password_hash($new_password, PASSWORD_DEFAULT), $driver_role['id'], $login_status)
        );
        return (int)db_last_id();
    }

    db_execute('UPDATE users SET name = ?, mobile = ?, email = ?, status = ? WHERE id = ?', 'sssii',
        array($driver_data['full_name'], $driver_data['mobile'], $driver_data['email'], $login_status, $login_user_id));
    if ($new_password !== '') {
        db_execute('UPDATE users SET password_hash = ? WHERE id = ?', 'si', array(password_hash($new_password, PASSWORD_DEFAULT), $login_user_id));
    }
    if ($new_password !== '' || $login_status === 0) {
        auth_revoke_sessions($login_user_id);
    }
    return $login_user_id;
}
