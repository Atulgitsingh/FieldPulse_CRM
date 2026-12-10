<?php
declare(strict_types=1);
$host = '127.0.0.1';
$db = 'fieldpulse_crm';
$user = 'root';
$pass = ''; // Keep in sync with config/database.php.
$dsn = "mysql:host={$host};port=3306;charset=utf8mb4";
try {
    $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo '<h2>MySQL server connection: OK</h2>';
    $stmt = $pdo->prepare('SHOW DATABASES LIKE ?');
    $stmt->execute([$db]);
    if ($stmt->fetchColumn()) {
        echo '<p>Database <b>fieldpulse_crm</b>: FOUND</p>';
        $pdo->exec("USE `fieldpulse_crm`");
        foreach (['users', 'leads'] as $table) {
            $check = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
            echo '<p>Table ' . htmlspecialchars($table) . ': ' . ($check ? 'FOUND' : 'MISSING') . '</p>';
        }
        echo '<p><a href="index.php">Open FieldPulse CRM</a></p>';
    } else {
        echo '<p>Database <b>fieldpulse_crm</b>: NOT FOUND. Import database.sql in phpMyAdmin.</p>';
    }
} catch (PDOException $e) {
    http_response_code(500);
    error_log('FieldPulse database check failed: ' . $e->getMessage());
    echo '<h2>MySQL connection failed</h2>';
    echo '<p>Check MySQL is running and set the correct password in this file and config/database.php.</p>';
}
