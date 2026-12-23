<?php
// Operational Reports (JSON + CSV export):
// GET /reports/bookings
// GET /reports/trips
// GET /reports/drivers
// GET /reports/vehicles

function reports_handle($request_method, $report_type)
{
    if ($request_method !== 'GET') {
        fail(405, 'Method not allowed');
    }

    if ($report_type === 'bookings') {
        reports_bookings();
    } elseif ($report_type === 'trips') {
        reports_trips();
    } elseif ($report_type === 'drivers') {
        reports_drivers();
    } elseif ($report_type === 'vehicles') {
        reports_vehicles();
    }

    fail(404, 'Report not found');
}

function reports_send_csv($filename, $headers, $rows)
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }
    fclose($out);
    exit;
}

function reports_date_range(&$where, &$types, &$params, $column_expr)
{
    if (get_param('date_from') !== '') {
        $where[] = "DATE($column_expr) >= ?";
        $types .= 's';
        $params[] = get_param('date_from');
    }
    if (get_param('date_to') !== '') {
        $where[] = "DATE($column_expr) <= ?";
        $types .= 's';
        $params[] = get_param('date_to');
    }
}

function reports_bookings()
{
    $where = array('b.organization_id = ?', 'b.deleted_at IS NULL');
    $types = 'i';
    $params = array(org_id());
    reports_date_range($where, $types, $params, 'b.pickup_datetime');

    if (get_param('status') !== '') {
        $where[] = 'b.status = ?';
        $types .= 's';
        $params[] = get_param('status');
    }
    if (get_param('customer_id') !== '' && ctype_digit(get_param('customer_id'))) {
        $where[] = 'b.customer_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('customer_id');
    }
    if (get_param('trip_type_id') !== '' && ctype_digit(get_param('trip_type_id'))) {
        $where[] = 'b.trip_type_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('trip_type_id');
    }

    $where_sql = implode(' AND ', $where);
    $sql = "SELECT b.id, b.booking_number, b.status, b.booking_source, b.pickup_datetime,
                   c.name AS customer_name, tt.name AS trip_type, vc.name AS category_name,
                   b.pickup_address, b.destination_address, b.estimated_distance_km, b.final_quoted_fare
            FROM bookings b
            JOIN customers c ON c.id = b.customer_id
            JOIN trip_types tt ON tt.id = b.trip_type_id
            JOIN vehicle_categories vc ON vc.id = b.category_id
            WHERE $where_sql
            ORDER BY b.pickup_datetime DESC";

    $rows = db_fetch_all($sql, $types, $params);
    if (get_param('export') === 'csv') {
        reports_send_csv('bookings-report.csv', array('ID', 'Booking #', 'Status', 'Source', 'Pickup Time', 'Customer', 'Trip Type', 'Category', 'Pickup', 'Destination', 'Est. KM', 'Fare'), $rows);
    }
    ok($rows);
}

function reports_trips()
{
    $where = array('t.organization_id = ?');
    $types = 'i';
    $params = array(org_id());
    reports_date_range($where, $types, $params, 'b.pickup_datetime');

    if (get_param('status') !== '') {
        $where[] = 't.status = ?';
        $types .= 's';
        $params[] = get_param('status');
    }
    if (get_param('driver_id') !== '' && ctype_digit(get_param('driver_id'))) {
        $where[] = 't.driver_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('driver_id');
    }
    if (get_param('vehicle_id') !== '' && ctype_digit(get_param('vehicle_id'))) {
        $where[] = 't.vehicle_id = ?';
        $types .= 'i';
        $params[] = (int)get_param('vehicle_id');
    }

    $where_sql = implode(' AND ', $where);
    $rows = db_fetch_all(
        "SELECT t.id, b.booking_number, t.status, b.pickup_datetime,
                d.full_name AS driver_name, v.registration_number, c.name AS customer_name,
                b.estimated_distance_km, t.start_odometer, t.end_odometer, t.actual_distance_km,
                a.driver_fixed_amount, t.started_at, t.completed_at
         FROM trips t
         JOIN bookings b ON b.id = t.booking_id
         JOIN assignments a ON a.id = t.assignment_id
         JOIN drivers d ON d.id = t.driver_id
         JOIN vehicles v ON v.id = t.vehicle_id
         JOIN customers c ON c.id = b.customer_id
         WHERE $where_sql
         ORDER BY t.id DESC",
        $types,
        $params
    );

    if (get_param('export') === 'csv') {
        reports_send_csv('trips-report.csv', array('Trip ID', 'Booking #', 'Status', 'Pickup Time', 'Driver', 'Vehicle', 'Customer', 'Est. KM', 'Start Odo', 'End Odo', 'Actual KM', 'Driver Amount', 'Started At', 'Completed At'), $rows);
    }
    ok($rows);
}

