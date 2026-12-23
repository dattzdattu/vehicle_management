<?php
// POST /auth/login | refresh | logout | change-password | forgot-password | reset-password
// GET  /auth/me
function auth_handle($method, $action)
{
    $post_actions = array('login' => 'auth_login', 'register' => 'auth_register', 'refresh' => 'auth_refresh', 'logout' => 'auth_logout',
        'change-password' => 'auth_change_password', 'forgot-password' => 'auth_forgot', 'reset-password' => 'auth_reset');
    if ($action === 'me' && $method === 'GET') ok(auth_require());
    if ($method === 'POST' && isset($post_actions[$action])) $post_actions[$action](get_json_input());
    fail(404, 'Not found');
}

// POST /auth/register : creates a new organization + its first Admin account
function auth_register($request_data)
{
    $errors = array();
    $org_name = validate_text($request_data, 'organization_name', 150, true, $errors);
    $name = validate_text($request_data, 'name', 150, true, $errors);
    $mobile = validate_text($request_data, 'mobile', 20, true, $errors);
    $email = validate_email($request_data, 'email', false, $errors);
    $password = isset($request_data['password']) ? $request_data['password'] : '';
    if (!is_valid_password($password)) {
        $errors['password'] = 'Use 8 to 72 characters';
    }
    if ($mobile !== null && db_fetch_one('SELECT id FROM users WHERE mobile = ?', 's', array($mobile))) {
        $errors['mobile'] = 'Already exists';
    }
    if ($email !== null && db_fetch_one('SELECT id FROM users WHERE email = ?', 's', array(strtolower($email)))) {
        $errors['email'] = 'Already exists';
    }
    if (count($errors) > 0) {
        validation_failed($errors);
    }

    db_begin();
    $start_date = gmdate('Y-m-d');
    $end_date = gmdate('Y-m-d', strtotime('+14 days'));
    db_execute(
        "INSERT INTO organizations (name, plan_name, license_start_date, license_end_date, max_drivers, subscription_status, owner_name, owner_mobile, owner_email, status)
         VALUES (?, 'trial', ?, ?, 10, 'active', ?, ?, ?, 1)",
        'ssssss',
        array($org_name, $start_date, $end_date, $name, $mobile, $email !== null ? strtolower($email) : null)
    );
    $organization_id = (int)db_last_id();
    org_seed_defaults($organization_id, $org_name);
    db_execute(
        "INSERT INTO users (organization_id, name, mobile, email, password_hash, role_id)
         SELECT ?, ?, ?, ?, ?, id FROM roles WHERE code = 'admin'",
        'issss',
        array($organization_id, $name, $mobile, $email !== null ? strtolower($email) : null, password_hash($password, PASSWORD_DEFAULT))
    );
    $user_id = (int)db_last_id();
    db_commit();

    $data = auth_issue_session($user_id, in_str($request_data, 'device_name'));
    $data['user'] = auth_load_user($user_id);
    ok($data, 'Organization and admin account created', 201);
}

function auth_find_login($login)
{
    return db_fetch_one('SELECT id, email, password_hash, status FROM users WHERE (email = ? OR mobile = ?) AND deleted_at IS NULL',
        'ss', array($login, $login));
}

