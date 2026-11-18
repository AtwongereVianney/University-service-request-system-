<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    runAdminApi('GET', function ($database) {
        $result = mysqli_query(
            $database,
            'SELECT requests.id, requests.reference, requests.full_name AS fullName,
                    requests.reg_number AS regNumber, requests.phone, requests.email,
                    requests.service_slug AS serviceSlug, services.name AS serviceName,
                    services.office, requests.subject, requests.description,
                    requests.status, requests.submitted_at AS submittedAt
             FROM service_requests AS requests
             INNER JOIN services ON services.slug = requests.service_slug
             ORDER BY requests.submitted_at DESC
             LIMIT 500'
        );
        $requests = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);

        $countsResult = mysqli_query(
            $database,
            'SELECT status, COUNT(*) AS total FROM service_requests GROUP BY status'
        );
        $counts = array(
            'submitted' => 0,
            'in_progress' => 0,
            'resolved' => 0,
            'closed' => 0,
        );
        while ($row = mysqli_fetch_assoc($countsResult)) {
            $counts[$row['status']] = (int) $row['total'];
        }
        mysqli_free_result($countsResult);

        Http::sendJson(array('data' => array('requests' => $requests, 'counts' => $counts)), 200);
    });
    exit;
}

runAdminApi('POST', function ($database) {
    $payload = Http::readJson();
    $id = isset($payload['id']) ? filter_var($payload['id'], FILTER_VALIDATE_INT) : false;
    $status = isset($payload['status']) && is_string($payload['status']) ? $payload['status'] : '';
    $allowedStatuses = array('submitted', 'in_progress', 'resolved', 'closed');

    if (!$id || !in_array($status, $allowedStatuses, true)) {
        throw new InvalidArgumentException('Choose a valid request and status.');
    }

    $statement = mysqli_prepare($database, 'UPDATE service_requests SET status = ? WHERE id = ?');
    mysqli_stmt_bind_param($statement, 'si', $status, $id);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);

    $statement = mysqli_prepare($database, 'SELECT id FROM service_requests WHERE id = ?');
    mysqli_stmt_bind_param($statement, 'i', $id);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $requestExists = mysqli_fetch_assoc($result) !== null;
    mysqli_free_result($result);
    mysqli_stmt_close($statement);

    if (!$requestExists) {
        throw new InvalidArgumentException('That request could not be found.');
    }

    Http::sendJson(array('data' => array('updated' => true)), 200);
});
