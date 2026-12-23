<?php
// Head Driver / Agency Dashboard & Operational Alerts:
// GET /admin/dashboard[?date=YYYY-MM-DD]

function admin_dashboard_handle($request_method)
{
    if ($request_method !== 'GET') {
        fail(405, 'Method not allowed');
    }

    $org_id = org_id();
    $date = get_param('date', gmdate('Y-m-d'));
    $stale_row = db_fetch_one("SELECT setting_value FROM system_settings WHERE organization_id = ? AND setting_key = 'gps_stale_minutes'", 'i', array($org_id));
    $stale_min = ($stale_row && ctype_digit((string)$stale_row['setting_value'])) ? max(1, (int)$stale_row['setting_value']) : 5;

    $booking_kpis = db_fetch_one(
        "SELECT
            COUNT(*) AS total_bookings,
            SUM(CASE WHEN status = 'New' THEN 1 ELSE 0 END) AS new_enquiries,
            SUM(CASE WHEN status = 'Confirmed' THEN 1 ELSE 0 END) AS confirmed,
            SUM(CASE WHEN status = 'Awaiting Assignment' THEN 1 ELSE 0 END) AS awaiting_assignment,
            SUM(CASE WHEN status = 'Assigned' THEN 1 ELSE 0 END) AS assigned,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled
         FROM bookings
         WHERE organization_id = ? AND deleted_at IS NULL AND DATE(pickup_datetime) = ?",
        'is',
        array($org_id, $date)
    );

    $active_trips = db_fetch_one(
        "SELECT COUNT(*) AS cnt FROM trips WHERE organization_id = ? AND status IN ('Reached Pickup', 'In Progress', 'Paused')",
        'i',
        array($org_id)
    );
    $drivers_total = db_fetch_one(
        "SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available
         FROM drivers WHERE organization_id = ? AND deleted_at IS NULL",
        'i',
        array($org_id)
    );
    $vehicles_total = db_fetch_one(
        "SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available
         FROM vehicles WHERE organization_id = ? AND deleted_at IS NULL",
        'i',
        array($org_id)
    );

    // Alerts
    $unassigned_list = db_fetch_all(
        "SELECT b.id, b.booking_number, b.status, b.pickup_datetime, b.pickup_address, c.name AS customer_name
         FROM bookings b
         JOIN customers c ON c.id = b.customer_id
         WHERE b.organization_id = ? AND b.deleted_at IS NULL AND b.status IN ('Confirmed', 'Awaiting Assignment')
         ORDER BY b.pickup_datetime ASC LIMIT 20",
        'i',
        array($org_id)
    );

    $pending_assignments = db_fetch_all(
        "SELECT a.id AS assignment_id, a.booking_id, b.booking_number, b.pickup_datetime,
                d.id AS driver_id, d.full_name AS driver_name, d.mobile AS driver_mobile, a.assigned_at
         FROM assignments a
         JOIN bookings b ON b.id = a.booking_id
         JOIN drivers d ON d.id = a.driver_id
         WHERE a.organization_id = ? AND a.status = 'Pending'
         ORDER BY a.assigned_at ASC LIMIT 20",
        'i',
        array($org_id)
    );

    $stale_gps = db_fetch_all(
        "SELECT t.id AS trip_id, b.booking_number, d.full_name AS driver_name, d.mobile AS driver_mobile,
                v.registration_number, t.last_location_at
         FROM trips t
         JOIN bookings b ON b.id = t.booking_id
         JOIN drivers d ON d.id = t.driver_id
         JOIN vehicles v ON v.id = t.vehicle_id
         WHERE t.organization_id = ? AND t.status = 'In Progress'
           AND (t.last_location_at IS NULL OR TIMESTAMPDIFF(MINUTE, t.last_location_at, UTC_TIMESTAMP()) > ?)
         ORDER BY t.id DESC",
        'ii',
        array($org_id, $stale_min)
    );

    $soon_date = gmdate('Y-m-d', strtotime('+30 days'));
    $expiring_licences = db_fetch_all(
        "SELECT id, full_name, mobile, licence_number, licence_expiry
         FROM drivers
         WHERE organization_id = ? AND deleted_at IS NULL AND licence_expiry <= ?
         ORDER BY licence_expiry ASC LIMIT 20",
        'is',
        array($org_id, $soon_date)
    );

    $expiring_vehicle_docs = db_fetch_all(
        "SELECT vd.id, vd.vehicle_id, v.registration_number, vd.document_type, vd.expiry_date
         FROM vehicle_documents vd
         JOIN vehicles v ON v.id = vd.vehicle_id
         WHERE v.organization_id = ? AND v.deleted_at IS NULL AND vd.deleted_at IS NULL
           AND vd.expiry_date IS NOT NULL AND vd.expiry_date <= ?
         ORDER BY vd.expiry_date ASC LIMIT 20",
        'is',
        array($org_id, $soon_date)
    );

    $pending_leaves = db_fetch_all(
        "SELECT du.id, du.driver_id, d.full_name AS driver_name, du.type, du.start_datetime, du.end_datetime, du.reason
         FROM driver_unavailability du
         JOIN drivers d ON d.id = du.driver_id
         WHERE du.organization_id = ? AND du.deleted_at IS NULL AND du.status = 'pending'
         ORDER BY du.start_datetime ASC LIMIT 20",
        'i',
        array($org_id)
    );

    ok(array(
        'date' => $date,
        'kpis' => array(
            'total_bookings' => (int)$booking_kpis['total_bookings'],
            'new_enquiries' => (int)$booking_kpis['new_enquiries'],
            'confirmed' => (int)$booking_kpis['confirmed'],
            'awaiting_assignment' => (int)$booking_kpis['awaiting_assignment'],
            'assigned' => (int)$booking_kpis['assigned'],
            'in_progress' => (int)$booking_kpis['in_progress'],
            'completed' => (int)$booking_kpis['completed'],
            'cancelled' => (int)$booking_kpis['cancelled'],
            'active_trips' => (int)$active_trips['cnt'],
            'total_drivers' => (int)$drivers_total['total'],
            'available_drivers' => (int)$drivers_total['available'],
            'total_vehicles' => (int)$vehicles_total['total'],
            'available_vehicles' => (int)$vehicles_total['available'],
        ),
        'alerts' => array(
            'unassigned_bookings' => $unassigned_list,
            'pending_driver_responses' => $pending_assignments,
            'stale_gps_trips' => $stale_gps,
            'expiring_driver_licences' => $expiring_licences,
            'expiring_vehicle_documents' => $expiring_vehicle_docs,
            'pending_leave_requests' => $pending_leaves,
        ),
    ));
}