function reports_drivers()
{
    $org_id = org_id();
    $date_from = get_param('date_from', gmdate('Y-m-01'));
    $date_to = get_param('date_to', gmdate('Y-m-d'));

    $rows = db_fetch_all(
        "SELECT d.id, d.full_name, d.mobile, d.employment_type, d.status,
                COUNT(DISTINCT a.id) AS total_assignments,
                SUM(CASE WHEN a.status = 'Accepted' THEN 1 ELSE 0 END) AS accepted_count,
                SUM(CASE WHEN a.status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_count,
                SUM(CASE WHEN t.status = 'Completed' THEN 1 ELSE 0 END) AS completed_trips,
                SUM(CASE WHEN t.status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_trips,
                COALESCE(SUM(CASE WHEN t.status = 'Completed' THEN t.actual_distance_km ELSE 0 END), 0) AS total_distance_km,
                COALESCE(SUM(CASE WHEN t.status = 'Completed' THEN a.driver_fixed_amount ELSE 0 END), 0) AS total_driver_amount
         FROM drivers d
         LEFT JOIN assignments a ON a.driver_id = d.id AND DATE(a.assigned_at) BETWEEN ? AND ?
         LEFT JOIN trips t ON t.assignment_id = a.id
         WHERE d.organization_id = ? AND d.deleted_at IS NULL
         GROUP BY d.id, d.full_name, d.mobile, d.employment_type, d.status
         ORDER BY d.full_name ASC",
        'ssi',
        array($date_from, $date_to, $org_id)
    );

    if (get_param('export') === 'csv') {
        reports_send_csv('drivers-report.csv', array('Driver ID', 'Name', 'Mobile', 'Type', 'Status', 'Assignments', 'Accepted', 'Rejected', 'Completed', 'Cancelled', 'Total KM', 'Total Amount'), $rows);
    }
    ok($rows);
}

function reports_vehicles()
{
    $org_id = org_id();
    $date_from = get_param('date_from', gmdate('Y-m-01'));
    $date_to = get_param('date_to', gmdate('Y-m-d'));

    $rows = db_fetch_all(
        "SELECT v.id, v.registration_number, vc.name AS category_name, v.make, v.model, v.odometer, v.status,
                COUNT(DISTINCT t.id) AS total_trips,
                SUM(CASE WHEN t.status = 'Completed' THEN 1 ELSE 0 END) AS completed_trips,
                COALESCE(SUM(CASE WHEN t.status = 'Completed' THEN t.actual_distance_km ELSE 0 END), 0) AS total_distance_km
         FROM vehicles v
         JOIN vehicle_categories vc ON vc.id = v.category_id
         LEFT JOIN trips t ON t.vehicle_id = v.id AND DATE(t.created_at) BETWEEN ? AND ?
         WHERE v.organization_id = ? AND v.deleted_at IS NULL
         GROUP BY v.id, v.registration_number, vc.name, v.make, v.model, v.odometer, v.status
         ORDER BY v.registration_number ASC",
        'ssi',
        array($date_from, $date_to, $org_id)
    );

    if (get_param('export') === 'csv') {
        reports_send_csv('vehicles-report.csv', array('Vehicle ID', 'Reg #', 'Category', 'Make', 'Model', 'Odometer', 'Status', 'Total Trips', 'Completed Trips', 'Total KM'), $rows);
    }
    ok($rows);
}

