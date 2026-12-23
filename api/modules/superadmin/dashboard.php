<?php
// Infipre Super Admin Dashboard: GET /superadmin/dashboard

function superadmin_dashboard_handle($request_method)
{
    $user = auth_require();
    if ($user['role'] !== 'saas_admin') {
        fail(403, 'Infipre Super Admin only');
    }
    if ($request_method !== 'GET') {
        fail(405, 'Method not allowed');
    }

    $today = gmdate('Y-m-d');
    $soon = gmdate('Y-m-d', strtotime('+7 days'));

    $totals = db_fetch_one(
        "SELECT
            COUNT(*) AS total_agencies,
            SUM(CASE WHEN subscription_status IN ('active', 'trial', 'grace') AND status = 1 THEN 1 ELSE 0 END) AS active_agencies,
            SUM(CASE WHEN subscription_status = 'suspended' OR status = 0 THEN 1 ELSE 0 END) AS suspended_agencies,
            SUM(CASE WHEN license_end_date IS NOT NULL AND license_end_date < ? THEN 1 ELSE 0 END) AS expired_licenses,
            SUM(CASE WHEN license_end_date IS NOT NULL AND license_end_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS expiring_in_7_days
         FROM organizations WHERE deleted_at IS NULL",
        'sss',
        array($today, $today, $soon)
    );
    $drv = db_fetch_one('SELECT COUNT(*) AS cnt FROM drivers WHERE deleted_at IS NULL');
    $bkg = db_fetch_one('SELECT COUNT(*) AS cnt FROM bookings WHERE deleted_at IS NULL');
    $active_trips = db_fetch_one("SELECT COUNT(*) AS cnt FROM trips WHERE status IN ('Reached Pickup', 'In Progress', 'Paused')");

    ok(array(
        'total_agencies' => (int)$totals['total_agencies'],
        'active_agencies' => (int)$totals['active_agencies'],
        'suspended_agencies' => (int)$totals['suspended_agencies'],
        'expired_licenses' => (int)$totals['expired_licenses'],
        'expiring_in_7_days' => (int)$totals['expiring_in_7_days'],
        'total_drivers' => (int)$drv['cnt'],
        'total_bookings' => (int)$bkg['cnt'],
        'active_trips' => (int)$active_trips['cnt'],
    ));
}

