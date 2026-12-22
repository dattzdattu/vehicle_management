<?php
// Vehicle Agency API router  ->  /{resource}/{id}/{sub}/{subId}/{action}
foreach (array('config/config', 'includes/helpers', 'includes/db', 'includes/jwt', 'includes/auth', 'includes/validation', 'includes/maps') as $include_file) {
    require_once __DIR__ . '/' . $include_file . '.php';
}
send_cors_headers();
$request_method = $_SERVER['REQUEST_METHOD'];
if ($request_method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$request_path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base_folder = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if ($base_folder !== '' && strpos($request_path, $base_folder . '/') === 0) {
    $request_path = substr($request_path, strlen($base_folder));
}

$url_parts = array_values(array_filter(explode('/', $request_path), 'strlen'));
if (isset($url_parts[0]) && $url_parts[0] === 'index.php') {
    array_shift($url_parts);
}
$resource_name = isset($url_parts[0]) ? $url_parts[0] : '';
$url_part_count = count($url_parts);

function route_id($url_parts, $position)
{
    if (!isset($url_parts[$position]))
        return null;
    if (!ctype_digit($url_parts[$position]))
        if (($resource_name === 'drivers' || $resource_name === 'vehicles') && $sub_resource === 'unavailability' && $url_part_count <= 5) {
        auth_require_permission($request_method === 'GET' ? 'availability.view' : 'availability.manage');
        require_once __DIR__ . '/modules/availability/availability.php';
        $unavail_action = ($resource_name === 'drivers' && $url_part_count === 5) ? $url_parts[4] : '';
        if ($resource_name === 'drivers') {
            driver_unavailability_handle($request_method, $record_id, $sub_record_id, $unavail_action);
        } elseif ($url_part_count <= 4) {
            vehicle_unavailability_handle($request_method, $record_id, $sub_record_id);
        }
        fail(404, 'Not found');
    }
    if ($resource_name === 'bookings' && in_array($sub_resource, array('assignments', 'assign', 'reassign', 'cancel-assignment'), true) && $url_part_count === 3) {
        auth_require_permission($sub_resource === 'assignments' ? 'bookings.view' : 'assignments.manage');
        require_once __DIR__ . '/modules/assignments/assignments.php';
        assignments_handle($request_method, $record_id, $sub_resource);
    }
    if ($resource_name === 'bookings' && $sub_resource === 'attachments' && ($url_part_count <= 4 || $is_file_download)) {
        require_once __DIR__ . '/modules/bookings/attachments.php';
        bookings_attachments_handle($request_method, $record_id, $sub_record_id, $is_file_download ? 'file' : '');
    }
    if ($resource_name === 'bookings' && $url_part_count === 3) {
        bookings_handle($request_method, $record_id, $sub_resource);
    }
    fail(404, 'Not found');
    return (int) $url_parts[$position];
}

if ($resource_name === 'auth' && $url_part_count === 2) {
    require_once __DIR__ . '/modules/auth/auth.php';
    auth_handle($request_method, $url_parts[1]);
}

auth_require();   // everything below needs a valid token

// Driver app: own profile, availability, and assignments
if ($resource_name === 'driver' && $url_part_count >= 2) {
    if ($url_part_count === 2 && $url_parts[1] === 'profile') {
        require_once __DIR__ . '/modules/drivers/profile.php';
        driver_profile_handle($request_method);
    }
    if ($url_parts[1] === 'availability' || $url_parts[1] === 'assignments') {
        require_once __DIR__ . '/modules/drivers/driver_app.php';
        $drv_record_id = route_id($url_parts, 2);
        $drv_action = isset($url_parts[3]) ? $url_parts[3] : '';
        if ($url_part_count > 4) fail(404, 'Not found');
        driver_app_handle($request_method, $url_parts[1], $drv_record_id, $drv_action);
    }
    if ($url_parts[1] === 'trips') {
        require_once __DIR__ . '/modules/trips/driver_trips.php';
        $drv_trip_id = route_id($url_parts, 2);
        $drv_trip_action = isset($url_parts[3]) ? $url_parts[3] : '';
        if ($url_part_count > 4) fail(404, 'Not found');
        driver_trips_handle($request_method, $drv_trip_id, $drv_trip_action);
    }
}

// Admin live trip monitoring: /admin/active-trips | /admin/trips[/{id}[/locations|correct]]
if ($resource_name === 'admin' && $url_part_count >= 2 && in_array($url_parts[1], array('active-trips', 'trips'), true)) {
    auth_require_permission($request_method === 'GET' ? 'trips.view' : 'trips.manage');
    require_once __DIR__ . '/modules/trips/admin_trips.php';
    $adm_trip_id = route_id($url_parts, 2);
    $adm_action = isset($url_parts[3]) ? $url_parts[3] : '';
    if ($url_part_count > 4) fail(404, 'Not found');
    admin_trips_handle($request_method, $url_parts[1], $adm_trip_id, $adm_action);
}

// Availability search: GET /availability
if ($resource_name === 'availability' && $url_part_count === 1) {
    auth_require_permission('availability.view');
    require_once __DIR__ . '/modules/availability/availability.php';
    availability_handle($request_method);
}

// Fare estimation: POST /fare/estimate
if ($resource_name === 'fare' && $url_part_count === 2) {
    auth_require_permission('bookings.view');
    require_once __DIR__ . '/modules/bookings/fare_calculator.php';
    fare_estimate_handle($request_method, $url_parts[1]);
}

// resource => folder, file, view permission, manage permission
$routes = array(
    'users' => array('users', 'users', 'users.manage', 'users.manage'),
    'roles' => array('roles', 'roles', 'users.manage', 'users.manage'),
    'settings' => array('settings', 'settings', 'masters.view', 'settings.manage'),
    'lookups' => array('lookups', 'lookups', 'masters.view', 'settings.manage'),
    'customers' => array('customers', 'customers', 'masters.view', 'masters.manage'),
    'vehicle-categories' => array('vehicle_categories', 'vehicle_categories', 'masters.view', 'masters.manage'),
    'vehicles' => array('vehicles', 'vehicles', 'masters.view', 'masters.manage'),
    'drivers' => array('drivers', 'drivers', 'masters.view', 'masters.manage'),
    'pricing-rules' => array('tariffs', 'tariffs', 'masters.view', 'pricing.manage'),
    'driver-payment-rules' => array('driver_payment_rules', 'driver_payment_rules', 'pricing.manage', 'pricing.manage'),
    'bookings' => array('bookings', 'bookings', 'bookings.view', 'bookings.manage'),
);
if (!isset($routes[$resource_name]))
    if (($resource_name === 'drivers' || $resource_name === 'vehicles') && $sub_resource === 'unavailability' && $url_part_count <= 5) {
        auth_require_permission($request_method === 'GET' ? 'availability.view' : 'availability.manage');
        require_once __DIR__ . '/modules/availability/availability.php';
        $unavail_action = ($resource_name === 'drivers' && $url_part_count === 5) ? $url_parts[4] : '';
        if ($resource_name === 'drivers') {
            driver_unavailability_handle($request_method, $record_id, $sub_record_id, $unavail_action);
        } elseif ($url_part_count <= 4) {
            vehicle_unavailability_handle($request_method, $record_id, $sub_record_id);
        }
        fail(404, 'Not found');
    }
    if ($resource_name === 'bookings' && in_array($sub_resource, array('assignments', 'assign', 'reassign', 'cancel-assignment'), true) && $url_part_count === 3) {
        auth_require_permission($sub_resource === 'assignments' ? 'bookings.view' : 'assignments.manage');
        require_once __DIR__ . '/modules/assignments/assignments.php';
        assignments_handle($request_method, $record_id, $sub_resource);
    }
    if ($resource_name === 'bookings' && $sub_resource === 'attachments' && ($url_part_count <= 4 || $is_file_download)) {
        require_once __DIR__ . '/modules/bookings/attachments.php';
        bookings_attachments_handle($request_method, $record_id, $sub_record_id, $is_file_download ? 'file' : '');
    }
    if ($resource_name === 'bookings' && $url_part_count === 3) {
        bookings_handle($request_method, $record_id, $sub_resource);
    }
    fail(404, 'Not found');
list($folder_name, $file_name, $view_permission, $manage_permission) = $routes[$resource_name];
auth_require_permission($request_method === 'GET' ? $view_permission : $manage_permission);

if ($resource_name === 'settings') {
    if ($url_part_count > 1)
        if (($resource_name === 'drivers' || $resource_name === 'vehicles') && $sub_resource === 'unavailability' && $url_part_count <= 5) {
        auth_require_permission($request_method === 'GET' ? 'availability.view' : 'availability.manage');
        require_once __DIR__ . '/modules/availability/availability.php';
        $unavail_action = ($resource_name === 'drivers' && $url_part_count === 5) ? $url_parts[4] : '';
        if ($resource_name === 'drivers') {
            driver_unavailability_handle($request_method, $record_id, $sub_record_id, $unavail_action);
        } elseif ($url_part_count <= 4) {
            vehicle_unavailability_handle($request_method, $record_id, $sub_record_id);
        }
        fail(404, 'Not found');
    }
    if ($resource_name === 'bookings' && in_array($sub_resource, array('assignments', 'assign', 'reassign', 'cancel-assignment'), true) && $url_part_count === 3) {
        auth_require_permission($sub_resource === 'assignments' ? 'bookings.view' : 'assignments.manage');
        require_once __DIR__ . '/modules/assignments/assignments.php';
        assignments_handle($request_method, $record_id, $sub_resource);
    }
    if ($resource_name === 'bookings' && $sub_resource === 'attachments' && ($url_part_count <= 4 || $is_file_download)) {
        require_once __DIR__ . '/modules/bookings/attachments.php';
        bookings_attachments_handle($request_method, $record_id, $sub_record_id, $is_file_download ? 'file' : '');
    }
    if ($resource_name === 'bookings' && $url_part_count === 3) {
        bookings_handle($request_method, $record_id, $sub_resource);
    }
    fail(404, 'Not found');
    require_once __DIR__ . '/modules/settings/settings.php';
    settings_handle($request_method);
}

if ($resource_name === 'lookups') {
    $lookup_modules = array(
        'trip-types' => 'trip_types',
        'expense-categories' => 'expense_categories',
        'payment-modes' => 'payment_modes',
        'cancellation-reasons' => 'cancellation_reasons'
    );
    if ($url_part_count < 2 || $url_part_count > 3 || !isset($lookup_modules[$url_parts[1]]))
        if (($resource_name === 'drivers' || $resource_name === 'vehicles') && $sub_resource === 'unavailability' && $url_part_count <= 5) {
        auth_require_permission($request_method === 'GET' ? 'availability.view' : 'availability.manage');
        require_once __DIR__ . '/modules/availability/availability.php';
        $unavail_action = ($resource_name === 'drivers' && $url_part_count === 5) ? $url_parts[4] : '';
        if ($resource_name === 'drivers') {
            driver_unavailability_handle($request_method, $record_id, $sub_record_id, $unavail_action);
        } elseif ($url_part_count <= 4) {
            vehicle_unavailability_handle($request_method, $record_id, $sub_record_id);
        }
        fail(404, 'Not found');
    }
    if ($resource_name === 'bookings' && in_array($sub_resource, array('assignments', 'assign', 'reassign', 'cancel-assignment'), true) && $url_part_count === 3) {
        auth_require_permission($sub_resource === 'assignments' ? 'bookings.view' : 'assignments.manage');
        require_once __DIR__ . '/modules/assignments/assignments.php';
        assignments_handle($request_method, $record_id, $sub_resource);
    }
    if ($resource_name === 'bookings' && $sub_resource === 'attachments' && ($url_part_count <= 4 || $is_file_download)) {
        require_once __DIR__ . '/modules/bookings/attachments.php';
        bookings_attachments_handle($request_method, $record_id, $sub_record_id, $is_file_download ? 'file' : '');
    }
    if ($resource_name === 'bookings' && $url_part_count === 3) {
        bookings_handle($request_method, $record_id, $sub_resource);
    }
    fail(404, 'Not found');
    $lookup_name = $lookup_modules[$url_parts[1]];
    require_once __DIR__ . "/modules/lookups/$lookup_name.php";
    $handler_function = $lookup_name . '_handle';
    $handler_function($request_method, route_id($url_parts, 2));
}

require_once __DIR__ . "/modules/$folder_name/$file_name.php";
$record_id = route_id($url_parts, 1);

if ($url_part_count > 2) {
    $sub_resource = $url_parts[2];
    $sub_record_id = route_id($url_parts, 3);

    if ($resource_name === 'customers' && ($sub_resource === 'contacts' || $sub_resource === 'addresses') && $url_part_count <= 4) {
        customers_find($record_id);
        $handler_function = $sub_resource . '_handle';
        $handler_function($request_method, $record_id, $sub_record_id);
    }
    $is_file_download = $url_part_count === 5 && $url_parts[4] === 'file';
    if (($resource_name === 'vehicles' || $resource_name === 'drivers') && $sub_resource === 'documents' && ($url_part_count <= 4 || $is_file_download)) {
        require_once __DIR__ . "/modules/$folder_name/documents.php";
        $handler_function = $folder_name . '_documents_handle';
        $handler_function($request_method, $record_id, $sub_record_id, $is_file_download ? 'file' : '');
    }
    if (($resource_name === 'drivers' || $resource_name === 'vehicles') && $sub_resource === 'unavailability' && $url_part_count <= 5) {
        auth_require_permission($request_method === 'GET' ? 'availability.view' : 'availability.manage');
        require_once __DIR__ . '/modules/availability/availability.php';
        $unavail_action = ($resource_name === 'drivers' && $url_part_count === 5) ? $url_parts[4] : '';
        if ($resource_name === 'drivers') {
            driver_unavailability_handle($request_method, $record_id, $sub_record_id, $unavail_action);
        } elseif ($url_part_count <= 4) {
            vehicle_unavailability_handle($request_method, $record_id, $sub_record_id);
        }
        fail(404, 'Not found');
    }
    if ($resource_name === 'bookings' && in_array($sub_resource, array('assignments', 'assign', 'reassign', 'cancel-assignment'), true) && $url_part_count === 3) {
        auth_require_permission($sub_resource === 'assignments' ? 'bookings.view' : 'assignments.manage');
        require_once __DIR__ . '/modules/assignments/assignments.php';
        assignments_handle($request_method, $record_id, $sub_resource);
    }
    if ($resource_name === 'bookings' && $sub_resource === 'attachments' && ($url_part_count <= 4 || $is_file_download)) {
        require_once __DIR__ . '/modules/bookings/attachments.php';
        bookings_attachments_handle($request_method, $record_id, $sub_record_id, $is_file_download ? 'file' : '');
    }
    if ($resource_name === 'bookings' && $url_part_count === 3) {
        bookings_handle($request_method, $record_id, $sub_resource);
    }
    fail(404, 'Not found');
}

$handler_function = $file_name . '_handle';
$handler_function($request_method, $record_id);
