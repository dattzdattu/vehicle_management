<?php
function json_response($status_code, $response_data)
{
    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($response_data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail($status_code, $message, $extra_fields = array())
{
    json_response($status_code, array_merge(array('success' => false, 'message' => $message), $extra_fields));
}

function ok($response_data = null, $message = null, $status_code = 200)
{
    $response = array('success' => true);
    if ($message !== null) $response['message'] = $message;
    if ($response_data !== null) $response['data'] = $response_data;
    json_response($status_code, $response);
}

function validation_failed($validation_errors)
{
    fail(422, 'Validation failed', array('errors' => $validation_errors));
}

function send_list_response($records, $total_records, $page_number, $records_per_page)
{
    json_response(200, array(
        'success' => true,
        'data' => $records,
        'meta' => array(
            'total' => $total_records,
            'page' => $page_number,
            'per_page' => $records_per_page,
            'total_pages' => max(1, (int)ceil($total_records / $records_per_page)),
        ),
    ));
}

// Database values arrive as text; these keep numbers as numbers in the JSON
function to_whole_number($value)
{
    return $value === null ? null : (int)$value;
}

function to_amount($value)
{
    return $value === null ? null : (float)$value;
}

function get_json_input()
{
    $request_body = file_get_contents('php://input');
    if ($request_body === false || trim($request_body) === '') return array();
    $response_data = json_decode($request_body, true);
    if (!is_array($response_data)) fail(400, 'Invalid JSON body');
    return $response_data;
}

function get_param($param_name, $default = '')
{
    return (isset($_GET[$param_name]) && is_string($_GET[$param_name])) ? trim($_GET[$param_name]) : $default;
}

function in_str($input_data, $param_name)
{
    return (isset($input_data[$param_name]) && is_scalar($input_data[$param_name])) ? trim((string)$input_data[$param_name]) : '';
}

function send_cors_headers()
{
    header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
}

function org_id()
{
    return isset($GLOBALS['current_user']['organization_id']) ? (int)$GLOBALS['current_user']['organization_id'] : 0;
}

function org_seed_defaults($organization_id, $company_name = '')
{
    $org_id = (int)$organization_id;
    $defaults = array(
        'company_name' => $company_name, 'company_address' => '', 'company_gstin' => '', 'currency' => 'INR',
        'timezone' => 'Asia/Kolkata', 'financial_year_start' => '04-01', 'invoice_prefix' => 'INV', 'booking_prefix' => 'BKG',
        'gps_interval_seconds' => '30', 'gps_stale_minutes' => '5', 'location_retention_days' => '90', 'turnaround_buffer_minutes' => '30',
    );
    foreach ($defaults as $key => $val) {
        db_execute('INSERT IGNORE INTO system_settings (organization_id, setting_key, setting_value) VALUES (?, ?, ?)', 'iss', array($org_id, $key, $val));
    }
    foreach (array('One Way', 'Round Trip', 'Local / Hourly Rental', 'Airport Transfer', 'Multi-stop / Custom') as $name) {
        db_execute('INSERT IGNORE INTO trip_types (organization_id, name) VALUES (?, ?)', 'is', array($org_id, $name));
    }
    foreach (array('Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque', 'Other') as $name) {
        db_execute('INSERT IGNORE INTO payment_modes (organization_id, name) VALUES (?, ?)', 'is', array($org_id, $name));
    }
    foreach (array('Toll', 'Parking', 'Fuel', 'Food / Allowance', 'Other') as $name) {
        db_execute('INSERT IGNORE INTO expense_categories (organization_id, name) VALUES (?, ?)', 'is', array($org_id, $name));
    }
    foreach (array('Customer Cancelled', 'Plan Changed', 'Vehicle Breakdown', 'Driver Unavailable', 'Duplicate Booking', 'Other') as $name) {
        db_execute('INSERT IGNORE INTO cancellation_reasons (organization_id, name) VALUES (?, ?)', 'is', array($org_id, $name));
    }
}

function audit_log($action, $entity, $entity_id, $details = null)
{
    $user_id = isset($GLOBALS['current_user']) ? $GLOBALS['current_user']['id'] : null;
    $organization_id = isset($GLOBALS['current_user']['organization_id']) ? (int)$GLOBALS['current_user']['organization_id'] : null;
    db_execute('INSERT INTO audit_logs (organization_id, user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?, ?)', 'iissss',
        array($organization_id, $user_id, $action, $entity, $entity_id, $details === null ? null : json_encode($details)));
}
