<?php
declare(strict_types=1);

/*
 * Local XAMPP defaults:
 * MySQL host: localhost
 * Database:   fieldpulse_crm
 * Username:   root
 * Password:   blank by default in XAMPP
 *
 * If your MySQL root account has a password, put it in $pass below.
 */
$host = '127.0.0.1';
$db   = 'fieldpulse_crm';
$user = 'root';
$pass = ''; // IMPORTANT: enter your MySQL password here if you have one.
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};port=3306;dbname={$db};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 5,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    error_log('FieldPulse database connection error: ' . $e->getMessage());
    exit(
        '<h2>FieldPulse CRM - Database connection failed</h2>' .
        '<p>MySQL could not be reached. Check the server and database settings.</p>' .
        '<ol>' .
        '<li>Make sure MySQL is running in XAMPP.</li>' .
        '<li>Open phpMyAdmin and import <code>database.sql</code>.</li>' .
        '<li>Confirm the database name is <code>fieldpulse_crm</code>.</li>' .
        '<li>In <code>config/database.php</code>, set <code>$pass</code> to your actual MySQL root password. Keep it blank only if your root account has no password.</li>' .
        '</ol>' .
        '<p>After changing the settings, refresh this page.</p>'
    );
}

// Upgrade older FieldPulse databases automatically.
try {
    $column = $pdo->query("SHOW COLUMNS FROM leads LIKE 'duplicate_of_id'")->fetch();
    if (!$column) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN duplicate_of_id BIGINT UNSIGNED NULL AFTER seller_id");
        $pdo->exec("ALTER TABLE leads ADD INDEX idx_duplicate_of (duplicate_of_id)");
    }
    $constraint = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'leads'
         AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = 'fk_duplicate_lead'"
    );
    $constraint->execute();
    if (!(int)$constraint->fetchColumn()) {
        $pdo->exec(
            "ALTER TABLE leads ADD CONSTRAINT fk_duplicate_lead
             FOREIGN KEY (duplicate_of_id) REFERENCES leads(id) ON DELETE SET NULL"
        );
    }
} catch (PDOException $e) { error_log('FieldPulse schema check: '.$e->getMessage()); }
