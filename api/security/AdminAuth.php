<?php

function startAdminSession()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    header('Cache-Control: no-store, private');
    session_set_cookie_params(array(
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/',
    ));
    session_start();

    if (isset($_SESSION['admin_user'], $_SESSION['last_activity'])
        && time() - $_SESSION['last_activity'] > 1800) {
        unset($_SESSION['admin_user']);
        session_regenerate_id(true);
    }

    if (isset($_SESSION['admin_user'], $_SESSION['id_rotated_at'])
        && time() - $_SESSION['id_rotated_at'] > 900) {
        session_regenerate_id(true);
        $_SESSION['id_rotated_at'] = time();
    }

    $_SESSION['last_activity'] = time();

    if (!isset($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }
}

function verifyAdminCsrfToken()
{
    $token = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    if (!isset($_SESSION['admin_csrf']) || !hash_equals($_SESSION['admin_csrf'], $token)) {
        throw new InvalidArgumentException('Your session expired. Refresh the page and sign in again.');
    }
}

function currentAdminUser()
{
    return isset($_SESSION['admin_user']) ? $_SESSION['admin_user'] : null;
}

function requireAdminUser()
{
    $admin = currentAdminUser();
    if (!$admin) {
        throw new RuntimeException('Please sign in to continue.', 401);
    }

    return $admin;
}

function runAdminApi($expectedMethod, $handler, $requiresLogin = true)
{
    startAdminSession();

    try {
        if ($_SERVER['REQUEST_METHOD'] !== $expectedMethod) {
            header('Allow: ' . $expectedMethod);
            Http::sendJson(array('error' => 'Method not allowed.'), 405);
        }

        $admin = null;
        if ($requiresLogin) {
            $admin = requireAdminUser();
            if ($expectedMethod !== 'GET') {
                verifyAdminCsrfToken();
            }
        }

        $handler(connectToDatabase(), $admin);
    } catch (InvalidArgumentException $error) {
        Http::sendJson(array('error' => $error->getMessage()), 422);
    } catch (RuntimeException $error) {
        $status = $error->getCode() === 401 ? 401 : 500;
        if ($status === 500) {
            error_log('USRS admin error: ' . $error->getMessage());
        }
        Http::sendJson(array('error' => $status === 401 ? $error->getMessage() : 'The request could not be completed.'), $status);
    } catch (mysqli_sql_exception $error) {
        error_log('USRS admin database error: ' . $error->getMessage());
        Http::sendJson(array('error' => 'The service is temporarily unavailable.'), 503);
    } catch (Throwable $error) {
        error_log('USRS admin error: ' . $error->getMessage());
        Http::sendJson(array('error' => 'The request could not be completed.'), 500);
    }
}
