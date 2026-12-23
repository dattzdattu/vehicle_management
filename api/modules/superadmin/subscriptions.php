<?php
// Infipre Super Admin - Subscriptions & Manual Receipts:
// GET, POST /superadmin/subscriptions
// GET /superadmin/subscriptions/{id}

require_once __DIR__ . '/agencies.php';

function superadmin_subscriptions_handle($request_method, $sub_id = null)
{
    $user = auth_require();
    if ($user['role'] !== 'saas_admin') {
        fail(403, 'Infipre Super Admin only');
    }

    if ($request_method === 'GET' && $sub_id === null) {
        superadmin_subscriptions_list();
    } elseif ($request_method === 'POST' && $sub_id === null) {
        superadmin_subscriptions_create($user);
    } elseif ($request_method === 'GET' && $sub_id !== null) {
        $row = db_fetch_one(
            'SELECT s.*, o.name AS organization_name, o.subscription_status
             FROM saas_subscriptions s JOIN organizations o ON o.id = s.organization_id
             WHERE s.id = ?',
            'i',
            array((int)$sub_id)
        );
        if (!$row) {
            fail(404, 'Subscription not found');
        }
        ok($row);
    }

    fail(405, 'Method not allowed');
}

function superadmin_subscriptions_list()
{
    $page = max(1, (int)get_param('page', '1'));
    $per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $offset = ($page - 1) * $per_page;

    $where = array('o.deleted_at IS NULL');
    $types = '';
    $params = array();

    if (get_param('organization_id') !== '' && ctype_digit(get_param('organization_id'))) {
        $where[] = 's.organization_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('organization_id');
    }
    if (get_param('plan_name') !== '') {
        $where[] = 's.plan_name = ?';
        $types .= 's';
        $params[] = get_param('plan_name');
    }
    if (get_param('search') !== '') {
        $like = '%' . get_param('search') . '%';
        $where[] = '(o.name LIKE ? OR s.reference_number LIKE ? OR s.payment_mode LIKE ?)';
        $types .= 'sss';
        array_push($params, $like, $like, $like);
    }

    $where_sql = implode(' AND ', $where);
    $count_row = db_fetch_one(
        "SELECT COUNT(*) AS total FROM saas_subscriptions s JOIN organizations o ON o.id = s.organization_id WHERE $where_sql",
        $types,
        $params
    );
    $total = $count_row ? (int)$count_row['total'] : 0;

    $list_types = $types . 'ii';
    $list_params = array_merge($params, array($per_page, $offset));
    $rows = db_fetch_all(
        "SELECT s.*, o.name AS organization_name, o.subscription_status
         FROM saas_subscriptions s
         JOIN organizations o ON o.id = s.organization_id
         WHERE $where_sql
         ORDER BY s.id DESC LIMIT ? OFFSET ?",
        $list_types,
        $list_params
    );

    send_list_response($rows, $total, $page, $per_page);
}

function superadmin_subscriptions_create($user)
{
    $input = get_json_input();
    $errors = array();

    $org_id = read_field($input, 'organization_id');
    if (!ctype_digit($org_id) || !db_fetch_one('SELECT id FROM organizations WHERE id = ? AND deleted_at IS NULL', 'i', array((int)$org_id))) {
        $errors['organization_id'] = 'Select a valid agency';
    }
    $existing = ctype_digit($org_id) ? db_fetch_one('SELECT * FROM organizations WHERE id = ? AND deleted_at IS NULL', 'i', array((int)$org_id)) : null;

    $plan_name = validate_choice($input, 'plan_name', array('trial', 'standard', 'pro', 'enterprise'), $existing ? $existing['plan_name'] : 'standard', $errors);
    $start_date = validate_date($input, 'start_date', true, $errors);
    $end_date = validate_date($input, 'end_date', true, $errors);
    $max_drivers = validate_whole_number($input, 'max_drivers', false, $existing ? (string)$existing['max_drivers'] : '10', $errors);
    $amount = validate_amount($input, 'amount', false, '0', $errors);
    $payment_mode = validate_text($input, 'payment_mode', 40, false, $errors);
    $ref_no = validate_text($input, 'reference_number', 100, false, $errors);
    $notes = validate_text($input, 'notes', 500, false, $errors);

    if ($start_date && $end_date && $end_date < $start_date) {
        $errors['end_date'] = 'Must be on or after start_date';
    }
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    $drv = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE organization_id = ? AND deleted_at IS NULL', 'i', array((int)$org_id));
    if ($drv && (int)$max_drivers < (int)$drv['cnt']) {
        fail(409, 'Max drivers (' . $max_drivers . ') cannot be less than active drivers (' . $drv['cnt'] . ')');
    }

    db_begin();
    db_execute(
        "UPDATE organizations SET plan_name = ?, license_start_date = ?, license_end_date = ?, max_drivers = ?,
         subscription_status = 'active', status = 1 WHERE id = ?",
        'sssii',
        array($plan_name, $start_date, $end_date, (int)$max_drivers, (int)$org_id)
    );
    db_execute(
        'INSERT INTO saas_subscriptions (organization_id, plan_name, start_date, end_date, amount, payment_mode, reference_number, notes, recorded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'isssdsssi',
        array((int)$org_id, $plan_name, $start_date, $end_date, (float)$amount, $payment_mode, $ref_no, $notes, (int)$user['id'])
    );
    $new_id = (int)db_last_id();
    audit_log('record_subscription', 'saas_subscription', $new_id, array('organization_id' => (int)$org_id, 'plan_name' => $plan_name));
    db_commit();

    $row = db_fetch_one(
        'SELECT s.*, o.name AS organization_name, o.subscription_status
         FROM saas_subscriptions s JOIN organizations o ON o.id = s.organization_id WHERE s.id = ?',
        'i',
        array($new_id)
    );
    ok($row, 'Subscription recorded', 201);
}

