<?php
// Server-side fare calculation & POST /fare/estimate

function fare_estimate_handle($request_method, $action)
{
    if ($request_method !== 'POST' || $action !== 'estimate') {
        fail(405, 'Method not allowed');
    }
    $input_data = get_json_input();
    $validation_errors = array();
    $result = fare_calculate($input_data, $validation_errors);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }
    ok($result);
}

function fare_parse_datetime($input_data, $field_name, $is_required, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    check_required($value, $field_name, $is_required, $validation_errors);
    if ($value === '') {
        return null;
    }
    $normalized = str_replace('T', ' ', $value);
    if (strlen($normalized) === 16) {
        $normalized .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $normalized);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $normalized) {
        $validation_errors[$field_name] = 'Use format YYYY-MM-DD HH:MM:SS';
        return null;
    }
    return $normalized;
}

function fare_validate_coord($input_data, $field_name, $min, $max, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    if ($value === '') {
        return null;
    }
    if (!is_numeric($value) || (float)$value < $min || (float)$value > $max) {
        $validation_errors[$field_name] = 'Invalid coordinate';
        return null;
    }
    return round((float)$value, 7);
}

function fare_calculate($input_data, &$validation_errors)
{
    $category_id = validate_record_id($input_data, 'category_id', 'vehicle_categories', $validation_errors);
    $trip_type_id = validate_record_id($input_data, 'trip_type_id', 'trip_types', $validation_errors);
    $pickup_datetime = fare_parse_datetime($input_data, 'pickup_datetime', true, $validation_errors);
    $return_datetime = fare_parse_datetime($input_data, 'return_datetime', false, $validation_errors);

    $pickup_lat = fare_validate_coord($input_data, 'pickup_lat', -90, 90, $validation_errors);
    $pickup_lng = fare_validate_coord($input_data, 'pickup_lng', -180, 180, $validation_errors);
    $dest_lat = fare_validate_coord($input_data, 'destination_lat', -90, 90, $validation_errors);
    $dest_lng = fare_validate_coord($input_data, 'destination_lng', -180, 180, $validation_errors);

    $pickup_address = read_field($input_data, 'pickup_address');
    $dest_address = read_field($input_data, 'destination_address');

    $package_hours = validate_amount($input_data, 'package_hours', false, '0', $validation_errors);
    $waiting_hours = validate_amount($input_data, 'waiting_hours', false, '0', $validation_errors);
    $toll_parking = validate_amount($input_data, 'toll_parking_assumption', false, '0', $validation_errors);
    $discount_amount = validate_amount($input_data, 'discount_amount', false, '0', $validation_errors);
    $discount_reason = validate_text($input_data, 'discount_reason', 255, false, $validation_errors);

    $apply_driver_allowance = validate_yes_no($input_data, 'apply_driver_allowance', '0', $validation_errors);
    $apply_night_surcharge = validate_yes_no($input_data, 'apply_night_surcharge', '', $validation_errors);
    $apply_hill_surcharge = validate_yes_no($input_data, 'apply_hill_surcharge', '0', $validation_errors);

    $stops = isset($input_data['stops']) && is_array($input_data['stops']) ? $input_data['stops'] : array();
    $manual_distance = validate_amount($input_data, 'estimated_distance_km', false, '', $validation_errors);
    $manual_duration = validate_whole_number($input_data, 'estimated_duration_min', false, '', $validation_errors);

    if ($return_datetime !== null && $pickup_datetime !== null && $return_datetime < $pickup_datetime) {
        $validation_errors['return_datetime'] = 'Must be after pickup_datetime';
    }

    if (count($validation_errors) > 0) {
        return null;
    }

    $pickup_date = substr($pickup_datetime, 0, 10);
    $rule = db_fetch_one(
        "SELECT * FROM pricing_rules
         WHERE organization_id = ? AND deleted_at IS NULL AND category_id = ? AND trip_type_id = ?
           AND effective_from <= ? AND COALESCE(effective_to, '9999-12-31') >= ?
         ORDER BY effective_from DESC LIMIT 1",
        'iiiss',
        array(org_id(), (int)$category_id, (int)$trip_type_id, $pickup_date, $pickup_date)
    );
    if (!$rule) {
        $validation_errors['pricing_rule'] = 'No active pricing rule found for this vehicle category, trip type, and date';
        return null;
    }

    // Resolve road distance & duration
    $distance_km = 0.0;
    $duration_min = 0;
    $distance_source = 'manual';

    $route = maps_calculate_route($pickup_lat, $pickup_lng, $dest_lat, $dest_lng, $stops, $pickup_address, $dest_address);
    if ($route !== null) {
        $distance_km = (float)$route['distance_km'];
        $duration_min = (int)$route['duration_min'];
        $distance_source = $route['source'];
    } elseif ($manual_distance !== '') {
        $distance_km = (float)$manual_distance;
        $duration_min = $manual_duration !== '' ? (int)$manual_duration : max(1, (int)round(($distance_km / 40.0) * 60));
        $distance_source = 'manual';
    } else {
        $validation_errors['estimated_distance_km'] = 'Provide coordinates for route calculation or estimated_distance_km';
        return null;
    }

    $base_fare = (float)$rule['base_fare'];
    $included_km = (float)$rule['included_km'];
    $per_km_rate = (float)$rule['per_km_rate'];
    $per_hour_rate = (float)$rule['per_hour_rate'];
    $minimum_fare = (float)$rule['minimum_fare'];

    $extra_km = max(0.0, round($distance_km - $included_km, 2));
    $extra_km_charge = round($extra_km * $per_km_rate, 2);
    $hourly_charge = round(((float)$package_hours) * $per_hour_rate, 2);
    $extra_stop_charge = round(count($stops) * (float)$rule['extra_stop_charge'], 2);
    $waiting_charge = round(((float)$waiting_hours) * (float)$rule['waiting_charge_per_hour'], 2);
    $driver_allowance = $apply_driver_allowance === '1' ? round((float)$rule['driver_allowance'], 2) : 0.0;

    // Auto-detect night window (22:00 - 05:00) if caller did not explicitly pass apply_night_surcharge
    if ($apply_night_surcharge === '') {
        $hour = (int)substr($pickup_datetime, 11, 2);
        $apply_night_surcharge = ($hour >= 22 || $hour < 5) ? '1' : '0';
    }
    $night_surcharge = $apply_night_surcharge === '1' ? round((float)$rule['night_surcharge'], 2) : 0.0;
    $hill_surcharge = $apply_hill_surcharge === '1' ? round((float)$rule['hill_surcharge'], 2) : 0.0;
    $toll_parking_val = round((float)$toll_parking, 2);

    $raw_fare = $base_fare + $extra_km_charge + $hourly_charge + $extra_stop_charge + $waiting_charge
        + $driver_allowance + $night_surcharge + $hill_surcharge;

    $minimum_fare_applied = 0;
    if ($minimum_fare > 0 && $raw_fare < $minimum_fare) {
        $raw_fare = $minimum_fare;
        $minimum_fare_applied = 1;
    }

    $subtotal = round($raw_fare + $toll_parking_val, 2);
    $discount_val = round((float)$discount_amount, 2);
    if ($discount_val > $subtotal) {
        $validation_errors['discount_amount'] = 'Discount cannot exceed subtotal';
        return null;
    }

    $taxable = max(0.0, round($subtotal - $discount_val, 2));
    $tax_percent = (float)$rule['tax_percent'];
    $tax_amount = round($taxable * ($tax_percent / 100.0), 2);
    $total_fare = round($taxable + $tax_amount, 2);

    return array(
        'pricing_rule_id' => (int)$rule['id'],
        'rule_snapshot' => $rule,
        'distance_km' => $distance_km,
        'duration_min' => $duration_min,
        'distance_source' => $distance_source,
        'base_fare' => $base_fare,
        'included_km' => $included_km,
        'extra_km' => $extra_km,
        'extra_km_charge' => $extra_km_charge,
        'hourly_charge' => $hourly_charge,
        'driver_allowance' => $driver_allowance,
        'night_surcharge' => $night_surcharge,
        'hill_surcharge' => $hill_surcharge,
        'extra_stop_charge' => $extra_stop_charge,
        'waiting_charge' => $waiting_charge,
        'toll_parking_assumption' => $toll_parking_val,
        'subtotal' => $subtotal,
        'minimum_fare_applied' => $minimum_fare_applied,
        'discount_amount' => $discount_val,
        'discount_reason' => $discount_reason,
        'tax_percent' => $tax_percent,
        'tax_amount' => $tax_amount,
        'total_fare' => $total_fare,
    );
}

