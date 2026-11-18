<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    runAdminApi('GET', function ($database) {
        $requestId = isset($_GET['requestId']) ? filter_var($_GET['requestId'], FILTER_VALIDATE_INT) : false;
        if (!$requestId) {
            throw new InvalidArgumentException('Choose a valid request.');
        }

        $statement = mysqli_prepare(
            $database,
            'SELECT id, original_name AS originalName, mime_type AS mimeType,
                    file_size AS fileSize, uploaded_at AS uploadedAt
             FROM request_attachments
             WHERE request_id = ?
             ORDER BY uploaded_at DESC'
        );
        mysqli_stmt_bind_param($statement, 'i', $requestId);
        mysqli_stmt_execute($statement);
        $result = mysqli_stmt_get_result($statement);
        $attachments = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
        mysqli_stmt_close($statement);
        Http::sendJson(array('data' => $attachments), 200);
    });
    exit;
}

runAdminApi('POST', function ($database, $admin) {
    $requestId = isset($_POST['requestId']) ? filter_var($_POST['requestId'], FILTER_VALIDATE_INT) : false;
    $file = isset($_FILES['attachment']) ? $_FILES['attachment'] : null;

    if (!$requestId || !$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Choose a file up to 5 MB and a valid request.');
    }

    $statement = mysqli_prepare($database, 'SELECT id FROM service_requests WHERE id = ?');
    mysqli_stmt_bind_param($statement, 'i', $requestId);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $requestExists = mysqli_fetch_assoc($result) !== null;
    mysqli_free_result($result);
    mysqli_stmt_close($statement);

    if (!$requestExists || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('The request or uploaded file could not be found.');
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$fileInfo) {
        throw new RuntimeException('File type checking is unavailable.');
    }
    $mimeType = finfo_file($fileInfo, $file['tmp_name']);
    finfo_close($fileInfo);

    $allowedTypes = array(
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    );
    if (!isset($allowedTypes[$mimeType])) {
        throw new InvalidArgumentException('Upload a PDF, JPG or PNG file.');
    }

    $originalName = basename(str_replace('\\', '/', $file['name']));
    $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', $originalName);
    $originalName = substr($originalName, 0, 255);
    if ($originalName === '') {
        $originalName = 'request-document.' . $allowedTypes[$mimeType];
    }

    $uploadDirectory = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'usrs-private-uploads';
    if (!is_dir($uploadDirectory) && !@mkdir($uploadDirectory, 0700, true)) {
        throw new RuntimeException('Unable to prepare private file storage.');
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Unable to store the uploaded file.');
    }

    try {
        $adminId = $admin['id'];
        $fileSize = (int) $file['size'];
        $statement = mysqli_prepare(
            $database,
            'INSERT INTO request_attachments
             (request_id, admin_user_id, stored_name, original_name, mime_type, file_size)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        mysqli_stmt_bind_param(
            $statement,
            'iisssi',
            $requestId,
            $adminId,
            $storedName,
            $originalName,
            $mimeType,
            $fileSize
        );
        mysqli_stmt_execute($statement);
        mysqli_stmt_close($statement);
    } catch (Throwable $error) {
        unlink($destination);
        throw $error;
    }

    Http::sendJson(array('data' => array('uploaded' => true)), 201);
});
