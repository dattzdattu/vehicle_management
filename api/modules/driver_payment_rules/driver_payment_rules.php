<?php
// Fixed driver payment per trip

function driver_payment_rules_handle($request_method, $rule_id)
{
    if ($request_method === 'GET' && $rule_id === null) {
        driver_payment_rules_list();
    } elseif ($request_method === 'GET') {
        driver_payment_rules_get($rule_id);
    } elseif ($request_method === 'POST' && $rule_id === null) {
        driver_payment_rules_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $rule_id !== null) {
        driver_payment_rules_update($rule_id);
    } elseif ($request_method === 'DELETE' && $rule_id !== null) {
        driver_payment_rules_delete($rule_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function driver_payment_rules_validate($input_data, $rule_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['category_id'] = validate_record_id($input_data, 'category_id', 'vehicle_categories', $validation_errors);
    $clean_data['trip_type_id'] = validate_record_id($input_data, 'trip_type_id', 'trip_types', $validation_errors);
    $clean_data['effective_from'] = validate_date($input_data, 'effective_from', true, $validation_errors);
    $clean_data['effective_to'] = validate_date($input_data, 'effective_to', false, $validation_errors);
    $clean_data['amount'] = validate_amount($input_data, 'amount', true, null, $validation_errors);

    if ($clean_data['effective_from'] !== null && count($validation_errors) === 0) {
        $last_date = $clean_data['effective_to'] === null ? '9999-12-31' : $clean_data['effective_to'];
        if ($last_date < $clean_data['effective_from']) {
            $validation_errors['effective_to'] = 'Must be on or after effective_from';
        } else {
            // Two rules for the same category and trip type must not overlap in dates
            $overlapping_rule = db_fetch_one(
                "SELECT id FROM driver_payment_rules WHERE organization_id = ? AND deleted_at IS NULL AND id <> ? AND category_id = ? AND trip_type_id = ?
                 AND effective_from <= ? AND COALESCE(effective_to, '9999-12-31') >= ? LIMIT 1",
                'iissss',
                array(org_id(), (int)$rule_id, $clean_data['category_id'], $clean_data['trip_type_id'], $last_date, $clean_data['effective_from'])
            );
            if ($overlapping_rule) {
                $validation_errors['effective_from'] = 'Overlaps with rule #' . $overlapping_rule['id'];
            }
        }
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function driver_payment_rules_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'category_id' => to_whole_number($row['category_id']),
        'trip_type_id' => to_whole_number($row['trip_type_id']),
        'effective_from' => $row['effective_from'],
        'effective_to' => $row['effective_to'],
        'amount' => to_amount($row['amount']),
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function driver_payment_rules_find($rule_id)
{
    $rule = db_fetch_one('SELECT * FROM driver_payment_rules WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($rule_id, org_id()));
    if (!$rule) {
        json_response(404, array('success' => false, 'message' => 'Payment rule not found'));
    }
    return $rule;
}

function driver_payment_rules_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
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
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM driver_payment_rules' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM driver_payment_rules' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('driver_payment_rules_format', $rows), $total_records, $page_number, $records_per_page);
}

function driver_payment_rules_get($rule_id)
{
    json_response(200, array('success' => true, 'data' => driver_payment_rules_format(driver_payment_rules_find($rule_id))));
}

function driver_payment_rules_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = driver_payment_rules_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO driver_payment_rules (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_rule_id = (int)db_last_id();
    audit_log('create', 'driver_payment_rules', $new_rule_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Payment rule created',
        'data' => driver_payment_rules_format(driver_payment_rules_find($new_rule_id)),
    ));
}

function driver_payment_rules_update($rule_id)
{
    $existing_rule = driver_payment_rules_find($rule_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_rule, $request_data);
    list($clean_data, $validation_errors) = driver_payment_rules_validate($input_data, $rule_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $rule_id;
    $update_sql = 'UPDATE driver_payment_rules SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'driver_payment_rules', $rule_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Payment rule updated',
        'data' => driver_payment_rules_format(driver_payment_rules_find($rule_id)),
    ));
}

// Soft delete: the row stays in the database for history
function driver_payment_rules_delete($rule_id)
{
    $rule = driver_payment_rules_find($rule_id);
    db_execute('UPDATE driver_payment_rules SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($rule_id));
    audit_log('delete', 'driver_payment_rules', $rule_id);
    json_response(200, array('success' => true, 'message' => 'Payment rule deleted'));
}
