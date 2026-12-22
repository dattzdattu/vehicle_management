<?php
// Expense category master: /lookups/expense-categories

function expense_categories_handle($request_method, $expense_category_id)
{
    if ($request_method === 'GET' && $expense_category_id === null) {
        expense_categories_list();
    } elseif ($request_method === 'GET') {
        expense_categories_get($expense_category_id);
    } elseif ($request_method === 'POST' && $expense_category_id === null) {
        expense_categories_create();
    } elseif (($request_method === 'PUT' || $request_method === 'PATCH') && $expense_category_id !== null) {
        expense_categories_update($expense_category_id);
    } elseif ($request_method === 'DELETE' && $expense_category_id !== null) {
        expense_categories_delete($expense_category_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

// Check the request data. Returns array(clean data, errors)
function expense_categories_validate($input_data, $expense_category_id = null)
{
    $clean_data = array();
    $validation_errors = array();

    $clean_data['name'] = validate_text($input_data, 'name', 100, true, $validation_errors);
    $clean_data['is_active'] = validate_yes_no($input_data, 'is_active', '1', $validation_errors);

    if ($clean_data['name'] !== null && is_value_taken('expense_categories', 'name', $clean_data['name'], $expense_category_id)) {
        $validation_errors['name'] = 'Already exists';
    }
    return array($clean_data, $validation_errors);
}

// Shape of one record in the API response
function expense_categories_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'is_active' => (bool)$row['is_active'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    );
}

// Fetch one record, or stop with 404
function expense_categories_find($expense_category_id)
{
    $expense_category = db_fetch_one('SELECT * FROM expense_categories WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'ii', array($expense_category_id, org_id()));
    if (!$expense_category) {
        json_response(404, array('success' => false, 'message' => 'Expense category not found'));
    }
    return $expense_category;
}

function expense_categories_list()
{
    $search_text = get_param('search');
    $page_number = max(1, (int)get_param('page', '1'));
    $records_per_page = min(100, max(1, (int)get_param('per_page', '10')));
    $records_to_skip = ($page_number - 1) * $records_per_page;

    $where_sql = ' WHERE organization_id = ? AND deleted_at IS NULL';
    $bind_values = array(org_id());

    if ($search_text !== '') {
        $where_sql .= ' AND (name LIKE ?)';
        $bind_values[] = '%' . $search_text . '%';
    }
    if (get_param('is_active') !== '') {
        $where_sql .= ' AND is_active = ?';
        $bind_values[] = get_param('is_active');
    }

    $bind_types = str_repeat('s', count($bind_values));
    $count_row = db_fetch_one('SELECT COUNT(*) AS total FROM expense_categories' . $where_sql, $bind_types, $bind_values);
    $total_records = (int)$count_row['total'];

    $rows = db_fetch_all(
        'SELECT * FROM expense_categories' . $where_sql . ' ORDER BY id DESC LIMIT ' . $records_per_page . ' OFFSET ' . $records_to_skip,
        $bind_types,
        $bind_values
    );
    send_list_response(array_map('expense_categories_format', $rows), $total_records, $page_number, $records_per_page);
}

function expense_categories_get($expense_category_id)
{
    json_response(200, array('success' => true, 'data' => expense_categories_format(expense_categories_find($expense_category_id))));
}

function expense_categories_create()
{
    $request_data = get_json_input();
    list($clean_data, $validation_errors) = expense_categories_validate($request_data);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $insert_sql = 'INSERT INTO expense_categories (' . implode(', ', $column_names) . ') VALUES ('
        . implode(', ', array_fill(0, count($column_names), '?')) . ')';
    db_execute($insert_sql, str_repeat('s', count($column_values)), $column_values);
    $new_expense_category_id = (int)db_last_id();
    audit_log('create', 'expense_categories', $new_expense_category_id, $clean_data);
    db_commit();

    json_response(201, array(
        'success' => true,
        'message' => 'Expense category created',
        'data' => expense_categories_format(expense_categories_find($new_expense_category_id)),
    ));
}

function expense_categories_update($expense_category_id)
{
    $existing_expense_category = expense_categories_find($expense_category_id);
    $request_data = get_json_input();
    // Fields that are not sent keep their current value
    $input_data = array_merge($existing_expense_category, $request_data);
    list($clean_data, $validation_errors) = expense_categories_validate($input_data, $expense_category_id);
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    db_begin();
    $clean_data['organization_id'] = org_id();
    $column_names = array_keys($clean_data);
    $column_values = array_values($clean_data);
    $column_values[] = $expense_category_id;
    $update_sql = 'UPDATE expense_categories SET ' . implode(' = ?, ', $column_names) . ' = ? WHERE id = ?';
    db_execute($update_sql, str_repeat('s', count($column_values)), $column_values);
    audit_log('update', 'expense_categories', $expense_category_id, $clean_data);
    db_commit();

    json_response(200, array(
        'success' => true,
        'message' => 'Expense category updated',
        'data' => expense_categories_format(expense_categories_find($expense_category_id)),
    ));
}

// Soft delete: the row stays in the database for history
function expense_categories_delete($expense_category_id)
{
    $expense_category = expense_categories_find($expense_category_id);
    db_execute('UPDATE expense_categories SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($expense_category_id));
    audit_log('delete', 'expense_categories', $expense_category_id);
    json_response(200, array('success' => true, 'message' => 'Expense category deleted'));
}
