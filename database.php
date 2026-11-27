<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

function formatLocalDateTime(string $timestamp, string $format = 'd M Y H:i'): string
{
    $utcTimestamp = new DateTimeImmutable($timestamp, new DateTimeZone('UTC'));
    $localTimestamp = $utcTimestamp->setTimezone(new DateTimeZone('Asia/Jakarta'));

    return $localTimestamp->format($format) . (str_contains($format, 'H') ? ' WIB' : '');
}

function databaseHasColumn(PDO $database, string $table, string $column): bool
{
    $statement = $database->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
    );
    $statement->execute(['table_name' => $table, 'column_name' => $column]);

    return (int) $statement->fetchColumn() > 0;
}

function ensureDatabaseIndex(PDO $database, string $table, string $index, string $columns): void
{
    $statement = $database->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name'
    );
    $statement->execute(['table_name' => $table, 'index_name' => $index]);
    if ((int) $statement->fetchColumn() === 0) {
        $database->exec("CREATE INDEX `{$index}` ON `{$table}` ({$columns})");
    }
}

function getDatabase(): PDO
{
    static $database = null;

    if ($database instanceof PDO) {
        return $database;
    }

    if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Ekstensi PDO MySQL belum aktif di PHP XAMPP.');
    }

    $host = getenv('SECONDSPACE_DB_HOST') ?: (getenv('MYSQLHOST') ?: '127.0.0.1');
    $port = getenv('SECONDSPACE_DB_PORT') ?: (getenv('MYSQLPORT') ?: '3306');
    $name = getenv('SECONDSPACE_DB_NAME') ?: (getenv('MYSQLDATABASE') ?: 'secondspace');
    $username = getenv('SECONDSPACE_DB_USER') ?: (getenv('MYSQLUSER') ?: 'root');
    $password = getenv('SECONDSPACE_DB_PASSWORD');
    if ($password === false) {
        $password = getenv('MYSQLPASSWORD');
    }
    if ($password === false) {
        $password = '';
    }
    $password = $password === false ? '' : $password;

    $database = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]
    );
    $database->exec("SET time_zone = '+00:00'");

    $schemaPath = __DIR__ . DIRECTORY_SEPARATOR . 'schema.sql';
    $schema = file_get_contents($schemaPath);
    if ($schema === false) {
        throw new RuntimeException('File schema.sql tidak dapat dibaca.');
    }
    foreach (explode(';', $schema) as $statement) {
        if (trim($statement) !== '') {
            $database->exec($statement);
        }
    }

    $columnMigrations = [
        'users' => [
            'campus' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'city' => "VARCHAR(100) NOT NULL DEFAULT ''",
            'enrollment_year' => 'SMALLINT NULL',
            'profile_image_data' => 'MEDIUMTEXT NULL',
            'profile_image_mime' => "VARCHAR(40) NOT NULL DEFAULT ''",
        ],
        'marketplace_listings' => [
            'moderation_status' => "VARCHAR(20) NOT NULL DEFAULT 'approved'",
            'rejection_reason' => "VARCHAR(500) NOT NULL DEFAULT ''",
        ],
        'conversation_messages' => [
            'read_at' => 'DATETIME NULL',
        ],
        'transactions' => [
            'conversation_id' => 'INT NULL',
            'seller_user_id' => 'INT NULL',
        ],
    ];
    foreach ($columnMigrations as $table => $columns) {
        foreach ($columns as $column => $definition) {
            if (!databaseHasColumn($database, $table, $column)) {
                $database->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        }
    }
    $database->exec("UPDATE users SET profile_image_data = '' WHERE profile_image_data IS NULL");

    ensureDatabaseIndex($database, 'marketplace_listings', 'idx_marketplace_listings_moderation', '`moderation_status`, `created_at` DESC');
    ensureDatabaseIndex($database, 'transactions', 'idx_transactions_conversation_id', '`conversation_id`');
    ensureDatabaseIndex($database, 'transactions', 'idx_transactions_seller_user_id', '`seller_user_id`, `created_at` DESC');
    $database->exec(
        "UPDATE transactions
         SET seller_user_id = (
             SELECT MIN(u.id)
             FROM users u
             WHERE LOWER(TRIM(u.name)) = LOWER(TRIM(transactions.seller))
               AND (SELECT COUNT(*) FROM users u2 WHERE LOWER(TRIM(u2.name)) = LOWER(TRIM(transactions.seller))) = 1
         )
         WHERE seller_user_id IS NULL"
    );

    return $database;
}
