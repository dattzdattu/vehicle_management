<?php
// Staff logins. The password is stored only as a hash and is never returned.

function users_handle($request_method, $user_id)
{
    if ($request_method !== 'GET' && $user_id !== null) {
        $target_user = db_fetch_one('SELECT roles.code FROM users JOIN roles ON roles.id = users.role_id WHERE users.id = ? AND users.organization_id = ?', 'ii', array($user_id, org_id()));
        if ($target_user && $target_user['code'] === 'super_admin' && auth_require()['role'] !== 'super_admin') {
            json_response(403, array('success' => false, 'message' => 'Only a Super Admin can change this account'));
        }
    }
    if ($request_method === 'GET' && $user_id === null) {
        users_list();
    } elseif ($request_method === 'GET') {
        users_get($user_id);
    } elseif ($request_method === 'POST' && $user_id === null) {
        users_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $user_id !== null) {
        users_update($user_id);
    } elseif ($request_method === 'DELETE' && $user_id !== null) {
        users_delete($user_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function users_validate($input_data, $user_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 150, true, $validation_errors);
    $clean_data['email'] = validate_email($input_data, 'email', false, $validation_errors);
    $clean_data['mobile'] = validate_text($input_data, 'mobile', 20, true, $validation_errors);
    $clean_data['role_id'] = validate_record_id($input_data, 'role_id', 'roles', $validation_errors);
    $clean_data['status'] = validate_yes_no($input_data, 'status', '1', $validation_errors);

    if ($clean_data['email'] !== null && is_value_taken('users', 'email', $clean_data['email'], $user_id)) {
        $validation_errors['email'] = 'Already exists';
    }
    if ($clean_data['mobile'] !== null && is_value_taken('users', 'mobile', $clean_data['mobile'], $user_id)) {
        $validation_errors['mobile'] = 'Already exists';
    }
    $logged_in_user = auth_require();
    $new_password = isset($input_data['password']) ? $input_data['password'] : '';
    if (($user_id === null || $new_password !== '') && !is_valid_password($new_password)) {
        $validation_errors['password'] = 'Use 8 to 72 characters';
    }
    $selected_role = db_fetch_one('SELECT code FROM roles WHERE id = ?', 's', array($clean_data['role_id']));
    if ($selected_role && $selected_role['code'] === 'super_admin' && $logged_in_user['role'] !== 'super_admin') {
        $validation_errors['role_id'] = 'You cannot give this role';
    }
    if ($user_id === $logged_in_user['id'] && ($clean_data['status'] === '0' || (int)$clean_data['role_id'] !== $logged_in_user['role_id'])) {
        $validation_errors['status'] = 'You cannot disable or change your own role';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function users_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'email' => $row['email'],
        'mobile' => $row['mobile'],
        'role_id' => to_whole_number($row['role_id']),
        'status' => (bool)$row['status'],
        'last_login_at' => $row['last_login_at'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function users_find($user_id)
{
    $user = db_fetch_one('SELECT * FROM users WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($user_id, org_id()));
    if (!$user) {
        json_response(404, array('success' => false, 'message' => 'User not found'));
    }
    return $user;
}

function users_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());

    if ($search_text !== '') {
        $where_sql .= ' AND (name LIKE ? OR email LIKE ? OR mobile LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
        $bind_values[] = '%' . $search_text . '%';
    }
    if (get_param('role_id') !== '') {
        $where_sql .= ' AND role_id = ?';
        $bind_values[] = get_param('role_id');
    }
    if (get_param('status') !== '') {
        $where_sql .= ' AND status = ?';
        $bind_values[] = get_param('status');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM users' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM users' . $where_sql . ' ORDER BY name ASC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('users_format', $rows), $total_records, $page_number, $records_per_page);
}

function users_get($user_id)
{
    json_response(200, array('success' => true, 'data' => users_format(users_find($user_id))));
}

function users_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = users_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $clean_data['password_hash'] = password_hash($request_data['password'], PASSWORD_DEFAULT);
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO users (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_user_id = (int)db_last_id();
    audit_log('create', 'users', $new_user_id, array_diff_key($clean_data, array('password_hash' => '')));
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'User created',
        'data' => users_format(users_find($new_user_id)),
    ));
}

function users_update($user_id)
{
    $existing_user = users_find($user_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_user, $request_data);
    list($clean_data, $validation_errors) = users_validate($input_data, $user_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    if (!empty($request_data['password'])) {
        $clean_data['password_hash'] = password_hash($request_data['password'], PASSWORD_DEFAULT);
    }
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $user_id;
    $update_sql = 'UPDATE users SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'users', $user_id, array_diff_key($clean_data, array('password_hash' => '')));
    db_commit();
    // A new password or a disabled account ends the user's other sessions
    if (isset($clean_data['password_hash']) || $clean_data['status'] === '0') {
        $logged_in_user = auth_require();
        $session_to_keep = $user_id === $logged_in_user['id'] ? $logged_in_user['session_id'] : 0;
        auth_revoke_sessions($user_id, $session_to_keep);
    }

    json_response(200, array(
        'success' => true,
        'message' => 'User updated',
        'data' => users_format(users_find($user_id)),
    ));
}

// Soft delete: the row stays in the database for history
function users_delete($user_id)
{
    $user = users_find($user_id);
    if ($user_id === auth_require()['id']) {
        json_response(409, array('success' => false, 'message' => 'You cannot delete your own account'));
    }
    auth_revoke_sessions($user_id);
    db_execute('UPDATE users SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($user_id));
    audit_log('delete', 'users', $user_id);
    json_response(200, array('success' => true, 'message' => 'User deleted'));
}
