<?php
// GET /driver/profile : the logged-in driver's own record (never takes an id)
require_once __DIR__ . '/drivers.php';

function driver_profile_handle($request_method)
{
    if ($request_method !== 'GET') fail(405, 'Method not allowed');
    $logged_in_user = auth_require();
    $driver_row = db_fetch_one('SELECT * FROM drivers WHERE user_id = ? AND deleted_at IS NULL', 'i', array($logged_in_user['id']));
    if (!$driver_row) fail(403, 'This login is not a driver');
    $driver_profile = drivers_format($driver_row);
    unset($driver_profile['notes']);
    $driver_profile['documents'] = db_fetch_all('SELECT id, document_type, document_number, issue_date, expiry_date
                                      FROM driver_documents WHERE driver_id = ? AND deleted_at IS NULL', 'i', array($driver_row['id']));
    ok($driver_profile);
}
