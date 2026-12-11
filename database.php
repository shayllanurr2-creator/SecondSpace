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

function databaseHasTable(PDO $database, string $table): bool
{
    $statement = $database->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
    );
    $statement->execute(['table_name' => $table]);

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

function getApplicationConfiguration(): array
{
    static $configuration = null;
    if ($configuration !== null) {
        return $configuration;
    }

    $configPath = __DIR__ . DIRECTORY_SEPARATOR . 'hosting-config.php';
    if (!is_file($configPath)) {
        $configuration = [];
        return $configuration;
    }

    $loadedConfiguration = require $configPath;
    if (!is_array($loadedConfiguration)) {
        throw new RuntimeException('File hosting-config.php harus mengembalikan array konfigurasi.');
    }

    $configuration = $loadedConfiguration;
    return $configuration;
}

function getApplicationSetting(string $environmentName, string $configName): ?string
{
    $environmentValue = getenv($environmentName);
    if ($environmentValue !== false) {
        return $environmentValue;
    }

    $configuration = getApplicationConfiguration();
    if (!array_key_exists($configName, $configuration)) {
        return null;
    }
    if (!is_string($configuration[$configName])) {
        throw new RuntimeException("Nilai {$configName} di hosting-config.php harus berupa teks.");
    }

    return $configuration[$configName];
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

    $host = getApplicationSetting('SECONDSPACE_DB_HOST', 'db_host') ?: (getenv('MYSQLHOST') ?: '127.0.0.1');
    $port = getApplicationSetting('SECONDSPACE_DB_PORT', 'db_port') ?: (getenv('MYSQLPORT') ?: '3306');
    $name = getApplicationSetting('SECONDSPACE_DB_NAME', 'db_name') ?: (getenv('MYSQLDATABASE') ?: 'secondspace');
    $username = getApplicationSetting('SECONDSPACE_DB_USER', 'db_user') ?: (getenv('MYSQLUSER') ?: 'root');
    $password = getApplicationSetting('SECONDSPACE_DB_PASSWORD', 'db_password');
    if ($password === null) {
        $password = getenv('MYSQLPASSWORD');
    }
    if ($password === false) {
        $password = '';
    }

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
            'student_id' => 'VARCHAR(40) NULL',
            'campus' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'city' => "VARCHAR(100) NOT NULL DEFAULT ''",
            'enrollment_year' => 'SMALLINT NULL',
            'profile_image_data' => 'MEDIUMTEXT NULL',
            'profile_image_mime' => "VARCHAR(40) NOT NULL DEFAULT ''",
        ],
        'marketplace_listings' => [
            'moderation_status' => "VARCHAR(20) NOT NULL DEFAULT 'approved'",
            'rejection_reason' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'is_reserved' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ],
        'password_reset_requests' => [
            'access_token_hash' => 'CHAR(64) NULL',
        ],
        'transactions' => [
            'seller_user_id' => 'BIGINT UNSIGNED NULL',
            'listing_id' => 'BIGINT UNSIGNED NULL',
            'status' => "VARCHAR(20) NOT NULL DEFAULT 'completed'",
            'buyer_confirmed_at' => 'DATETIME NULL',
            'seller_confirmed_at' => 'DATETIME NULL',
            'completed_at' => 'DATETIME NULL',
        ],
    ];
    foreach ($columnMigrations as $table => $columns) {
        if (!databaseHasTable($database, $table)) {
            continue;
        }
        foreach ($columns as $column => $definition) {
            if (!databaseHasColumn($database, $table, $column)) {
                $database->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        }
        $database->exec("UPDATE users SET profile_image_data = '' WHERE profile_image_data IS NULL");
    }
    if (databaseHasTable($database, 'admin_accounts')) {
        $superadminUsername = getApplicationSetting('SECONDSPACE_SUPERADMIN_USER', 'superadmin_username');
        $superadminPassword = getApplicationSetting('SECONDSPACE_SUPERADMIN_PASSWORD', 'superadmin_password');
        if (is_string($superadminUsername) && $superadminUsername !== ''
            && is_string($superadminPassword) && strlen($superadminPassword) >= 11) {
            $statement = $database->prepare(
                'SELECT password_hash FROM admin_accounts WHERE username = :username LIMIT 1'
            );
            $statement->execute(['username' => $superadminUsername]);
            $account = $statement->fetch();
            if (!$account || !password_verify($superadminPassword, (string) $account['password_hash'])) {
                $passwordHash = password_hash($superadminPassword, PASSWORD_DEFAULT);
                if ($passwordHash !== false) {
                    $statement = $database->prepare(
                        'INSERT INTO admin_accounts (username, password_hash, is_active)
                         VALUES (:username, :password_hash, 1)
                         ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = 1'
                    );
                    $statement->execute([
                        'username' => $superadminUsername,
                        'password_hash' => $passwordHash,
                    ]);
                }
            }
        }
    }
    if (databaseHasTable($database, 'users')) {
        $statement = $database->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND INDEX_NAME = :index_name'
        );
        $statement->execute(['table_name' => 'users', 'index_name' => 'uq_users_student_id']);
        if ((int) $statement->fetchColumn() === 0) {
            $database->exec('CREATE UNIQUE INDEX `uq_users_student_id` ON `users` (`student_id`)');
        }
    }

    if (databaseHasTable($database, 'marketplace_listings')) {
        ensureDatabaseIndex($database, 'marketplace_listings', 'idx_marketplace_listings_moderation', '`moderation_status`, `created_at` DESC');
        ensureDatabaseIndex($database, 'marketplace_listings', 'idx_marketplace_listings_available', '`status`, `moderation_status`, `is_reserved`, `created_at` DESC');
    }
    if (databaseHasTable($database, 'transactions')) {
        ensureDatabaseIndex($database, 'transactions', 'idx_transactions_seller_user_id', '`seller_user_id`, `created_at` DESC');
        ensureDatabaseIndex($database, 'transactions', 'idx_transactions_listing_status', '`listing_id`, `status`, `created_at` DESC');
        $statement = $database->prepare(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND CONSTRAINT_NAME = :constraint_name'
        );
        $statement->execute(['table_name' => 'transactions', 'constraint_name' => 'fk_transactions_listing']);
        if ((int) $statement->fetchColumn() === 0) {
            $database->exec(
                'ALTER TABLE transactions
                 ADD CONSTRAINT fk_transactions_listing
                 FOREIGN KEY (listing_id) REFERENCES marketplace_listings (id) ON DELETE SET NULL'
            );
        }
        if (databaseHasColumn($database, 'transactions', 'seller_user_id')
            && databaseHasColumn($database, 'transactions', 'seller')) {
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
        }
    }

    return $database;
}
