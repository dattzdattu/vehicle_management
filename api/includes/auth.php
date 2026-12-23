<?php
// Token and permission helpers (same JWT approach for web and mobile)
function auth_bearer_token()
{
    $header = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) $header = $_SERVER['HTTP_AUTHORIZATION'];
    elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) $header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    elseif (function_exists('getallheaders')) {
        foreach (getallheaders() as $header_name => $header_value) if (strtolower($header_name) === 'authorization') $header = $header_value;
    }
    return preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) ? $matches[1] : '';
}

function auth_unauthorized($message)
{
    header('WWW-Authenticate: Bearer');
    fail(401, $message);
}

// Creates a device session: short JWT + long refresh token (only its hash is stored)
function auth_issue_session($user_id, $device)
{
    $refresh = bin2hex(random_bytes(32));
    db_execute('INSERT INTO refresh_tokens (user_id, token_hash, device_name, expires_at)
                VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ' . (int)REFRESH_TTL_DAYS . ' DAY)',
        'iss', array($user_id, hash('sha256', $refresh), mb_substr($device, 0, 150)));
    $current_time = time();
    $token = jwt_encode(array('iss' => JWT_ISSUER, 'aud' => JWT_AUDIENCE, 'sub' => (int)$user_id,
        'sid' => (int)db_last_id(), 'iat' => $current_time, 'nbf' => $current_time, 'exp' => $current_time + JWT_TTL));
    return array('token' => $token, 'token_type' => 'Bearer', 'expires_in' => JWT_TTL, 'refresh_token' => $refresh);
}

function auth_load_user($id)
{
    $user_row = db_fetch_one('SELECT u.id, u.organization_id, o.name AS organization_name, o.status AS org_status,
                       o.deleted_at AS org_deleted_at, o.subscription_status, o.license_end_date,
                       u.name, u.email, u.mobile, u.role_id, r.code AS role
                       FROM users u
                       JOIN roles r ON r.id = u.role_id
                       LEFT JOIN organizations o ON o.id = u.organization_id
                       WHERE u.id = ? AND u.status = 1 AND u.deleted_at IS NULL', 'i', array($id));
    if (!$user_row) return null;

    if ($user_row['role'] !== 'saas_admin') {
        if ($user_row['organization_id'] === null || (int)$user_row['org_status'] !== 1 || $user_row['org_deleted_at'] !== null) {
            return null;
        }
        if ($user_row['subscription_status'] !== 'active'
            || ($user_row['license_end_date'] !== null && $user_row['license_end_date'] < gmdate('Y-m-d'))) {
            fail(403, 'Organization license expired or suspended. Contact Infipre support.');
        }
    }

    $permission_rows = db_fetch_all('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                          WHERE rp.role_id = ?', 'i', array($user_row['role_id']));
    $user_row['id'] = (int)$user_row['id'];
    $user_row['organization_id'] = $user_row['organization_id'] !== null ? (int)$user_row['organization_id'] : null;
    $user_row['role_id'] = (int)$user_row['role_id'];
    $user_row['permissions'] = array_column($permission_rows, 'code');
    unset($user_row['org_status'], $user_row['org_deleted_at']);
    return $user_row;
}

function auth_require()
{
    if (isset($GLOBALS['current_user'])) return $GLOBALS['current_user'];
    $token = auth_bearer_token();
    if ($token === '') auth_unauthorized('Authentication required');
    $payload = jwt_decode($token, $error);
    if ($payload === null) auth_unauthorized($error === 'expired' ? 'Token expired' : 'Invalid token');

    $session_id = isset($payload['sid']) ? (int)$payload['sid'] : 0;
    $session = db_fetch_one('SELECT id FROM refresh_tokens WHERE id = ? AND user_id = ? AND revoked_at IS NULL',
        'ii', array($session_id, (int)$payload['sub']));
    if (!$session) auth_unauthorized('Session ended, please log in again');

    $user = auth_load_user((int)$payload['sub']);
    if (!$user) auth_unauthorized('Account not found or disabled');
    $user['session_id'] = $session_id;
    $GLOBALS['current_user'] = $user;
    return $user;
}

function auth_can($permission_code)
{
    $user = auth_require();
    return $user['role'] === 'super_admin' || in_array($permission_code, $user['permissions'], true);
}

function auth_require_permission($permission_code)
{
    if (!auth_can($permission_code)) fail(403, 'You do not have permission to do this');
}

function auth_revoke_sessions($user_id, $except_id = 0)
{
    db_execute('UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND id <> ? AND revoked_at IS NULL',
        'ii', array($user_id, $except_id));
}
