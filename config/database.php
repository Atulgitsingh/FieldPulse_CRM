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
$timezone = 'Asia/Kolkata'; // used for every date and time shown in the app and written to log files
date_default_timezone_set($timezone);

$dsn = "mysql:host={$host};port=3306;dbname={$db};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_TIMEOUT => 5,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET time_zone = '" . (new DateTime('now', new DateTimeZone($timezone)))->format('P') . "'");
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

// Additive upgrades for activity history and the second camera photo.
try {
    $areaPhoto = $pdo->query("SHOW COLUMNS FROM leads LIKE 'area_photo_path'")->fetch();
    if (!$areaPhoto) $pdo->exec("ALTER TABLE leads ADD COLUMN area_photo_path VARCHAR(255) NULL AFTER photo_path");
} catch (PDOException $e) {
    error_log('FieldPulse area photo migration: ' . $e->getMessage());
}
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_activities (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id BIGINT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        activity_type ENUM('follow_up','whatsapp','call','message','note','status_change') NOT NULL,
        message_text TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_activity_lead(lead_id),
        INDEX idx_activity_user(user_id),
        INDEX idx_activity_created(created_at),
        CONSTRAINT fk_activity_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
        CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {
    error_log('FieldPulse activity migration: ' . $e->getMessage());
}
try {
    $pdo->exec("ALTER TABLE lead_activities MODIFY activity_type ENUM('follow_up','whatsapp','call','message','note','status_change') NOT NULL");
} catch (PDOException $e) {
    error_log('FieldPulse activity type upgrade: ' . $e->getMessage());
}

// Person (selfie) photo + store/road photo type, added for the two-photo capture flow.
try {
    if (!$pdo->query("SHOW COLUMNS FROM leads LIKE 'person_photo_path'")->fetch()) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN person_photo_path VARCHAR(255) NULL AFTER photo_path");
    }
    if (!$pdo->query("SHOW COLUMNS FROM leads LIKE 'place_type'")->fetch()) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN place_type ENUM('store','road') NOT NULL DEFAULT 'store' AFTER person_photo_path");
    }
} catch (PDOException $e) {
    error_log('FieldPulse person photo migration: ' . $e->getMessage());
}

// v6: email address on leads, 'email' activity type, and login/logout event history.
try {
    if (!$pdo->query("SHOW COLUMNS FROM leads LIKE 'email'")->fetch()) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN email VARCHAR(190) NULL AFTER mobile");
    }
} catch (PDOException $e) { error_log('FieldPulse email column migration: ' . $e->getMessage()); }
try {
    $pdo->exec("ALTER TABLE lead_activities MODIFY activity_type ENUM('follow_up','whatsapp','email','call','message','note','status_change') NOT NULL");
} catch (PDOException $e) { error_log('FieldPulse activity type upgrade v6: ' . $e->getMessage()); }
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        event_type ENUM('login','logout') NOT NULL,
        ip_address VARCHAR(45) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_event_user(user_id),
        INDEX idx_event_created(created_at),
        CONSTRAINT fk_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) { error_log('FieldPulse user_events migration: ' . $e->getMessage()); }


// Business Radar: persist the category selected for each captured business.
try {
    if (!$pdo->query("SHOW COLUMNS FROM leads LIKE 'business_category'")->fetch()) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN business_category VARCHAR(60) NULL AFTER business_name");
    }
} catch (PDOException $e) { error_log('FieldPulse business category migration: '.$e->getMessage()); }

// Offline Smart Mode: stable client reference prevents duplicate uploads after reconnect/retry.
try {
    if (!$pdo->query("SHOW COLUMNS FROM leads LIKE 'offline_ref'")->fetch()) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN offline_ref VARCHAR(64) NULL");
        $pdo->exec("ALTER TABLE leads ADD UNIQUE KEY uq_lead_offline_ref (offline_ref)");
    }
} catch (PDOException $e) { error_log('FieldPulse offline reference migration: '.$e->getMessage()); }
