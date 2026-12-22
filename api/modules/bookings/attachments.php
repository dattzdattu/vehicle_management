<?php
// Booking attachments: /bookings/{booking_id}/attachments[/{att_id}[/file]]

function bookings_attachments_handle($request_method, $booking_id, $att_id, $action)
{
    bookings_find($booking_id);

    if ($action === 'file' && $request_method === 'GET' && $att_id !== null) {
        bookings_attachments_download($booking_id, $att_id);
    } elseif ($action === 'file') {
        fail(405, 'Method not allowed');
    } elseif ($request_method === 'GET' && $att_id === null) {
        $rows = db_fetch_all(
            'SELECT id, booking_id, title, file_name, mime_type, uploaded_by, created_at
             FROM booking_attachments WHERE booking_id = ? AND deleted_at IS NULL ORDER BY id DESC',
            'i',
            array((int)$booking_id)
        );
        ok($rows);
    } elseif ($request_method === 'POST' && $att_id === null) {
        bookings_attachments_create($booking_id);
    } elseif ($request_method === 'DELETE' && $att_id !== null) {
        bookings_attachments_delete($booking_id, $att_id);
    } else {
        fail(405, 'Method not allowed');
    }
}

function bookings_attachments_find($booking_id, $att_id)
{
    $row = db_fetch_one(
        'SELECT * FROM booking_attachments WHERE id = ? AND booking_id = ? AND deleted_at IS NULL',
        'ii',
        array((int)$att_id, (int)$booking_id)
    );
    if (!$row) {
        fail(404, 'Attachment not found');
    }
    return $row;
}

function bookings_attachments_create($booking_id)
{
    $user = auth_require();
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        validation_failed(array('file' => 'Upload a valid file (JPG, PNG, or PDF, max 5 MB)'));
    }
    $file = $_FILES['file'];
    if ($file['size'] > UPLOAD_MAX_BYTES) {
        validation_failed(array('file' => 'File must be 5 MB or smaller'));
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf');
    if (!isset($allowed[$mime])) {
        validation_failed(array('file' => 'Only JPG, PNG, and PDF files are allowed'));
    }

    $dir = UPLOAD_DIR . '/bookings/' . (int)$booking_id;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $safe_name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $rel_path = 'bookings/' . (int)$booking_id . '/' . $safe_name;
    $full_path = UPLOAD_DIR . '/' . $rel_path;

    if (!move_uploaded_file($file['tmp_name'], $full_path)) {
        fail(500, 'Failed to store uploaded file');
    }

    $title = isset($_POST['title']) ? mb_substr(trim((string)$_POST['title']), 0, 150) : null;
    $orig_name = mb_substr(basename((string)$file['name']), 0, 255);

    db_execute(
        'INSERT INTO booking_attachments (booking_id, title, file_name, file_path, mime_type, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)',
        'issssi',
        array((int)$booking_id, $title, $orig_name, $rel_path, $mime, (int)$user['id'])
    );
    $new_id = (int)db_last_id();
    audit_log('upload_attachment', 'booking', (int)$booking_id, array('attachment_id' => $new_id, 'file_name' => $orig_name));

    ok(array('id' => $new_id, 'booking_id' => (int)$booking_id, 'title' => $title, 'file_name' => $orig_name, 'mime_type' => $mime), null, 201);
}

function bookings_attachments_download($booking_id, $att_id)
{
    $row = bookings_attachments_find($booking_id, $att_id);
    $full_path = UPLOAD_DIR . '/' . $row['file_path'];
    if (!is_file($full_path)) {
        fail(404, 'File missing on disk');
    }
    header('Content-Type: ' . $row['mime_type']);
    header('Content-Disposition: inline; filename="' . basename($row['file_name']) . '"');
    header('Content-Length: ' . filesize($full_path));
    readfile($full_path);
    exit;
}

function bookings_attachments_delete($booking_id, $att_id)
{
    bookings_attachments_find($booking_id, $att_id);
    db_execute('UPDATE booking_attachments SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', 'i', array((int)$att_id));
    audit_log('delete_attachment', 'booking', (int)$booking_id, array('attachment_id' => (int)$att_id));
    ok(null, 'Attachment deleted');
}

