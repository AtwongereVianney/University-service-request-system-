<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    runAdminApi('GET', function ($database) {
        $result = mysqli_query(
            $database,
            'SELECT announcements.id, announcements.title, announcements.body,
                    announcements.service_slug AS serviceSlug,
                    announcements.is_published AS published,
                    announcements.published_at AS publishedAt,
                    services.name AS serviceName
             FROM announcements
             LEFT JOIN services ON services.slug = announcements.service_slug
             ORDER BY announcements.published_at DESC, announcements.id DESC'
        );
        $announcements = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
        Http::sendJson(array('data' => $announcements), 200);
    });
    exit;
}

runAdminApi('POST', function ($database) {
    $payload = Http::readJson();
    $action = isset($payload['action']) && is_string($payload['action']) ? $payload['action'] : 'save';
    $id = isset($payload['id']) ? filter_var($payload['id'], FILTER_VALIDATE_INT) : false;

    if ($action === 'delete') {
        if (!$id) {
            throw new InvalidArgumentException('Choose an announcement to delete.');
        }
        $statement = mysqli_prepare($database, 'DELETE FROM announcements WHERE id = ?');
        mysqli_stmt_bind_param($statement, 'i', $id);
        mysqli_stmt_execute($statement);
        $deleted = mysqli_stmt_affected_rows($statement) === 1;
        mysqli_stmt_close($statement);
        if (!$deleted) {
            throw new InvalidArgumentException('That announcement could not be found.');
        }
        Http::sendJson(array('data' => array('deleted' => true)), 200);
    }

    $title = isset($payload['title']) && is_string($payload['title']) ? trim($payload['title']) : '';
    $body = isset($payload['body']) && is_string($payload['body']) ? trim($payload['body']) : '';
    $serviceSlug = isset($payload['serviceSlug']) && is_string($payload['serviceSlug']) && $payload['serviceSlug'] !== ''
        ? $payload['serviceSlug']
        : null;
    $published = !empty($payload['published']) ? 1 : 0;

    if ($title === '' || strlen($title) > 180 || $body === '' || strlen($body) > 1000) {
        throw new InvalidArgumentException('Enter a title and announcement text within the allowed lengths.');
    }

    if ($serviceSlug !== null) {
        $serviceStatement = mysqli_prepare($database, 'SELECT slug FROM services WHERE slug = ?');
        mysqli_stmt_bind_param($serviceStatement, 's', $serviceSlug);
        mysqli_stmt_execute($serviceStatement);
        $serviceResult = mysqli_stmt_get_result($serviceStatement);
        $serviceExists = mysqli_fetch_assoc($serviceResult) !== null;
        mysqli_free_result($serviceResult);
        mysqli_stmt_close($serviceStatement);

        if (!$serviceExists) {
            throw new InvalidArgumentException('Choose an available service or all services.');
        }
    }

    if ($id) {
        $statement = mysqli_prepare(
            $database,
            'UPDATE announcements
             SET title = ?, body = ?, service_slug = ?, is_published = ?
             WHERE id = ?'
        );
        mysqli_stmt_bind_param($statement, 'sssii', $title, $body, $serviceSlug, $published, $id);
        mysqli_stmt_execute($statement);
        mysqli_stmt_close($statement);

        $checkStatement = mysqli_prepare($database, 'SELECT id FROM announcements WHERE id = ?');
        mysqli_stmt_bind_param($checkStatement, 'i', $id);
        mysqli_stmt_execute($checkStatement);
        $result = mysqli_stmt_get_result($checkStatement);
        $announcementExists = mysqli_fetch_assoc($result) !== null;
        mysqli_free_result($result);
        mysqli_stmt_close($checkStatement);

        if (!$announcementExists) {
            throw new InvalidArgumentException('That announcement could not be found.');
        }
    } else {
        $statement = mysqli_prepare(
            $database,
            'INSERT INTO announcements (title, body, service_slug, is_published)
             VALUES (?, ?, ?, ?)'
        );
        mysqli_stmt_bind_param($statement, 'sssi', $title, $body, $serviceSlug, $published);
        mysqli_stmt_execute($statement);
        mysqli_stmt_close($statement);
    }

    Http::sendJson(array('data' => array('saved' => true)), 200);
});
