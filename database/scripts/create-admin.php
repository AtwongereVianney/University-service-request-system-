<?php

require_once __DIR__ . '/../../api/config/database.php';
require_once __DIR__ . '/../../api/core/Database.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run this script from the command line.\n");
    exit(1);
}

$name = getenv('USRS_ADMIN_NAME');
$email = getenv('USRS_ADMIN_EMAIL');
$password = getenv('USRS_ADMIN_PASSWORD');

if (!$name || !$email || !$password || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Set USRS_ADMIN_NAME, USRS_ADMIN_EMAIL and USRS_ADMIN_PASSWORD before running this script.\n");
    exit(1);
}

if (strlen($password) < 12) {
    fwrite(STDERR, "The admin password must contain at least 12 characters.\n");
    exit(1);
}

try {
    $database = connectToDatabase();
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $statement = mysqli_prepare(
        $database,
        'INSERT INTO admin_users (name, email, password_hash)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           password_hash = VALUES(password_hash),
           is_active = 1'
    );
    mysqli_stmt_bind_param($statement, 'sss', $name, $email, $passwordHash);
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);

    $statement = mysqli_prepare(
        $database,
        'SELECT name, email, password_hash, is_active FROM admin_users WHERE email = ? LIMIT 1'
    );
    mysqli_stmt_bind_param($statement, 's', $email);
    mysqli_stmt_execute($statement);
    $result = mysqli_stmt_get_result($statement);
    $admin = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    mysqli_stmt_close($statement);

    if (!$admin || !$admin['is_active'] || !password_verify($password, $admin['password_hash'])) {
        throw new RuntimeException('The saved admin password could not be verified.');
    }

    mysqli_close($database);
    echo "Admin account created or password reset and verified for {$admin['email']}.\n";
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        fwrite(STDERR, "An admin account with that email already exists.\n");
    } else {
        fwrite(STDERR, "Unable to create the admin account: " . $error->getMessage() . "\n");
    }
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, "Unable to verify the admin password: " . $error->getMessage() . "\n");
    exit(1);
}
