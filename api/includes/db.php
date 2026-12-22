<?php
// Single shared connection (procedural mysqli)
function db_connect()
{
    static $connection = null;
    if ($connection !== null) {
        return $connection;
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $connection = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if (!$connection) {
        error_log('DB connection failed: ' . mysqli_connect_error());
        json_response(500, array('success' => false, 'message' => 'Database connection failed'));
    }
    mysqli_set_charset($connection, 'utf8mb4');
    return $connection;
}

// Prepare, bind and execute. Returns the statement.
function db_run($sql_query, $bind_types = '', $bind_values = array())
{
    $connection = db_connect();
    $statement = mysqli_prepare($connection, $sql_query);
    if (!$statement) {
        error_log('DB prepare failed: ' . mysqli_error($connection));
        json_response(500, array('success' => false, 'message' => 'Database error'));
    }
    if ($bind_types !== '') {
        mysqli_stmt_bind_param($statement, $bind_types, ...$bind_values);
    }
    if (!mysqli_stmt_execute($statement)) {
        error_log('DB execute failed: ' . mysqli_stmt_error($statement));
        mysqli_stmt_close($statement);
        json_response(500, array('success' => false, 'message' => 'Database error'));
    }
    return $statement;
}

// SELECT many rows -> array of associative arrays
function db_fetch_all($sql_query, $bind_types = '', $bind_values = array())
{
    $statement = db_run($sql_query, $bind_types, $bind_values);
    $result = mysqli_stmt_get_result($statement);
    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);
    mysqli_stmt_close($statement);
    return $rows;
}

// SELECT one row -> associative array or null
function db_fetch_one($sql_query, $bind_types = '', $bind_values = array())
{
    $rows = db_fetch_all($sql_query, $bind_types, $bind_values);
    return count($rows) > 0 ? $rows[0] : null;
}

// INSERT / UPDATE / DELETE -> affected rows
function db_execute($sql_query, $bind_types = '', $bind_values = array())
{
    $statement = db_run($sql_query, $bind_types, $bind_values);
    $affected = mysqli_stmt_affected_rows($statement);
    mysqli_stmt_close($statement);
    return $affected;
}

function db_last_id()
{
    return mysqli_insert_id(db_connect());
}

// Transactions (if the script exits on an error, MySQL rolls back automatically)
function db_begin()
{
    mysqli_begin_transaction(db_connect());
}

function db_commit()
{
    mysqli_commit(db_connect());
}
