<?php

require_once __DIR__ . '/../../api/config/database.php';
require_once __DIR__ . '/../../api/core/Database.php';

$schema = file_get_contents(__DIR__ . '/../schema.sql');
if ($schema === false) {
    fwrite(STDERR, "Unable to read database/schema.sql\n");
    exit(1);
}

$pattern = '/CREATE TABLE IF NOT EXISTS (?:admin_users|request_notes|request_attachments) \(.*?\) ENGINE=InnoDB;/s';
if (preg_match_all($pattern, $schema, $matches) === false || count($matches[0]) !== 3) {
    fwrite(STDERR, "Unable to find all admin table definitions in database/schema.sql\n");
    exit(1);
}

try {
    $database = connectToDatabase();
    foreach ($matches[0] as $statement) {
        mysqli_query($database, $statement);
    }
    mysqli_close($database);
} catch (Throwable $error) {
    fwrite(STDERR, "Admin database migration failed: " . $error->getMessage() . "\n");
    exit(1);
}

echo "Admin tables are ready.\n";
