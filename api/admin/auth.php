<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

startAdminSession();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    Http::sendJson(array(
        'data' => array(
            'user' => currentAdminUser(),
            'csrfToken' => $_SESSION['admin_csrf'],
        ),
    ), 200);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    Http::sendJson(array('error' => 'Method not allowed.'), 405);
}

try {
    verifyAdminCsrfToken();
    $payload = Http::readJson();
    $action = isset($payload['action']) ? $payload['action'] : 'login';

    if ($action === 'logout') {
        $_SESSION = array();
        session_destroy();
        Http::sendJson(array('data' => array('loggedOut' => true)), 200);
    }

    $email = isset($payload['email']) && is_string($payload['email'])
        ? strtolower(trim($payload['email']))
        : '';
    $password = isset($payload['password']) && is_string($payload['password'])
        ? $payload['password']
        : '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        throw new InvalidArgumentException('Enter a valid email address and password.');
    }

    $database = connectToDatabase();
    $statement = mysqli_prepare(
        $database,
        'SELECT id, name, email, password_hash
         FROM admin_users
         WHERE email = ? AND is_active = 1
         LIMIT 1'
    );
    mysqli_stmt_bind_param($statement, 's', $email);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $user = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    mysqli_stmt_close($statement);

    if (!$user || !password_verify($password, $user['password_hash'])) {
        throw new InvalidArgumentException('The email or password is incorrect.');
    }

    session_regenerate_id(true);
    $_SESSION['id_rotated_at'] = time();
    $_SESSION['admin_user'] = array(
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
    );
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));

    Http::sendJson(array(
        'data' => array(
            'user' => $_SESSION['admin_user'],
            'csrfToken' => $_SESSION['admin_csrf'],
        ),
    ), 200);
} catch (InvalidArgumentException $error) {
    Http::sendJson(array('error' => $error->getMessage()), 422);
} catch (mysqli_sql_exception $error) {
    error_log('USRS admin login database error: ' . $error->getMessage());
    Http::sendJson(array('error' => 'Sign-in is temporarily unavailable.'), 503);
} catch (Throwable $error) {
    error_log('USRS admin login error: ' . $error->getMessage());
    Http::sendJson(array('error' => 'Sign-in could not be completed.'), 500);
}
