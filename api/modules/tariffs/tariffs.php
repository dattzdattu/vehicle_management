<?php
// Customer fare rules. Old values are saved in pricing_rule_history before every change.

function tariffs_handle($request_method, $rule_id)
{
    if ($request_method === 'GET' && $rule_id === null) {
        tariffs_list();
    } elseif ($request_method === 'GET') {
        tariffs_get($rule_id);
    } elseif ($request_method === 'POST' && $rule_id === null) {
        tariffs_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $rule_id !== null) {
        tariffs_update($rule_id);
    } elseif ($request_method === 'DELETE' && $rule_id !== null) {
        tariffs_delete($rule_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function tariffs_validate($input_data, $rule_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['category_id'] = validate_record_id($input_data, 'category_id', 'vehicle_categories', $validation_errors);
    $clean_data['trip_type_id'] = validate_record_id($input_data, 'trip_type_id', 'trip_types', $validation_errors);
    $clean_data['effective_from'] = validate_date($input_data, 'effective_from', true, $validation_errors);
    $clean_data['effective_to'] = validate_date($input_data, 'effective_to', false, $validation_errors);
    $clean_data['base_fare'] = validate_amount($input_data, 'base_fare', false, '0', $validation_errors);
    $clean_data['included_km'] = validate_amount($input_data, 'included_km', false, '0', $validation_errors);
    $clean_data['per_km_rate'] = validate_amount($input_data, 'per_km_rate', false, '0', $validation_errors);
    $clean_data['per_hour_rate'] = validate_amount($input_data, 'per_hour_rate', false, '0', $validation_errors);
    $clean_data['minimum_fare'] = validate_amount($input_data, 'minimum_fare', false, '0', $validation_errors);
    $clean_data['driver_allowance'] = validate_amount($input_data, 'driver_allowance', false, '0', $validation_errors);
    $clean_data['night_surcharge'] = validate_amount($input_data, 'night_surcharge', false, '0', $validation_errors);
    $clean_data['waiting_charge_per_hour'] = validate_amount($input_data, 'waiting_charge_per_hour', false, '0', $validation_errors);
    $clean_data['extra_stop_charge'] = validate_amount($input_data, 'extra_stop_charge', false, '0', $validation_errors);
    $clean_data['hill_surcharge'] = validate_amount($input_data, 'hill_surcharge', false, '0', $validation_errors);
    $clean_data['tax_percent'] = validate_amount($input_data, 'tax_percent', false, '0', $validation_errors);

    if ($clean_data['effective_from'] !== null && count($validation_errors) === 0) {
        $last_date = $clean_data['effective_to'] === null ? '9999-12-31' : $clean_data['effective_to'];
        if ($last_date < $clean_data['effective_from']) {
            $validation_errors['effective_to'] = 'Must be on or after effective_from';
        } else {
            // Two rules for the same category and trip type must not overlap in dates
            $overlapping_rule = db_fetch_one(
                "SELECT id FROM pricing_rules WHERE organization_id = ? AND deleted_at IS NULL AND id <> ? AND category_id = ? AND trip_type_id = ?
                 AND effective_from <= ? AND COALESCE(effective_to, '9999-12-31') >= ? LIMIT 1",
                'iissss',
                array(org_id(), (int) $rule_id, $clean_data['category_id'], $clean_data['trip_type_id'], $last_date, $clean_data['effective_from'])
            );
            if ($overlapping_rule) {
                $validation_errors['effective_from'] = 'Overlaps with rule #' . $overlapping_rule['id'];
            }
        }
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function tariffs_format($row)
{
    return array(
        'id' => (int) $row['id'],
        'category_id' => to_whole_number($row['category_id']),
        'trip_type_id' => to_whole_number($row['trip_type_id']),
        'effective_from' => $row['effective_from'],
        'effective_to' => $row['effective_to'],
        'base_fare' => to_amount($row['base_fare']),
        'included_km' => to_amount($row['included_km']),
        'per_km_rate' => to_amount($row['per_km_rate']),
        'per_hour_rate' => to_amount($row['per_hour_rate']),
        'minimum_fare' => to_amount($row['minimum_fare']),
        'driver_allowance' => to_amount($row['driver_allowance']),
        'night_surcharge' => to_amount($row['night_surcharge']),
        'waiting_charge_per_hour' => to_amount($row['waiting_charge_per_hour']),
        'extra_stop_charge' => to_amount($row['extra_stop_charge']),
        'hill_surcharge' => to_amount($row['hill_surcharge']),
        'tax_percent' => to_amount($row['tax_percent']),
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function tariffs_find($rule_id)
{
    $rule = db_fetch_one('SELECT * FROM pricing_rules WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($rule_id, org_id()));
    if (!$rule) {
        json_response(404, array('success' => false, 'message' => 'Tariff not found'));
    }
    return $rule;
}

function tariffs_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int) get_param('page', '1'));
    $records_per_page = min(100, max(1, (int) get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());
    if (get_param('category_id') !== '') {
        $where_sql .= ' AND category_id = ?';
        $bind_values[] = get_param('category_id');
    }
    if (get_param('trip_type_id') !== '') {
        $where_sql .= ' AND trip_type_id = ?';
        $bind_values[] = get_param('trip_type_id');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM pricing_rules' . $where_sql, $bind_types, $bind_values);
    $total_records = (int) $count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM pricing_rules' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('tariffs_format', $rows), $total_records, $page_number, $records_per_page);
}

function tariffs_get($rule_id)
{
    json_response(200, array('success' => true, 'data' => tariffs_format(tariffs_find($rule_id))));
}

function tariffs_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = tariffs_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO pricing_rules (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_rule_id = (int) db_last_id();
    audit_log('create', 'pricing_rules', $new_rule_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Tariff created',
        'data' => tariffs_format(tariffs_find($new_rule_id)),
    ));
}

function tariffs_update($rule_id)
{
    $existing_rule = tariffs_find($rule_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_rule, $request_data);
    list($clean_data, $validation_errors) = tariffs_validate($input_data, $rule_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    db_execute(
        'INSERT INTO pricing_rule_history (pricing_rule_id, old_data, changed_by) VALUES (?, ?, ?)',
        'isi',
        array($rule_id, json_encode($existing_rule), auth_require()['id'])
    );
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $rule_id;
    $update_sql = 'UPDATE pricing_rules SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'pricing_rules', $rule_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Tariff updated',
        'data' => tariffs_format(tariffs_find($rule_id)),
    ));
}

// Soft delete: the row stays in the database for history
function tariffs_delete($rule_id)
{
    $rule = tariffs_find($rule_id);
    db_execute('UPDATE pricing_rules SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($rule_id));
    audit_log('delete', 'pricing_rules', $rule_id);
    json_response(200, array('success' => true, 'message' => 'Tariff deleted'));
}
