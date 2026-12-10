CREATE DATABASE IF NOT EXISTS fieldpulse_crm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fieldpulse_crm;
CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 username VARCHAR(80) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','seller') NOT NULL DEFAULT 'seller',
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS leads (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_name VARCHAR(180) NOT NULL,
 person_name VARCHAR(140) NOT NULL,
 mobile VARCHAR(30) NOT NULL,
 address TEXT NOT NULL,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 photo_path VARCHAR(255) NOT NULL,
 followup_date DATE NOT NULL,
 notes TEXT NULL,
 status ENUM('pending','completed','not_interested') NOT NULL DEFAULT 'pending',
 seller_id INT UNSIGNED NOT NULL,
 duplicate_of_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_mobile(mobile), INDEX idx_followup(followup_date), INDEX idx_seller(seller_id),
 CONSTRAINT fk_lead_seller FOREIGN KEY (seller_id) REFERENCES users(id),
 CONSTRAINT fk_duplicate_lead FOREIGN KEY (duplicate_of_id) REFERENCES leads(id) ON DELETE SET NULL
);
-- Open login.php after importing this file. With no accounts, it lets you create the first administrator.
