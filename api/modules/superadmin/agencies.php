<?php
// Infipre Super Admin - Agencies:
// GET, POST /superadmin/agencies
// GET, PUT, PATCH /superadmin/agencies/{id}
// POST /superadmin/agencies/{id}/suspend | activate

function superadmin_agencies_handle($request_method, $agency_id = null, $action = '')
{
    $user = auth_require();
    if ($user['role'] !== 'saas_admin') {
        fail(403, 'Infipre Super Admin only');
    }

    if ($request_method === 'GET' && $agency_id === null && $action === '') {
        superadmin_agencies_list();
    } elseif ($request_method === 'POST' && $agency_id === null && $action === '') {
        superadmin_agencies_create($user);
    } elseif ($request_method === 'GET' && $agency_id !== null && $action === '') {
        superadmin_agencies_get($agency_id);
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $agency_id !== null && $action === '') {
        superadmin_agencies_update($agency_id);
    } elseif ($request_method === 'POST' && $agency_id !== null && $action === 'suspend') {
        superadmin_agencies_set_status($agency_id, 'suspended', 0);
    } elseif ($request_method === 'POST' && $agency_id !== null && $action === 'activate') {
        superadmin_agencies_set_status($agency_id, 'active', 1);
    }

    fail(405, 'Method not allowed');
}

function superadmin_agencies_find($agency_id)
{
    $row = db_fetch_one('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', 'i', array((int)$agency_id));
    if (!$row) {
        fail(404, 'Agency not found');
    }
    return $row;
}

