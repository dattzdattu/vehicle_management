<?php
// Vehicle documents: /vehicles/{vehicle_id}/documents[/{document_id}[/file]]
// Upload as multipart/form-data: document_type, document_number, issue_date, expiry_date, file
// document_type examples: rc, insurance, permit, fitness, puc, photo

function vehicles_documents_handle($request_method, $vehicle_id, $document_id, $action)
{
    vehicles_find($vehicle_id);

    if ($action === 'file' && $request_method === 'GET' && $document_id !== null) {
        vehicles_documents_download($vehicle_id, $document_id);
    } elseif ($action === 'file') {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    } elseif ($request_method === 'GET' && $document_id === null) {
        vehicles_documents_list($vehicle_id);
    } elseif ($request_method === 'GET') {
        $document = vehicles_documents_find($vehicle_id, $document_id);
        json_response(200, array('success' => true, 'data' => vehicles_documents_format($document)));
    } elseif ($request_method === 'POST' && $document_id === null) {
        vehicles_documents_create($vehicle_id);
    } elseif ($request_method === 'DELETE' && $document_id !== null) {
        vehicles_documents_delete($vehicle_id, $document_id);
    } else {
        json_response(405, array('success' => false, 'message' => 'Method not allowed'));
    }
}

function vehicles_documents_format($row)
{
    return array(
        'id' => (int)$row['id'],
        'vehicle_id' => (int)$row['vehicle_id'],
        'document_type' => $row['document_type'],
        'document_number' => $row['document_number'],
        'issue_date' => $row['issue_date'],
        'expiry_date' => $row['expiry_date'],
        'has_file' => $row['file_path'] !== null,
        'created_at' => $row['created_at'],
    );
}

function vehicles_documents_find($vehicle_id, $document_id)
{
    $document = db_fetch_one('SELECT * FROM vehicle_documents WHERE id = ? AND vehicle_id = ? AND deleted_at IS NULL', 'ii', array($document_id, $vehicle_id));
    if (!$document) {
        json_response(404, array('success' => false, 'message' => 'Document not found'));
    }
    return $document;
}

function vehicles_documents_list($vehicle_id)
{
    $documents = db_fetch_all('SELECT * FROM vehicle_documents WHERE vehicle_id = ? AND deleted_at IS NULL ORDER BY id DESC', 'i', array($vehicle_id));
    json_response(200, array('success' => true, 'data' => array_map('vehicles_documents_format', $documents)));
}

function vehicles_documents_create($vehicle_id)
{
    $input_data = $_POST ? $_POST : get_json_input();
    $validation_errors = array();

    $document_type = validate_text($input_data, 'document_type', 50, true, $validation_errors);
    $document_number = validate_text($input_data, 'document_number', 80, false, $validation_errors);
    $issue_date = validate_date($input_data, 'issue_date', false, $validation_errors);
    $expiry_date = validate_date($input_data, 'expiry_date', false, $validation_errors);

    if ($issue_date !== null && $expiry_date !== null && $expiry_date < $issue_date) {
        $validation_errors['expiry_date'] = 'Must be after the issue date';
    }
    if (count($validation_errors) > 0) {
        validation_failed($validation_errors);
    }

    $stored_file_name = vehicles_documents_store_file();
    db_execute(
        'INSERT INTO vehicle_documents (vehicle_id, document_type, document_number, issue_date, expiry_date, file_path) VALUES (?, ?, ?, ?, ?, ?)',
        'isssss',
        array($vehicle_id, $document_type, $document_number, $issue_date, $expiry_date, $stored_file_name)
    );
    $new_document_id = (int)db_last_id();
    audit_log('create', 'vehicle_documents', $new_document_id);

    $document = vehicles_documents_find($vehicle_id, $new_document_id);
    json_response(201, array('success' => true, 'message' => 'Document added', 'data' => vehicles_documents_format($document)));
}

// Saves the uploaded file with a random name. Returns null when no file was sent.
function vehicles_documents_store_file()
{
    if (empty($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $uploaded_file = $_FILES['file'];
    if ($uploaded_file['error'] !== UPLOAD_ERR_OK || $uploaded_file['size'] > UPLOAD_MAX_BYTES) {
        validation_failed(array('file' => 'Upload failed or file is over 5 MB'));
    }
    $allowed_file_types = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf');
    $file_type = mime_content_type($uploaded_file['tmp_name']);
    if (!isset($allowed_file_types[$file_type])) {
        validation_failed(array('file' => 'Only JPG, PNG or PDF'));
    }
    $stored_file_name = bin2hex(random_bytes(16)) . '.' . $allowed_file_types[$file_type];
    if (!move_uploaded_file($uploaded_file['tmp_name'], UPLOAD_DIR . '/' . $stored_file_name)) {
        json_response(500, array('success' => false, 'message' => 'Could not save the file'));
    }
    return $stored_file_name;
}

function vehicles_documents_download($vehicle_id, $document_id)
{
    $document = vehicles_documents_find($vehicle_id, $document_id);
    $file_name = basename((string)$document['file_path']);
    $file_location = UPLOAD_DIR . '/' . $file_name;
    if ($file_name === '' || !is_file($file_location)) {
        json_response(404, array('success' => false, 'message' => 'No file attached'));
    }
    header('Content-Type: ' . mime_content_type($file_location));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="' . $file_name . '"');
    readfile($file_location);
    exit;
}

function vehicles_documents_delete($vehicle_id, $document_id)
{
    vehicles_documents_find($vehicle_id, $document_id);
    db_execute('UPDATE vehicle_documents SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array($document_id));
    audit_log('delete', 'vehicle_documents', $document_id);
    json_response(200, array('success' => true, 'message' => 'Document deleted'));
}
