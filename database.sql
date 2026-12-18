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
 business_category VARCHAR(60) NULL,
 person_name VARCHAR(140) NOT NULL,
 mobile VARCHAR(30) NOT NULL,
 email VARCHAR(190) NULL,
 address TEXT NOT NULL,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 photo_path VARCHAR(255) NOT NULL,
 person_photo_path VARCHAR(255) NULL,
 place_type ENUM('store','road') NOT NULL DEFAULT 'store',
 area_photo_path VARCHAR(255) NULL,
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
-- Open login.php after importing this file. With no accounts yet, it lets you create the first administrator.
-- After that, only an administrator can create new users (Admin > Create User).


-- FieldPulse activity tracking and second-area-photo support.
CREATE TABLE IF NOT EXISTS lead_activities (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 lead_id BIGINT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 activity_type ENUM('follow_up','whatsapp','email','call','message','note','status_change') NOT NULL,
 message_text TEXT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_activity_lead(lead_id),
 INDEX idx_activity_user(user_id),
 INDEX idx_activity_created(created_at),
 CONSTRAINT fk_activity_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
 CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


-- Login / logout history (shown in each user's activity log).
CREATE TABLE IF NOT EXISTS user_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 event_type ENUM('login','logout') NOT NULL,
 ip_address VARCHAR(45) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_event_user(user_id),
 INDEX idx_event_created(created_at),
 CONSTRAINT fk_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


-- Smart Sales Workspace features (pipeline, deal value, lost reasons and daily target).
ALTER TABLE leads ADD COLUMN pipeline_stage ENUM('new','contacted','meeting','proposal','won','lost') NOT NULL DEFAULT 'new';
ALTER TABLE leads ADD COLUMN deal_value DECIMAL(12,2) NOT NULL DEFAULT 0;
ALTER TABLE leads ADD COLUMN lost_reason VARCHAR(80) NULL;
CREATE TABLE IF NOT EXISTS seller_targets (user_id INT UNSIGNED PRIMARY KEY, daily_target INT NOT NULL DEFAULT 5, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, CONSTRAINT fk_target_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE);