function superadmin_agencies_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'plan_name' => $row['plan_name'],
        'license_start_date' => $row['license_start_date'],
        'license_end_date' => $row['license_end_date'],
        'max_drivers' => (int)$row['max_drivers'],
        'subscription_status' => $row['subscription_status'],
        'owner_name' => $row['owner_name'],
        'owner_mobile' => $row['owner_mobile'],
        'owner_email' => $row['owner_email'],
        'notes' => $row['notes'],
        'status' => (bool)$row['status'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

function superadmin_agencies_list()
{
    $page = max(1, (int)get_param('page', '1'));
    $per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $offset = ($page - 1) * $per_page;

    $where = array('o.deleted_at IS NULL');
    $types = '';
    $params = array();

    if (get_param('subscription_status') !== '') {
        $where[] = 'o.subscription_status = ?';
        $types .= 's';
        $params[] = get_param('subscription_status');
    }
    if (get_param('search') !== '') {
        $like = '%' . get_param('search') . '%';
        $where[] = '(o.name LIKE ? OR o.owner_name LIKE ? OR o.owner_mobile LIKE ? OR o.owner_email LIKE ?)';
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_row = db_fetch_one("SELECT COUNT(*) AS total FROM organizations o WHERE $where_sql", $types, $params);
    $total = $count_row ? (int)$count_row['total'] : 0;

    $list_types = $types . 'ii';
    $list_params = array_merge($params, array($per_page, $offset));
    $rows = db_fetch_all(
        "SELECT o.*,
                (SELECT COUNT(*) FROM drivers d WHERE d.organization_id = o.id AND d.deleted_at IS NULL) AS driver_count
         FROM organizations o
         WHERE $where_sql
         ORDER BY o.id DESC LIMIT ? OFFSET ?",
        $list_types,
        $list_params
    );

    $data = array();
    foreach ($rows as $row) {
        $item = superadmin_agencies_format($row);
        $item['driver_count'] = (int)$row['driver_count'];
        $data[] = $item;
    }
    send_list_response($data, $total, $page, $per_page);
}

function superadmin_agencies_get($agency_id)
{
    $row = superadmin_agencies_find($agency_id);
    $data = superadmin_agencies_format($row);
    $drv = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE organization_id = ? AND deleted_at IS NULL', 'i', array((int)$agency_id));
    $bkg = db_fetch_one('SELECT COUNT(*) AS cnt FROM bookings WHERE organization_id = ? AND deleted_at IS NULL', 'i', array((int)$agency_id));

    $data['driver_count'] = (int)$drv['cnt'];
    $data['booking_count'] = (int)$bkg['cnt'];
    ok($data);
}

function superadmin_agencies_create($user)
{
    $input = get_json_input();
    $errors = array();
    $org_name = validate_text($input, 'name', 150, true, $errors);
    $owner_name = validate_text($input, 'owner_name', 150, true, $errors);
    $owner_mobile = validate_text($input, 'owner_mobile', 20, true, $errors);
    $owner_email = validate_email($input, 'owner_email', false, $errors);
    $plan_name = validate_choice($input, 'plan_name', array('trial', 'standard', 'pro', 'enterprise'), 'standard', $errors);
    $max_drivers = validate_whole_number($input, 'max_drivers', false, '10', $errors);
    $start_date = validate_date($input, 'license_start_date', false, $errors) ?: gmdate('Y-m-d');
    $end_date = validate_date($input, 'license_end_date', false, $errors) ?: gmdate('Y-m-d', strtotime('+1 year'));
    $notes = validate_text($input, 'notes', 1000, false, $errors);

    $password = isset($input['password']) ? $input['password'] : '';
    if (!is_valid_password($password)) {
        $errors['password'] = 'Use 8 to 72 characters';
    }
    if ($owner_mobile !== null && db_fetch_one('SELECT id FROM users WHERE mobile = ?', 's', array($owner_mobile))) {
        $errors['owner_mobile'] = 'Mobile already registered';
    }
    if ($owner_email !== null && db_fetch_one('SELECT id FROM users WHERE email = ?', 's', array(strtolower($owner_email)))) {
        $errors['owner_email'] = 'Email already registered';
    }
    if ($end_date < $start_date) {
        $errors['license_end_date'] = 'Must be on or after license_start_date';
    }
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    db_execute(
        "INSERT INTO organizations (name, plan_name, license_start_date, license_end_date, max_drivers, subscription_status, owner_name, owner_mobile, owner_email, notes, status)
         VALUES (?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, 1)",
        'ssssissss',
        array($org_name, $plan_name, $start_date, $end_date, (int)$max_drivers, $owner_name, $owner_mobile, $owner_email !== null ? strtolower($owner_email) : null, $notes)
    );
    $new_id = (int)db_last_id();
    org_seed_defaults($new_id, $org_name);
    db_execute(
        "INSERT INTO users (organization_id, name, mobile, email, password_hash, role_id)
         SELECT ?, ?, ?, ?, ?, id FROM roles WHERE code = 'admin'",
        'issss',
        array($new_id, $owner_name, $owner_mobile, $owner_email !== null ? strtolower($owner_email) : null, password_hash($password, PASSWORD_DEFAULT))
    );
    audit_log('create_agency', 'organization', $new_id, array('plan_name' => $plan_name, 'created_by' => $user['id']));
    db_commit();

    ok(superadmin_agencies_format(superadmin_agencies_find($new_id)), 'Agency created', 201);
}

function superadmin_agencies_update($agency_id)
{
    $existing = superadmin_agencies_find($agency_id);
    $input = array_merge($existing, get_json_input());
    $errors = array();

    $name = validate_text($input, 'name', 150, true, $errors);
    $plan_name = validate_choice($input, 'plan_name', array('trial', 'standard', 'pro', 'enterprise'), $existing['plan_name'], $errors);
    $max_drivers = validate_whole_number($input, 'max_drivers', true, null, $errors);
    $start_date = validate_date($input, 'license_start_date', false, $errors);
    $end_date = validate_date($input, 'license_end_date', false, $errors);
    $sub_status = validate_choice($input, 'subscription_status', array('trial', 'active', 'grace', 'expired', 'suspended'), 'active', $errors);
    $owner_name = validate_text($input, 'owner_name', 150, false, $errors);
    $owner_mobile = validate_text($input, 'owner_mobile', 20, false, $errors);
    $owner_email = validate_email($input, 'owner_email', false, $errors);
    $notes = validate_text($input, 'notes', 1000, false, $errors);
    $status = validate_yes_no($input, 'status', '1', $errors);

    if ($start_date && $end_date && $end_date < $start_date) {
        $errors['license_end_date'] = 'Must be on or after license_start_date';
    }
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $drv = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE organization_id = ? AND deleted_at IS NULL', 'i', array((int)$agency_id));
    if ($drv && (int)$max_drivers < (int)$drv['cnt']) {
        fail(409, 'Max drivers (' . $max_drivers . ') cannot be less than active drivers (' . $drv['cnt'] . ')');
    }

    db_execute(
        'UPDATE organizations SET name = ?, plan_name = ?, license_start_date = ?, license_end_date = ?,
         max_drivers = ?, subscription_status = ?, owner_name = ?, owner_mobile = ?, owner_email = ?,
         notes = ?, status = ? WHERE id = ?',
        'ssssisssssii',
        array($name, $plan_name, $start_date, $end_date, (int)$max_drivers, $sub_status, $owner_name, $owner_mobile, $owner_email, $notes, (int)$status, (int)$agency_id)
    );
    audit_log('update_agency', 'organization', (int)$agency_id);
    ok(superadmin_agencies_format(superadmin_agencies_find($agency_id)), 'Agency updated');
}

function superadmin_agencies_set_status($agency_id, $sub_status, $active_flag)
{
    superadmin_agencies_find($agency_id);
    db_execute(
        'UPDATE organizations SET subscription_status = ?, status = ? WHERE id = ?',
        'sii',
        array($sub_status, (int)$active_flag, (int)$agency_id)
    );
    audit_log(($active_flag ? 'activate' : 'suspend') . '_agency', 'organization', (int)$agency_id);
    ok(superadmin_agencies_format(superadmin_agencies_find($agency_id)), 'Agency status updated');
}

