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
            'SELECT notes.id, notes.note, notes.created_at AS createdAt, admins.name AS author
             FROM request_notes AS notes
             INNER JOIN admin_users AS admins ON admins.id = notes.admin_user_id
             WHERE notes.request_id = ?
             ORDER BY notes.created_at DESC'
        );
        mysqli_stmt_bind_param($statement, 'i', $requestId);
        mysqli_stmt_execute($statement);
        $result = mysqli_stmt_get_result($statement);
        $notes = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
        mysqli_stmt_close($statement);
        Http::sendJson(array('data' => $notes), 200);
    });
    exit;
}

runAdminApi('POST', function ($database, $admin) {
    $payload = Http::readJson();
    $requestId = isset($payload['requestId']) ? filter_var($payload['requestId'], FILTER_VALIDATE_INT) : false;
    $note = isset($payload['note']) && is_string($payload['note']) ? trim($payload['note']) : '';

    if (!$requestId || $note === '' || strlen($note) > 2000) {
        throw new InvalidArgumentException('Enter a note of 1 to 2000 characters for a valid request.');
    }

    $statement = mysqli_prepare(
        $database,
        'INSERT INTO request_notes (request_id, admin_user_id, note) VALUES (?, ?, ?)'
    );
    $adminId = $admin['id'];
    mysqli_stmt_bind_param($statement, 'iis', $requestId, $adminId, $note);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);

    Http::sendJson(array('data' => array('saved' => true)), 201);
});
