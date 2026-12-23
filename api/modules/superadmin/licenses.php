<?php
// Infipre Super Admin - Licenses (Driver Seat Allocation & License Dates):
// GET /superadmin/licenses
// GET, PUT, PATCH /superadmin/licenses/{agency_id}

require_once __DIR__ . '/agencies.php';

function superadmin_licenses_handle($request_method, $agency_id = null)
{
    $user = auth_require();
    if ($user['role'] !== 'saas_admin') {
        fail(403, 'Infipre Super Admin only');
    }

    if ($request_method === 'GET' && $agency_id === null) {
        superadmin_licenses_list();
    } elseif ($request_method === 'GET' && $agency_id !== null) {
        superadmin_licenses_get($agency_id);
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $agency_id !== null) {
        superadmin_licenses_update($agency_id);
    }

    fail(405, 'Method not allowed');
}

function superadmin_licenses_list()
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
    if (get_param('plan_name') !== '') {
        $where[] = 'o.plan_name = ?';
        $types .= 's';
        $params[] = get_param('plan_name');
    }
    if (get_param('search') !== '') {
        $like = '%' . get_param('search') . '%';
        $where[] = '(o.name LIKE ? OR o.owner_name LIKE ?)';
        $types .= 'ss';
        array_push($params, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_row = db_fetch_one("SELECT COUNT(*) AS total FROM organizations o WHERE $where_sql", $types, $params);
    $total = $count_row ? (int)$count_row['total'] : 0;

    $list_types = $types . 'ii';
    $list_params = array_merge($params, array($per_page, $offset));
    $rows = db_fetch_all(
        "SELECT o.id, o.name, o.owner_name, o.plan_name, o.license_start_date, o.license_end_date,
                o.max_drivers, o.subscription_status, o.status,
                (SELECT COUNT(*) FROM drivers d WHERE d.organization_id = o.id AND d.deleted_at IS NULL) AS driver_count
         FROM organizations o
         WHERE $where_sql
         ORDER BY o.license_end_date ASC, o.id DESC LIMIT ? OFFSET ?",
        $list_types,
        $list_params
    );

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['max_drivers'] = (int)$r['max_drivers'];
        $r['driver_count'] = (int)$r['driver_count'];
        $r['status'] = (bool)$r['status'];
    }
    send_list_response($rows, $total, $page, $per_page);
}

function superadmin_licenses_get($agency_id)
{
    $row = superadmin_agencies_find($agency_id);
    $drv = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE organization_id = ? AND deleted_at IS NULL', 'i', array((int)$agency_id));
    ok(array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'owner_name' => $row['owner_name'],
        'plan_name' => $row['plan_name'],
        'license_start_date' => $row['license_start_date'],
        'license_end_date' => $row['license_end_date'],
        'max_drivers' => (int)$row['max_drivers'],
        'driver_count' => (int)$drv['cnt'],
        'subscription_status' => $row['subscription_status'],
    ));
}

function superadmin_licenses_update($agency_id)
{
    $existing = superadmin_agencies_find($agency_id);
    $input = array_merge($existing, get_json_input());
    $errors = array();

    $plan_name = validate_choice($input, 'plan_name', array('trial', 'standard', 'pro', 'enterprise'), $existing['plan_name'], $errors);
    $max_drivers = validate_whole_number($input, 'max_drivers', true, null, $errors);
    $start_date = validate_date($input, 'license_start_date', false, $errors);
    $end_date = validate_date($input, 'license_end_date', false, $errors);
    $sub_status = validate_choice($input, 'subscription_status', array('trial', 'active', 'grace', 'expired', 'suspended'), $existing['subscription_status'], $errors);

    if ($start_date && $end_date && $end_date < $start_date) {
        $errors['license_end_date'] = 'Must be on or after license_start_date';
    }
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    // Prevent reducing licensed seats below active drivers
    $drv = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE organization_id = ? AND deleted_at IS NULL', 'i', array((int)$agency_id));
    $active_drivers = $drv ? (int)$drv['cnt'] : 0;
    if ((int)$max_drivers < $active_drivers) {
        fail(409, 'Cannot reduce max_drivers (' . $max_drivers . ') below active drivers (' . $active_drivers . ')');
    }

    $active_flag = $sub_status === 'suspended' ? 0 : 1;
    db_execute(
        'UPDATE organizations SET plan_name = ?, license_start_date = ?, license_end_date = ?,
         max_drivers = ?, subscription_status = ?, status = ? WHERE id = ?',
        'sssisii',
        array($plan_name, $start_date, $end_date, (int)$max_drivers, $sub_status, $active_flag, (int)$agency_id)
    );
    audit_log('update_license', 'organization', (int)$agency_id, array('max_drivers' => (int)$max_drivers, 'subscription_status' => $sub_status));

    superadmin_licenses_get($agency_id);
}