function auth_check_attempts($login, $ip_address)
{
    $record = db_fetch_one('SELECT COUNT(*) AS c FROM login_attempts WHERE (login = ? OR ip = ?)
                         AND attempted_at > (NOW() - INTERVAL ' . (int)LOGIN_LOCK_MINUTES . ' MINUTE)', 'ss', array($login, $ip_address));
    if ((int)$record['c'] >= LOGIN_MAX_ATTEMPTS) fail(429, 'Too many failed attempts. Try again later.');
}

function auth_login($request_data)
{
    $login = strtolower(in_str($request_data, 'login'));
    $password = isset($request_data['password']) && is_string($request_data['password']) ? $request_data['password'] : '';
    if ($login === '' || $password === '') fail(422, 'Mobile/email and password are required');

    $ip_address = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    auth_check_attempts($login, $ip_address);
    $user_account = auth_find_login($login);
    if (!$user_account || (int)$user_account['status'] !== 1 || !password_verify($password, (string)$user_account['password_hash'])) {
        db_execute('INSERT INTO login_attempts (login, ip) VALUES (?, ?)', 'ss', array(mb_substr($login, 0, 150), $ip_address));
        fail(401, 'Invalid login or password');
    }
    $loaded_user = auth_load_user((int)$user_account['id']);
    if (!$loaded_user) fail(403, 'Organization is disabled');
    db_execute('DELETE FROM login_attempts WHERE login = ?', 's', array($login));
    db_execute('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($user_account['id']));
    $data = auth_issue_session((int)$user_account['id'], in_str($request_data, 'device_name'));
    $data['user'] = $loaded_user;
    ok($data);
}

// Works even after the access token has expired. The old refresh token is replaced.
function auth_refresh($request_data)
{
    $record = db_fetch_one('SELECT id, user_id, device_name FROM refresh_tokens
                         WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()',
        's', array(hash('sha256', in_str($request_data, 'refresh_token'))));
    if (!$record || !auth_load_user((int)$record['user_id'])) auth_unauthorized('Please log in again');
    $updated_rows = db_execute('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE id = ? AND revoked_at IS NULL', 'i', array($record['id']));
    if ($updated_rows !== 1) auth_unauthorized('Please log in again');
    ok(auth_issue_session((int)$record['user_id'], (string)$record['device_name']));
}

function auth_logout($request_data)
{
    $user = auth_require();
    db_execute('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($user['session_id']));
    ok(null, 'Logged out');
}

function auth_change_password($request_data)
{
    $user = auth_require();
    $record = db_fetch_one('SELECT password_hash FROM users WHERE id = ?', 'i', array($user['id']));
    if (!password_verify(in_str($request_data, 'current_password'), $record['password_hash'])) validation_failed(array('current_password' => 'Incorrect password'));
    $new_password = isset($request_data['new_password']) ? $request_data['new_password'] : null;
    if (!is_valid_password($new_password)) validation_failed(array('new_password' => 'Use 8 to 72 characters'));
    db_execute('UPDATE users SET password_hash = ? WHERE id = ?', 'si', array(password_hash($new_password, PASSWORD_DEFAULT), $user['id']));
    auth_revoke_sessions($user['id'], $user['session_id']);
    ok(null, 'Password changed');
}

// Sends a 6 digit code by email. PHP mail() must be configured on the server.
function auth_forgot($request_data)
{
    $user_account = auth_find_login(strtolower(in_str($request_data, 'login')));
    if ($user_account && $user_account['email'] && (int)$user_account['status'] === 1) {
        $recent = db_fetch_one('SELECT user_id FROM password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 2 MINUTE)', 'i', array($user_account['id']));
        if (!$recent) {
            $reset_code = (string)random_int(100000, 999999);
            db_execute('REPLACE INTO password_resets (user_id, code_hash, attempts, created_at) VALUES (?, ?, 0, NOW())',
                'is', array($user_account['id'], password_hash($reset_code, PASSWORD_DEFAULT)));
            if (!@mail($user_account['email'], 'Password reset code', "Your code is $reset_code. It is valid for 15 minutes.", 'From: ' . MAIL_FROM)) {
                error_log('Password reset mail could not be sent');
            }
        }
    }
    ok(null, 'If the account exists, a reset code has been sent to its email');
}

function auth_reset($request_data)
{
    $new_password = isset($request_data['new_password']) ? $request_data['new_password'] : null;
    if (!is_valid_password($new_password)) validation_failed(array('new_password' => 'Use 8 to 72 characters'));
    $user_account = auth_find_login(strtolower(in_str($request_data, 'login')));
    $reset_request = $user_account ? db_fetch_one('SELECT code_hash FROM password_resets WHERE user_id = ? AND attempts < 5
                            AND created_at > (NOW() - INTERVAL 15 MINUTE)', 'i', array($user_account['id'])) : null;
    if (!$reset_request || !password_verify(in_str($request_data, 'code'), $reset_request['code_hash'])) {
        if ($reset_request) db_execute('UPDATE password_resets SET attempts = attempts + 1 WHERE user_id = ?', 'i', array($user_account['id']));
        fail(422, 'Invalid or expired code');
    }
    db_execute('UPDATE users SET password_hash = ? WHERE id = ?', 'si', array(password_hash($new_password, PASSWORD_DEFAULT), $user_account['id']));
    db_execute('DELETE FROM password_resets WHERE user_id = ?', 'i', array($user_account['id']));
    auth_revoke_sessions((int)$user_account['id']);
    ok(null, 'Password reset. Please log in.');
}
