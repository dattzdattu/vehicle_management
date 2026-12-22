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
    if ($request_method === 'PUT') fail(403, 'Role permissions are global and cannot be modified');
    fail(405, 'Method not allowed');
}

function roles_format($role_row)
{
    $permission_rows = db_fetch_all('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', 'i', array($role_row['id']));
    return array('id' => (int)$role_row['id'], 'code' => $role_row['code'], 'name' => $role_row['name'], 'permissions' => array_column($permission_rows, 'code'));
}
