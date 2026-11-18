<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

startAdminSession();

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit('Method not allowed.');
    }

    if (!currentAdminUser()) {
        http_response_code(401);
        exit('Please sign in to download attachments.');
    }
    $attachmentId = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
    if (!$attachmentId) {
        throw new InvalidArgumentException('Choose a valid attachment.');
    }

    $database = connectToDatabase();
    $statement = mysqli_prepare(
        $database,
        'SELECT stored_name, original_name, mime_type
         FROM request_attachments
         WHERE id = ?'
    );
    mysqli_stmt_bind_param($statement, 'i', $attachmentId);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $attachment = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    mysqli_stmt_close($statement);

    if (!$attachment
        || !preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $attachment['stored_name'])) {
        http_response_code(404);
        exit('Attachment not found.');
    }

    $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'usrs-private-uploads'
        . DIRECTORY_SEPARATOR . $attachment['stored_name'];
    if (!is_file($path)) {
        http_response_code(404);
        exit('Attachment not found.');
    }

    $downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', $attachment['original_name']);
    header('Content-Type: ' . $attachment['mime_type']);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($path));
    readfile($path);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    exit($error->getMessage());
} catch (Throwable $error) {
    error_log('USRS admin download error: ' . $error->getMessage());
    http_response_code(500);
    exit('The attachment could not be downloaded.');
}
