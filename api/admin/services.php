<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    runAdminApi('GET', function ($database) {
        $result = mysqli_query(
            $database,
            'SELECT slug, name, description, office, is_featured AS featured, is_active AS active
             FROM services
             ORDER BY name'
        );
        $services = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
        Http::sendJson(array('data' => $services), 200);
    });
    exit;
}

runAdminApi('POST', function ($database) {
    $payload = Http::readJson();
    $slug = isset($payload['slug']) && is_string($payload['slug']) ? trim($payload['slug']) : '';
    $name = isset($payload['name']) && is_string($payload['name']) ? trim($payload['name']) : '';
    $description = isset($payload['description']) && is_string($payload['description']) ? trim($payload['description']) : '';
    $office = isset($payload['office']) && is_string($payload['office']) ? trim($payload['office']) : '';
    $featured = !empty($payload['featured']) ? 1 : 0;
    $active = !empty($payload['active']) ? 1 : 0;

    if (!preg_match('/^[a-z0-9-]{2,50}$/', $slug)
        || $name === '' || strlen($name) > 120
        || $description === '' || strlen($description) > 500
        || $office === '' || strlen($office) > 120) {
        throw new InvalidArgumentException('Enter a valid service name, URL key, description and office.');
    }

    $statement = mysqli_prepare(
        $database,
        'INSERT INTO services (slug, name, description, office, is_featured, is_active)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           description = VALUES(description),
           office = VALUES(office),
           is_featured = VALUES(is_featured),
           is_active = VALUES(is_active)'
    );
    mysqli_stmt_bind_param($statement, 'ssssii', $slug, $name, $description, $office, $featured, $active);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);

    Http::sendJson(array('data' => array('saved' => true)), 200);
});
