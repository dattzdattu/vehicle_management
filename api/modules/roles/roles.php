<?php
// GET /roles, GET /roles/{id}, PUT /roles/{id} { "permissions": ["masters.view"] }
function roles_handle($request_method, $role_id)
{
    if ($request_method === 'GET' && $role_id === null) {
        $roles = db_fetch_all('SELECT id, code, name FROM roles WHERE deleted_at IS NULL ORDER BY id');
        ok(array_map('roles_format', $roles));
    }
    $role = db_fetch_one('SELECT id, code, name FROM roles WHERE id = ? AND deleted_at IS NULL', 'i', array((int)$role_id));
    if (!$role) fail(404, 'Role not found');
    if ($request_method === 'GET') ok(roles_format($role));
    if ($request_method !== 'PUT') fail(405, 'Method not allowed');

    if (auth_require()['role'] !== 'super_admin') fail(403, 'Super Admin only');
    if ($role['code'] !== 'admin') fail(409, 'Only the Admin role can be changed');
    $request_data = get_json_input();
    if (!isset($request_data['permissions']) || !is_array($request_data['permissions'])) validation_failed(array('permissions' => 'Send a list'));
    db_begin();
    db_execute('DELETE FROM role_permissions WHERE role_id = ?', 'i', array($role_id));
    foreach (array_unique($request_data['permissions']) as $permission_code) {
        $permission = is_string($permission_code) ? db_fetch_one('SELECT id FROM permissions WHERE code = ?', 's', array($permission_code)) : null;
        if (!$permission) validation_failed(array('permissions' => 'Unknown permission'));
        db_execute('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)', 'ii', array($role_id, $permission['id']));
    }
    audit_log('update', 'role_permissions', $role_id, $request_data['permissions']);
    db_commit();
    ok(roles_format($role), 'Role updated');
}

function roles_format($role_row)
{
    $permission_rows = db_fetch_all('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', 'i', array($role_row['id']));
    return array('id' => (int)$role_row['id'], 'code' => $role_row['code'], 'name' => $role_row['name'], 'permissions' => array_column($permission_rows, 'code'));
}
