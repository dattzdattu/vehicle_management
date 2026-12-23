<?php
// Field checks used by every module. Each returns the clean value (or null) and records errors.

function read_field($input_data, $field_name)
{
    $value = isset($input_data[$field_name]) ? $input_data[$field_name] : '';
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    return is_scalar($value) ? trim((string)$value) : '';
}

function check_required($value, $field_name, $is_required, &$validation_errors)
{
    if ($value === '' && $is_required) {
        $validation_errors[$field_name] = 'This field is required';
    }
}

function validate_text($input_data, $field_name, $max_length, $is_required, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    check_required($value, $field_name, $is_required, $validation_errors);
    if (mb_strlen($value) > $max_length) {
        $validation_errors[$field_name] = 'Must be ' . $max_length . ' characters or fewer';
    }
    return $value === '' ? null : $value;
}

function validate_email($input_data, $field_name, $is_required, &$validation_errors)
{
    $value = validate_text($input_data, $field_name, 150, $is_required, $validation_errors);
    if ($value !== null && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        $validation_errors[$field_name] = 'Enter a valid email address';
    }
    return $value;
}

function validate_whole_number($input_data, $field_name, $is_required, $default_value, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    if ($value === '' && $default_value !== null) {
        return $default_value;
    }
    check_required($value, $field_name, $is_required, $validation_errors);
    if ($value !== '' && !preg_match('/^\d{1,9}$/', $value)) {
        $validation_errors[$field_name] = 'Enter a whole number';
    }
    return $value === '' ? null : $value;
}

function validate_amount($input_data, $field_name, $is_required, $default_value, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    if ($value === '' && $default_value !== null) {
        return $default_value;
    }
    check_required($value, $field_name, $is_required, $validation_errors);
    if ($value !== '' && !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value)) {
        $validation_errors[$field_name] = 'Enter a positive amount (max 2 decimals)';
    }
    return $value === '' ? null : $value;
}

function validate_date($input_data, $field_name, $is_required, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    check_required($value, $field_name, $is_required, $validation_errors);
    if ($value === '') {
        return null;
    }
    $parsed_date = DateTime::createFromFormat('Y-m-d', $value);
    if (!$parsed_date || $parsed_date->format('Y-m-d') !== $value) {
        $validation_errors[$field_name] = 'Use date format YYYY-MM-DD';
    }
    return $value;
}

function validate_datetime($input_data, $field_name, $is_required, &$validation_errors)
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

function validate_coord($input_data, $field_name, $min, $max, &$validation_errors)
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

function validate_yes_no($input_data, $field_name, $default_value, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    if ($value === '') {
        return $default_value;
    }
    if ($value !== '0' && $value !== '1') {
        $validation_errors[$field_name] = 'Use true or false';
    }
    return $value;
}

// $default_value = null means the field is required
function validate_choice($input_data, $field_name, $allowed_values, $default_value, &$validation_errors)
{
    $value = read_field($input_data, $field_name);
    if ($value === '' && $default_value !== null) {
        return $default_value;
    }
    if (!in_array($value, $allowed_values, true)) {
        $validation_errors[$field_name] = 'Allowed: ' . implode(', ', $allowed_values);
    }
    return $value;
}

// Required id of a record in another table ($table_name is always fixed in code)
function validate_record_id($input_data, $field_name, $table_name, &$validation_errors)
{
    $record_id = read_field($input_data, $field_name);
    $global_tables = array('roles');
    if (in_array($table_name, $global_tables, true) || org_id() === 0) {
        $exists = ctype_digit($record_id) && db_fetch_one('SELECT id FROM ' . $table_name . ' WHERE id = ? AND deleted_at IS NULL', 's', array($record_id));
    } else {
        $exists = ctype_digit($record_id) && db_fetch_one('SELECT id FROM ' . $table_name . ' WHERE id = ? AND organization_id = ? AND deleted_at IS NULL', 'si', array($record_id, org_id()));
    }
    if (!$exists) {
        $validation_errors[$field_name] = 'Select a valid record';
    }
    return $record_id;
}

// Deleted rows are counted too, because the database unique index includes them
function is_value_taken($table_name, $column_name, $value, $record_id_to_ignore)
{
    if ($table_name === 'users' || org_id() === 0) {
        return (bool)db_fetch_one('SELECT id FROM ' . $table_name . ' WHERE ' . $column_name . ' = ? AND id <> ?', 'si',
            array($value, (int)$record_id_to_ignore));
    }
    return (bool)db_fetch_one('SELECT id FROM ' . $table_name . ' WHERE ' . $column_name . ' = ? AND organization_id = ? AND id <> ?', 'sii',
        array($value, org_id(), (int)$record_id_to_ignore));
}

function is_valid_password($password)
{
    return is_string($password) && strlen($password) >= 8 && strlen($password) <= 72;
}
