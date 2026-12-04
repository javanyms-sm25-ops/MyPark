-- Import this file in XAMPP's phpMyAdmin or with the mysql client.
-- A fresh import creates 102 active parking locations in mypark_sabah.parking_locations.
-- For an existing MyPark database, run scripts/migrate-records.php before reimporting.
CREATE DATABASE IF NOT EXISTS mypark_sabah CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mypark_sabah;

-- Upgrade existing installations to the users vehicle table names.
SET @mypark_vehicle_rename = (
    SELECT GROUP_CONCAT(CONCAT(names.old_name, ' TO ', names.new_name) ORDER BY names.old_name SEPARATOR ', ')
    FROM (
        SELECT 'member_vehicles' AS old_name, 'users_vehicles' AS new_name
        UNION ALL SELECT 'member_vehicle_preferences', 'users_vehicle_preferences'
    ) AS names
    JOIN information_schema.TABLES AS existing
        ON existing.TABLE_SCHEMA = DATABASE() AND existing.TABLE_NAME = names.old_name
        AND existing.TABLE_TYPE = 'BASE TABLE'
);
EXECUTE IMMEDIATE COALESCE(CONCAT('RENAME TABLE ', @mypark_vehicle_rename), 'DO 0');

-- Workspaces

CREATE TABLE IF NOT EXISTS mypark_workspaces (
    id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY
) ENGINE=InnoDB;

-- Accounts and vehicles

CREATE TABLE IF NOT EXISTS users (
    user_id BIGINT UNSIGNED NOT NULL,
    full_name TEXT NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('superadmin', 'admin', 'staff', 'user') NOT NULL,
    blocked TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (blocked IN (0, 1)),
    phone VARCHAR(50),
    email_verified_at VARCHAR(40),
    can_review_oku TINYINT UNSIGNED CHECK (can_review_oku IN (0, 1)),
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    login_key VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    metadata JSON NOT NULL,
    PRIMARY KEY (workspace_id, user_id),
    UNIQUE KEY users_login_key (workspace_id, login_key),
    UNIQUE KEY users_email (workspace_id, email),
    INDEX users_order (workspace_id, position),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_photo_parts (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    part_number INT UNSIGNED NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (workspace_id, user_id, part_number),
    FOREIGN KEY (workspace_id, user_id) REFERENCES users (workspace_id, user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users_vehicles (
    account_scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    member_id BIGINT UNSIGNED NOT NULL,
    id VARBINARY(128) NOT NULL,
    plate VARCHAR(128) NOT NULL,
    plate_key VARBINARY(128) NOT NULL,
    name TEXT NOT NULL,
    position BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE,
    PRIMARY KEY (account_scope, member_id, id),
    UNIQUE (account_scope, member_id, plate_key),
    FOREIGN KEY (account_scope) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users_vehicle_preferences (
    account_scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    member_id BIGINT UNSIGNED NOT NULL,
    default_vehicle_id VARBINARY(128),
    selected_vehicle_id VARBINARY(128),
    PRIMARY KEY (account_scope, member_id),
    FOREIGN KEY (account_scope) REFERENCES mypark_workspaces (id),
    FOREIGN KEY (account_scope, member_id, default_vehicle_id)
        REFERENCES users_vehicles (account_scope, member_id, id),
    FOREIGN KEY (account_scope, member_id, selected_vehicle_id)
        REFERENCES users_vehicles (account_scope, member_id, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pending_registrations (
    `token_hash` VARBINARY(64) NOT NULL,
    `account_name` MEDIUMTEXT NULL,
    `account_email` VARCHAR(254) NULL,
    `account_password` VARCHAR(255) NULL,
    `expires_at` BIGINT NULL,
    `password_attempts` BIGINT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `token_hash`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Parking and accessibility

CREATE TABLE IF NOT EXISTS parking_locations (
    `location_id` BIGINT UNSIGNED NOT NULL,
    `name` MEDIUMTEXT NULL,
    `city` MEDIUMTEXT NULL,
    `state` VARCHAR(64) NULL,
    `address` MEDIUMTEXT NULL,
    `lat` DOUBLE NULL,
    `lng` DOUBLE NULL,
    `approximate_lat` DOUBLE NULL,
    `approximate_lng` DOUBLE NULL,
    `capacity` BIGINT NULL,
    `oku_capacity` BIGINT NULL,
    `rate` DECIMAL(12,2) NULL,
    `zone` VARCHAR(24) NULL,
    `google_place_id` VARCHAR(255) NULL,
    `deleted_at` MEDIUMTEXT NULL,
    `deleted_by` BIGINT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `location_id`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE parking_locations
    ADD COLUMN IF NOT EXISTS `state` VARCHAR(64) NULL AFTER city,
    ADD COLUMN IF NOT EXISTS `approximate_lat` DOUBLE NULL AFTER lng,
    ADD COLUMN IF NOT EXISTS `approximate_lng` DOUBLE NULL AFTER approximate_lat;

CREATE TABLE IF NOT EXISTS parking_location_photo_parts (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    location_id BIGINT UNSIGNED NOT NULL,
    part_number INT UNSIGNED NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (workspace_id, location_id, part_number),
    FOREIGN KEY (workspace_id, location_id) REFERENCES parking_locations (workspace_id, location_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
    `booking_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT NULL,
    `lot_id` BIGINT NULL,
    `vehicle_id` MEDIUMTEXT NULL,
    `plate` VARCHAR(128) NULL,
    `status` VARCHAR(32) NULL,
    `hours` DOUBLE NULL,
    `fee` DECIMAL(12,2) NULL,
    `paid_amount_cents` BIGINT NULL,
    `created_at` MEDIUMTEXT NULL,
    `expires_at` BIGINT NULL,
    `bay_type` VARCHAR(24) NULL,
    `booked_bay_type` VARCHAR(24) NULL,
    `receipt_id` VARCHAR(32) NULL,
    `user` MEDIUMTEXT NULL,
    `lot` MEDIUMTEXT NULL,
    `city` MEDIUMTEXT NULL,
    `slot` MEDIUMTEXT NULL,
    `reminded_for_expiry` BIGINT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `booking_id`),
    INDEX (workspace_id, user_id),
    INDEX (workspace_id, lot_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_pass_plan (
    plan_key VARBINARY(32) NOT NULL,
    price_cents INT UNSIGNED NOT NULL,
    on_sale TINYINT UNSIGNED NOT NULL CHECK (on_sale IN (0, 1)),
    revision BIGINT UNSIGNED NOT NULL,
    updated_at BIGINT NOT NULL,
    updated_by BIGINT UNSIGNED NOT NULL,
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    position INT UNSIGNED NOT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, plan_key),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_passes (
    pass_id VARBINARY(32) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    plate VARCHAR(128) NOT NULL,
    price_cents INT UNSIGNED NOT NULL,
    purchased_at BIGINT NOT NULL,
    starts_at BIGINT NOT NULL,
    ends_at BIGINT NOT NULL CHECK (ends_at > starts_at),
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    position INT UNSIGNED NOT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, pass_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_notifications (
    `notification_id` VARBINARY(32) NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `type` VARCHAR(32) NULL,
    `created_at` BIGINT NULL,
    `read` TINYINT UNSIGNED NULL,
    `booking_id` BIGINT NULL,
    `lot_id` BIGINT NULL,
    `expires_at` BIGINT NULL,
    `location` MEDIUMTEXT NULL,
    `plate` VARCHAR(128) NULL,
    `amount_cents` BIGINT NULL,
    `compound` MEDIUMTEXT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `group_position` INT UNSIGNED NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `user_id`, `notification_id`),
    INDEX (workspace_id, lot_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_zone_notices (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    group_position INT UNSIGNED NOT NULL,
    `lot_id` BIGINT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    `notified_at` BIGINT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `user_id`, `lot_id`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS oku_submissions (
    `submission_id` VARBINARY(32) NOT NULL,
    `member_id` BIGINT NULL,
    `status` VARCHAR(32) NULL,
    `submitted_at` BIGINT NULL,
    `proof_mime` VARCHAR(64) NULL,
    `reviewer_id` BIGINT NULL,
    `reviewer_name` MEDIUMTEXT NULL,
    `reviewed_at` BIGINT NULL,
    `reason` MEDIUMTEXT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `submission_id`),
    INDEX (workspace_id, member_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS oku_latest (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `member_id` BIGINT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    `submission_id` MEDIUMTEXT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `member_id`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS oku_proof_photos (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    submission_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    part_number SMALLINT UNSIGNED NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (workspace_id, submission_id, part_number),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Wallet and receipts

CREATE TABLE IF NOT EXISTS wallets (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `balance` DECIMAL(16,2) NULL,
    `pin_hash` VARCHAR(255) NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `user_id`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wallet_transactions (
    `user_id` BIGINT UNSIGNED NOT NULL,
    `transaction_id` VARBINARY(128) NOT NULL,
    `type` VARCHAR(32) NULL,
    `amount` DECIMAL(16,2) NULL,
    `status` VARCHAR(32) NULL,
    `reference` MEDIUMTEXT NULL,
    `booking_id` BIGINT NULL,
    `receipt_id` VARCHAR(32) NULL,
    `compound` MEDIUMTEXT NULL,
    `plate` VARCHAR(128) NULL,
    `location` MEDIUMTEXT NULL,
    `created_at` MEDIUMTEXT NULL,
    `method` MEDIUMTEXT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `group_position` INT UNSIGNED NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `user_id`, `transaction_id`),
    FOREIGN KEY (workspace_id, user_id) REFERENCES wallets (workspace_id, user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wallet_pin_attempts (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    group_position INT UNSIGNED NOT NULL,
    `purpose` VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    `count` BIGINT NULL,
    `until` BIGINT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `user_id`, `purpose`),
    FOREIGN KEY (workspace_id, user_id) REFERENCES wallets (workspace_id, user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS receipts (
    `receipt_id` VARBINARY(32) NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `number` MEDIUMTEXT NULL,
    `type` VARCHAR(32) NULL,
    `amount_cents` BIGINT NULL,
    `at` BIGINT NULL,
    `details` JSON NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `group_position` INT UNSIGNED NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `user_id`, `receipt_id`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Staff operations

CREATE TABLE IF NOT EXISTS staff_fines (
    `fine_id` BIGINT UNSIGNED NOT NULL,
    `code` MEDIUMTEXT NULL,
    `lot_id` BIGINT NULL,
    `location` MEDIUMTEXT NULL,
    `plate` VARCHAR(128) NULL,
    `plate_key` MEDIUMTEXT NULL,
    `violation` MEDIUMTEXT NULL,
    `violation_reason` MEDIUMTEXT NULL,
    `status` VARCHAR(32) NULL,
    `amount_cents` BIGINT NULL,
    `occurred_at` MEDIUMTEXT NULL,
    `occurred_ts` BIGINT NULL,
    `notes` MEDIUMTEXT NULL,
    `observation` MEDIUMTEXT NULL,
    `version` BIGINT NULL,
    `created_at` MEDIUMTEXT NULL,
    `updated_at` MEDIUMTEXT NULL,
    `created_by` BIGINT NULL,
    `created_by_name` MEDIUMTEXT NULL,
    `paid_at` MEDIUMTEXT NULL,
    `paid_amount_cents` BIGINT NULL,
    `payment_reference` MEDIUMTEXT NULL,
    `voided_at` MEDIUMTEXT NULL,
    `void_reason` MEDIUMTEXT NULL,
    `photo_version` BIGINT NULL,
    `approved_rate_cents` BIGINT NULL,
    `parking_evidence` JSON NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `fine_id`),
    INDEX (workspace_id, lot_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_fine_photo_parts (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    record_id BIGINT UNSIGNED NOT NULL,
    part_number INT UNSIGNED NOT NULL,
    mime VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (workspace_id, record_id, part_number),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_maintenance (
    `maintenance_id` BIGINT UNSIGNED NOT NULL,
    `code` MEDIUMTEXT NULL,
    `title` MEDIUMTEXT NULL,
    `description` MEDIUMTEXT NULL,
    `lot_id` BIGINT NULL,
    `location` MEDIUMTEXT NULL,
    `category` MEDIUMTEXT NULL,
    `priority` MEDIUMTEXT NULL,
    `status` VARCHAR(32) NULL,
    `assignee_id` BIGINT NULL,
    `assignee_name` MEDIUMTEXT NULL,
    `progress_note` MEDIUMTEXT NULL,
    `version` BIGINT NULL,
    `created_at` MEDIUMTEXT NULL,
    `updated_at` MEDIUMTEXT NULL,
    `created_by` BIGINT NULL,
    `created_by_name` MEDIUMTEXT NULL,
    `deleted_at` MEDIUMTEXT NULL,
    `photo_version` BIGINT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `maintenance_id`),
    INDEX (workspace_id, lot_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_maintenance_photo_parts (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    record_id BIGINT UNSIGNED NOT NULL,
    part_number INT UNSIGNED NOT NULL,
    mime VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (workspace_id, record_id, part_number),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_leave_requests (
    `leave_request_id` BIGINT UNSIGNED NOT NULL,
    `staff_id` BIGINT NULL,
    `staff_name` MEDIUMTEXT NULL,
    `start_date` MEDIUMTEXT NULL,
    `end_date` MEDIUMTEXT NULL,
    `status` VARCHAR(32) NULL,
    `reason` MEDIUMTEXT NULL,
    `submitted_at` MEDIUMTEXT NULL,
    `reviewer_id` BIGINT NULL,
    `reviewer_name` MEDIUMTEXT NULL,
    `reviewed_at` MEDIUMTEXT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `leave_request_id`),
    INDEX (workspace_id, staff_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_audit (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `record_ref` VARBINARY(128) NOT NULL,
    group_position INT UNSIGNED NOT NULL,
    `record_key` VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    `actor_id` BIGINT NULL,
    `action` MEDIUMTEXT NULL,
    `at` MEDIUMTEXT NULL,
    `actor_name` MEDIUMTEXT NULL,
    `reason` MEDIUMTEXT NULL,
    `before` JSON NULL,
    `after` JSON NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `record_ref`, `record_key`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_counters (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `kind` VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    `last_id` BIGINT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `kind`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_requests (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `request_key` VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    `fingerprint` MEDIUMTEXT NULL,
    `message` MEDIUMTEXT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `request_key`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Attendance

CREATE TABLE IF NOT EXISTS attendance_settings (
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    radius_m INT NOT NULL CHECK (radius_m BETWEEN 25 AND 5000),
    accuracy_m INT NOT NULL CHECK (accuracy_m BETWEEN 5 AND 1000),
    grace_minutes INT NOT NULL CHECK (grace_minutes BETWEEN 0 AND 120),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_admin_locations (
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    lot_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (scope, admin_id, lot_id),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_shifts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    lot_id BIGINT UNSIGNED NOT NULL,
    lot_name TEXT NOT NULL,
    lot_lat DOUBLE NOT NULL CHECK (lot_lat BETWEEN -90 AND 90),
    lot_lng DOUBLE NOT NULL CHECK (lot_lng BETWEEN -180 AND 180),
    shift_date DATE NOT NULL,
    starts_at BIGINT NOT NULL,
    ends_at BIGINT NOT NULL CHECK (ends_at > starts_at AND ends_at - starts_at < 86400),
    UNIQUE (scope, staff_id, shift_date),
    INDEX attendance_shift_report (scope, shift_date, lot_id),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_records (
    shift_id BIGINT UNSIGNED PRIMARY KEY,
    checked_in BIGINT, checked_out BIGINT, corrected_in BIGINT, corrected_out BIGINT,
    in_lat DOUBLE, in_lng DOUBLE, in_accuracy DOUBLE, in_distance DOUBLE,
    out_lat DOUBLE, out_lng DOUBLE, out_accuracy DOUBLE, out_distance DOUBLE,
    in_capture VARCHAR(32), out_capture VARCHAR(32),
    in_zone ENUM('within','outside','uncertain'),
    out_zone ENUM('within','outside','uncertain'),
    radius_m INT NOT NULL,
    accuracy_m INT NOT NULL,
    grace_minutes INT NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    CHECK (checked_out IS NULL OR checked_in IS NULL OR checked_out >= checked_in),
    FOREIGN KEY (shift_id) REFERENCES attendance_shifts (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_photos (
    shift_id BIGINT UNSIGNED PRIMARY KEY,
    captured_at BIGINT NOT NULL,
    jpeg MEDIUMBLOB NOT NULL CHECK (OCTET_LENGTH(jpeg) BETWEEN 1 AND 2000000),
    INDEX attendance_photo_expiry (captured_at),
    FOREIGN KEY (shift_id) REFERENCES attendance_records (shift_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_photo_parts (
    shift_id BIGINT UNSIGNED NOT NULL,
    part_number INT UNSIGNED NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (shift_id, part_number),
    FOREIGN KEY (shift_id) REFERENCES attendance_photos (shift_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shift_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('evidence','exception','correction') NOT NULL,
    reason TEXT NOT NULL,
    proposed_in BIGINT,
    proposed_out BIGINT,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at BIGINT NOT NULL,
    reviewer_id BIGINT UNSIGNED,
    reviewed_at BIGINT,
    decision_reason TEXT,
    pending_shift BIGINT UNSIGNED AS (CASE WHEN status = 'pending' THEN shift_id ELSE NULL END) STORED,
    UNIQUE (pending_shift),
    INDEX attendance_request_history (shift_id, id),
    FOREIGN KEY (shift_id) REFERENCES attendance_records (shift_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_audit (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    shift_id BIGINT UNSIGNED,
    admin_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(64) NOT NULL,
    before_value JSON NOT NULL,
    after_value JSON NOT NULL,
    reason TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    INDEX attendance_audit_history (scope, shift_id, id),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces (id),
    FOREIGN KEY (shift_id) REFERENCES attendance_shifts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_report_policy (
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    require_checkout TINYINT UNSIGNED NOT NULL CHECK (require_checkout IN (0, 1)),
    excuse_holidays TINYINT UNSIGNED NOT NULL CHECK (excuse_holidays IN (0, 1)),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_report_holidays (
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    holiday_date DATE NOT NULL,
    name VARCHAR(100) NOT NULL CHECK (CHAR_LENGTH(name) BETWEEN 1 AND 100),
    PRIMARY KEY (scope, holiday_date),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Customer support, reviews and counters

CREATE TABLE IF NOT EXISTS support_messages (
    message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    message TEXT NOT NULL,
    submitted_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (message_id),
    INDEX support_messages_by_workspace (workspace_id, submitted_at, message_id),
    INDEX support_messages_by_user (workspace_id, user_id, submitted_at, message_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
    `review_id` VARBINARY(128) NOT NULL,
    `user_id` BIGINT NULL,
    `rating` BIGINT NULL,
    `review` MEDIUMTEXT NULL,
    `at` MEDIUMTEXT NULL,
    `workspace_id` VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `position` INT UNSIGNED NOT NULL,
    `metadata` JSON NULL,
    PRIMARY KEY (workspace_id, `review_id`),
    INDEX (workspace_id, user_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS workspace_counters (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `counter_name` VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    `counter_value` BIGINT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, `counter_name`),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Keep payment history independently of booking, pass and compound status.
CREATE TABLE IF NOT EXISTS payment_records (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payment_type ENUM('parking', 'compound', 'pass') NOT NULL,
    source_id VARBINARY(80) NOT NULL,
    reference_label VARCHAR(128) NOT NULL,
    amount_cents BIGINT UNSIGNED NOT NULL CHECK (amount_cents > 0),
    paid_at BIGINT NULL,
    PRIMARY KEY (workspace_id, payment_type, source_id),
    INDEX payment_records_by_date (workspace_id, paid_at),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS payment_records_no_update BEFORE UPDATE ON payment_records
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recorded payments cannot be edited';

CREATE TRIGGER IF NOT EXISTS payment_records_no_delete BEFORE DELETE ON payment_records
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recorded payments cannot be deleted';

-- Add newer attendance fields on existing installations.
ALTER TABLE attendance_shifts
    ADD COLUMN IF NOT EXISTS break_starts_at BIGINT NULL,
    ADD COLUMN IF NOT EXISTS break_ends_at BIGINT NULL;

ALTER TABLE attendance_requests
    ADD COLUMN IF NOT EXISTS clarification_reason TEXT,
    ADD COLUMN IF NOT EXISTS clarifier_id BIGINT UNSIGNED,
    ADD COLUMN IF NOT EXISTS clarified_at BIGINT,
    ADD COLUMN IF NOT EXISTS clarification_reply TEXT,
    ADD COLUMN IF NOT EXISTS replied_at BIGINT;

CREATE INDEX IF NOT EXISTS attendance_shift_location_staff
    ON attendance_shifts (scope, lot_id, staff_id);

CREATE INDEX IF NOT EXISTS attendance_request_kind
    ON attendance_requests (shift_id, kind, id);

ALTER TABLE attendance_report_holidays
    ADD COLUMN IF NOT EXISTS is_operational TINYINT UNSIGNED NOT NULL DEFAULT 0;

-- Use the same workspace lock as PHP when updating the shared catalog.
START TRANSACTION;
INSERT INTO mypark_workspaces (id) VALUES ('shared')
    ON DUPLICATE KEY UPDATE id = id;

-- Existing JSON records must be migrated before inserting default rows.
SET @mypark_legacy_users = 0, @mypark_legacy_lots = 0;
SET @mypark_has_legacy = EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mypark_records' AND TABLE_TYPE = 'BASE TABLE'
);
EXECUTE IMMEDIATE IF(@mypark_has_legacy,
    'SELECT COALESCE(SUM(collection IN (''users'', ''demo_users'')), 0),
            COALESCE(SUM(collection IN (''lots'', ''demo_lots'')), 0)
     INTO @mypark_legacy_users, @mypark_legacy_lots FROM mypark_records WHERE workspace_id = ''shared''',
    'DO 0');

-- Start with the four PHP demo accounts and their existing login keys.
-- Seed only when neither normalized nor legacy accounts exist in this workspace.
INSERT INTO users (workspace_id, user_id, login_key, position, full_name, email, password_hash, role, metadata)
SELECT 'shared', demo.id, CAST(demo.id - 1 AS CHAR), demo.id - 1,
    demo.name, demo.email, demo.password, demo.role, JSON_OBJECT()
FROM (
    SELECT 1 AS id, 'Super Admin' AS name, 'superadmin@park.com' AS email, '$2y$10$jvVZLLVr/O0SZwXDWeWyc.tTQJLs/yPP3Y9CfoFfsbk60ujwW7SKu' AS password, 'superadmin' AS role
    UNION ALL
    SELECT 2, 'Parking Admin', 'admin@park.com', '$2y$10$VI6jW0EXt9DIhWMC6Vs8vO3yxxn3wCrekPf9lYZqnhUI1VqwgmwDO', 'admin'
    UNION ALL
    SELECT 3, 'Parking Staff', 'staff@park.com', '$2y$10$g18IShhGGw6gdwbalo83DOPxu0QPilMYAoqZqAoAjLZLZiaXiutie', 'staff'
    UNION ALL
    SELECT 4, 'Parking Member', 'user@park.com', '$2y$10$q.OiTZ3mm041MN52Uxa7TuelKtLFIL9Bwv/pXdobjRUoA.aj9pGEy', 'user'
) AS demo
WHERE NOT EXISTS (SELECT 1 FROM users WHERE workspace_id = 'shared')
    AND @mypark_legacy_users = 0;

-- Malaysia parking catalog supplied for MyPark, plus two original Sabah locations.
-- Approximate area points use GeoNames (CC BY 4.0, https://www.geonames.org/export/),
-- OpenStreetMap contributors (https://www.openstreetmap.org/copyright), and
-- MyGeoName (https://mygeoname.mygeoportal.gov.my/).
CREATE TEMPORARY TABLE mypark_parking_seed (
    list_no INT UNSIGNED PRIMARY KEY,
    name VARCHAR(128) NOT NULL UNIQUE,
    state VARCHAR(64) NOT NULL,
    city VARCHAR(64) NULL,
    address VARCHAR(255) NULL,
    lat DOUBLE NULL,
    lng DOUBLE NULL,
    approximate_lat DOUBLE NULL,
    approximate_lng DOUBLE NULL,
    capacity BIGINT NULL,
    oku_capacity BIGINT NULL,
    rate DECIMAL(12,2) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO mypark_parking_seed (list_no, name, state, lat, lng, approximate_lat, approximate_lng) VALUES
    (1, 'Kota Kinabalu Waterfront', 'Sabah', 5.9804, 116.0735, NULL, NULL),
    (2, 'Sandakan Central Parking', 'Sabah', 5.8402, 118.1179, NULL, NULL),
    (3, 'Tawau Town Centre', 'Sabah', NULL, NULL, 4.24482, 117.89115),
    (4, 'Gaya Street Parking', 'Sabah', NULL, NULL, 5.98503, 116.07785),
    (5, 'Likas Bay Parking', 'Sabah', NULL, NULL, 5.99349, 116.10197),
    (6, 'Damai Commercial Parking', 'Sabah', NULL, NULL, 5.96233, 116.08984),
    (7, 'Inanam Town Parking', 'Sabah', NULL, NULL, 5.99220, 116.13210),
    (8, 'Putatan Central Parking', 'Sabah', NULL, NULL, 5.92580, 116.06094),
    (9, 'Donggongon Plaza Parking', 'Sabah', NULL, NULL, 5.90702, 116.10146),
    (10, 'Tuaran Market Parking', 'Sabah', NULL, NULL, 6.17740, 116.23140),
    (11, 'Kota Belud Town Parking', 'Sabah', NULL, NULL, 6.35100, 116.43050),
    (12, 'Kudat Harbour Parking', 'Sabah', NULL, NULL, 6.88732, 116.82364),
    (13, 'Ranau Central Parking', 'Sabah', NULL, NULL, 5.95380, 116.66410),
    (14, 'Keningau Commercial Parking', 'Sabah', NULL, NULL, 5.33780, 116.16020),
    (15, 'Lahad Datu Town Parking', 'Sabah', NULL, NULL, 5.02298, 118.32897),
    (16, 'Kuching Waterfront Parking', 'Sarawak', NULL, NULL, 1.55912, 110.34810),
    (17, 'Padungan Commercial Parking', 'Sarawak', NULL, NULL, 1.55352, 110.35869),
    (18, 'Pending Central Parking', 'Sarawak', NULL, NULL, 1.55000, 110.38333),
    (19, 'Petra Jaya Parking', 'Sarawak', NULL, NULL, 1.57158, 110.35120),
    (20, 'Miri Marina Parking', 'Sarawak', NULL, NULL, 4.38403, 113.97036),
    (21, 'Miri Town Parking', 'Sarawak', NULL, NULL, 4.39928, 113.99163),
    (22, 'Sibu Riverside Parking', 'Sarawak', NULL, NULL, 2.28492, 111.83076),
    (23, 'Bintulu Central Parking', 'Sarawak', NULL, NULL, 3.17043, 113.04046),
    (24, 'Kapit Town Parking', 'Sarawak', NULL, NULL, 1.99546, 112.93254),
    (25, 'Sri Aman Market Parking', 'Sarawak', NULL, NULL, 1.24722, 111.45278),
    (26, 'Bukit Bintang Central Parking', 'Kuala Lumpur', NULL, NULL, 3.14657, 101.71023),
    (27, 'KLCC District Parking', 'Kuala Lumpur', NULL, NULL, 3.15776, 101.71166),
    (28, 'Chinatown Parking', 'Kuala Lumpur', NULL, NULL, 3.14335, 101.69774),
    (29, 'Brickfields Central Parking', 'Kuala Lumpur', NULL, NULL, 3.12966, 101.68424),
    (30, 'Bangsar Commercial Parking', 'Kuala Lumpur', NULL, NULL, 3.12945, 101.67004),
    (31, 'Mont Kiara Parking', 'Kuala Lumpur', NULL, NULL, 3.16866, 101.65076),
    (32, 'Setapak Town Parking', 'Kuala Lumpur', NULL, NULL, 3.20700, 101.72700),
    (33, 'Taman Connaught Parking', 'Kuala Lumpur', NULL, NULL, 3.08323, 101.73534),
    (34, 'Wangsa Maju Parking', 'Kuala Lumpur', NULL, NULL, 3.20056, 101.73972),
    (35, 'Kepong Central Parking', 'Kuala Lumpur', NULL, NULL, 3.21398, 101.64018),
    (36, 'Shah Alam Central Parking', 'Selangor', NULL, NULL, 3.08507, 101.53281),
    (37, 'Setia Alam Commercial Parking', 'Selangor', NULL, NULL, 3.10155, 101.45565),
    (38, 'Petaling Jaya Central Parking', 'Selangor', NULL, NULL, 3.10726, 101.60671),
    (39, 'Kelana Jaya Parking', 'Selangor', NULL, NULL, 3.10390, 101.59674),
    (40, 'Damansara Utama Parking', 'Selangor', NULL, NULL, 3.13472, 101.62314),
    (41, 'Bandar Sunway Parking', 'Selangor', NULL, NULL, 3.06930, 101.60740),
    (42, 'Subang Jaya SS15 Parking', 'Selangor', NULL, NULL, 3.07858, 101.58950),
    (43, 'Puchong Commercial Parking', 'Selangor', NULL, NULL, 3.00000, 101.61667),
    (44, 'Klang Town Parking', 'Selangor', NULL, NULL, 3.03667, 101.44333),
    (45, 'Kajang Central Parking', 'Selangor', NULL, NULL, 2.99424, 101.78875),
    (46, 'Bangi Commercial Parking', 'Selangor', NULL, NULL, 2.94510, 101.77350),
    (47, 'Cyberjaya Central Parking', 'Selangor', NULL, NULL, 2.92281, 101.65718),
    (48, 'Rawang Town Parking', 'Selangor', NULL, NULL, 3.32130, 101.57670),
    (49, 'Ampang Commercial Parking', 'Selangor', NULL, NULL, 3.15000, 101.76667),
    (50, 'Johor Bahru Central Parking', 'Johor', NULL, NULL, 1.46550, 103.75780),
    (51, 'Taman Sentosa Parking', 'Johor', NULL, NULL, 1.49420, 103.77730),
    (52, 'Mount Austin Parking', 'Johor', NULL, NULL, 1.56090, 103.78200),
    (53, 'Bukit Indah Commercial Parking', 'Johor', NULL, NULL, 1.47999, 103.65959),
    (54, 'Puteri Harbour Parking', 'Johor', NULL, NULL, 1.41662, 103.65839),
    (55, 'Skudai Town Parking', 'Johor', NULL, NULL, 1.53741, 103.65779),
    (56, 'Kulai Central Parking', 'Johor', NULL, NULL, 1.65610, 103.60320),
    (57, 'Batu Pahat Commercial Parking', 'Johor', NULL, NULL, 1.85480, 102.93250),
    (58, 'Muar Riverside Parking', 'Johor', NULL, NULL, 2.04420, 102.56890),
    (59, 'Kluang Central Parking', 'Johor', NULL, NULL, 2.03046, 103.31689),
    (60, 'George Town Heritage Parking', 'Penang', NULL, NULL, 5.41574, 100.33428),
    (61, 'Gurney Drive Parking', 'Penang', NULL, NULL, 5.43944, 100.30917),
    (62, 'Pulau Tikus Commercial Parking', 'Penang', NULL, NULL, 5.43108, 100.31259),
    (63, 'Air Itam Central Parking', 'Penang', NULL, NULL, 5.40158, 100.27815),
    (64, 'Bayan Baru Parking', 'Penang', NULL, NULL, 5.32577, 100.28557),
    (65, 'Butterworth Central Parking', 'Penang', NULL, NULL, 5.39910, 100.36382),
    (66, 'Bukit Mertajam Parking', 'Penang', NULL, NULL, 5.36301, 100.46670),
    (67, 'Batu Kawan Commercial Parking', 'Penang', NULL, NULL, 5.25822, 100.42876),
    (68, 'Ipoh Old Town Parking', 'Perak', NULL, NULL, 4.59634, 101.07793),
    (69, 'Ipoh New Town Parking', 'Perak', NULL, NULL, 4.59419, 101.08414),
    (70, 'Meru Raya Parking', 'Perak', NULL, NULL, 4.67028, 101.07194),
    (71, 'Taiping Central Parking', 'Perak', NULL, NULL, 4.85213, 100.74190),
    (72, 'Teluk Intan Riverside Parking', 'Perak', NULL, NULL, 4.02219, 101.02083),
    (73, 'Manjung Commercial Parking', 'Perak', NULL, NULL, 4.19870, 100.67000),
    (74, 'Kuala Kangsar Town Parking', 'Perak', NULL, NULL, 4.77541, 100.94203),
    (75, 'Alor Setar Central Parking', 'Kedah', NULL, NULL, 6.12104, 100.36014),
    (76, 'Sungai Petani Commercial Parking', 'Kedah', NULL, NULL, 5.64700, 100.48772),
    (77, 'Kulim Central Parking', 'Kedah', NULL, NULL, 5.36499, 100.56177),
    (78, 'Kuah Waterfront Parking', 'Kedah', NULL, NULL, 6.32649, 99.84320),
    (79, 'Changlun Town Parking', 'Kedah', NULL, NULL, 6.43422, 100.43133),
    (80, 'Kota Bharu Central Parking', 'Kelantan', NULL, NULL, 6.12361, 102.24333),
    (81, 'Wakaf Che Yeh Parking', 'Kelantan', NULL, NULL, 6.08696, 102.23773),
    (82, 'Pasir Mas Town Parking', 'Kelantan', NULL, NULL, 6.04934, 102.13987),
    (83, 'Tanah Merah Commercial Parking', 'Kelantan', NULL, NULL, 5.80000, 102.15000),
    (84, 'Kuala Terengganu Waterfront Parking', 'Terengganu', NULL, NULL, 5.33020, 103.14080),
    (85, 'Gong Badak Parking', 'Terengganu', NULL, NULL, 5.40000, 103.08333),
    (86, 'Dungun Central Parking', 'Terengganu', NULL, NULL, 4.77500, 103.41620),
    (87, 'Chukai Commercial Parking', 'Terengganu', NULL, NULL, 4.23270, 103.41520),
    (88, 'Kuantan Riverside Parking', 'Pahang', NULL, NULL, 3.80659, 103.32899),
    (89, 'Indera Mahkota Parking', 'Pahang', NULL, NULL, 3.83544, 103.29633),
    (90, 'Temerloh Central Parking', 'Pahang', NULL, NULL, 3.45060, 102.41760),
    (91, 'Bentong Town Parking', 'Pahang', NULL, NULL, 3.52229, 101.90866),
    (92, 'Tanah Rata Parking', 'Pahang', NULL, NULL, 4.46361, 101.37630),
    (93, 'Seremban Central Parking', 'Negeri Sembilan', NULL, NULL, 2.72970, 101.93810),
    (94, 'Seremban 2 Commercial Parking', 'Negeri Sembilan', NULL, NULL, 2.68982, 101.90766),
    (95, 'Port Dickson Waterfront Parking', 'Negeri Sembilan', NULL, NULL, 2.52462, 101.79651),
    (96, 'Melaka Heritage Parking', 'Melaka', NULL, NULL, 2.19672, 102.24653),
    (97, 'Ayer Keroh Commercial Parking', 'Melaka', NULL, NULL, 2.26540, 102.28010),
    (98, 'Kangar Central Parking', 'Perlis', NULL, NULL, 6.44140, 100.19862),
    (99, 'Presint 15 Commercial Parking', 'Putrajaya', NULL, NULL, 2.93756, 101.71502),
    (100, 'Labuan Waterfront Parking', 'Labuan', NULL, NULL, 5.27582, 115.24510),
    (101, 'Tawau Tanjung Market', 'Sabah', 4.2434983, 117.8847606, NULL, NULL),
    (102, 'TAR UMT Sabah', 'Sabah', 6.02849, 116.12928, NULL, NULL);

-- Preserve existing MyPark settings for the four original locations on fresh imports.
UPDATE mypark_parking_seed SET city = 'Kota Kinabalu', address = 'Jalan Tun Fuad Stephens',
    capacity = 36, oku_capacity = 1, rate = 1.00 WHERE list_no = 1;
UPDATE mypark_parking_seed SET city = 'Sandakan', address = 'Bandar Sandakan',
    capacity = 24, rate = 1.00 WHERE list_no = 2;
UPDATE mypark_parking_seed SET city = 'Tawau', address = 'Jalan Dunlop, Bandar Tawau, 91000',
    capacity = 30, rate = 1.00 WHERE list_no = 101;
UPDATE mypark_parking_seed SET city = 'Kota Kinabalu', address = 'No. 1, Jalan Alamesra, Alamesra, 88450',
    capacity = 1, rate = 1.00 WHERE list_no = 102;

-- Use sample bay counts where the catalog has no configured capacity.
UPDATE mypark_parking_seed SET capacity = 30, oku_capacity = 2
WHERE approximate_lat IS NOT NULL;

-- Archive generated demo locations, keeping IDs and history.
UPDATE parking_locations AS lot
SET lot.deleted_at = DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%dT%H:%i:%sZ')
WHERE @mypark_legacy_lots = 0 AND lot.workspace_id = 'shared' AND lot.deleted_at IS NULL
    AND lot.name REGEXP '^Demo Parking - .+ [1-9][0-9]*$'
    AND lot.address = 'Demo location, no street address'
    AND lot.lat IS NULL AND lot.lng IS NULL AND lot.google_place_id IS NULL
    AND (lot.metadata IS NULL OR JSON_LENGTH(JSON_EXTRACT(lot.metadata, '$.parking_holds')) IS NULL
        OR JSON_LENGTH(JSON_EXTRACT(lot.metadata, '$.parking_holds')) = 0)
    AND NOT EXISTS (
        SELECT 1 FROM bookings AS booking
        WHERE booking.workspace_id = lot.workspace_id AND booking.lot_id = lot.location_id AND booking.status = 'active'
    );

-- Restore the original rows if the previous catalog import archived them.
UPDATE parking_locations AS lot
JOIN mypark_parking_seed AS seed ON seed.name = lot.name AND seed.address = lot.address
LEFT JOIN parking_locations AS active
    ON active.workspace_id = lot.workspace_id AND active.name = lot.name AND active.deleted_at IS NULL
SET lot.deleted_at = NULL
WHERE @mypark_legacy_lots = 0 AND lot.workspace_id = 'shared'
    AND lot.deleted_at IS NOT NULL AND lot.deleted_by IS NULL AND active.location_id IS NULL
    AND ((lot.location_id = 3 AND seed.list_no = 101) OR (lot.location_id = 4 AND seed.list_no = 102));

-- Reuse existing locations by name and fill in missing states. Preserve edits and archived rows.
UPDATE parking_locations AS lot
JOIN mypark_parking_seed AS seed ON seed.name = lot.name
SET lot.state = seed.state
WHERE @mypark_legacy_lots = 0 AND lot.workspace_id = 'shared' AND lot.state IS NULL AND lot.deleted_at IS NULL;

-- Apply the same sample counts to existing sites without overwriting configured counts.
UPDATE parking_locations AS lot
JOIN mypark_parking_seed AS seed ON seed.name = lot.name AND seed.state = lot.state
SET lot.capacity = GREATEST(seed.capacity, COALESCE(lot.oku_capacity, 0)),
    lot.oku_capacity = COALESCE(lot.oku_capacity, seed.oku_capacity),
    lot.metadata = JSON_SET(COALESCE(lot.metadata, JSON_OBJECT()), '$.sample_capacity', TRUE)
WHERE @mypark_legacy_lots = 0 AND lot.workspace_id = 'shared' AND lot.deleted_at IS NULL
    AND lot.capacity IS NULL AND seed.approximate_lat IS NOT NULL;

-- Backfill missing reference positions on existing active catalog rows.
UPDATE parking_locations AS lot
JOIN mypark_parking_seed AS seed ON seed.name = lot.name AND seed.state = lot.state
SET lot.approximate_lat = seed.approximate_lat, lot.approximate_lng = seed.approximate_lng
WHERE @mypark_legacy_lots = 0 AND lot.workspace_id = 'shared' AND lot.deleted_at IS NULL
    AND lot.approximate_lat IS NULL AND lot.approximate_lng IS NULL
    AND seed.approximate_lat IS NOT NULL;

SELECT COALESCE(MAX(location_id), 0), COALESCE(MAX(position) + 1, 0)
INTO @mypark_location_id_base, @mypark_location_position_base
FROM parking_locations WHERE workspace_id = 'shared';

INSERT INTO parking_locations (location_id, name, state, city, address, lat, lng,
    approximate_lat, approximate_lng, capacity, oku_capacity, rate, workspace_id, position, metadata)
SELECT @mypark_location_id_base + seed.list_no, seed.name, seed.state, seed.city, seed.address,
    seed.lat, seed.lng, seed.approximate_lat, seed.approximate_lng, seed.capacity, seed.oku_capacity,
    seed.rate, 'shared', @mypark_location_position_base + seed.list_no - 1,
    IF(seed.approximate_lat IS NOT NULL, JSON_OBJECT('sample_capacity', TRUE), NULL)
FROM mypark_parking_seed AS seed
WHERE @mypark_legacy_lots = 0 AND NOT EXISTS (
    SELECT 1 FROM parking_locations AS lot WHERE lot.workspace_id = 'shared' AND lot.name = seed.name
);

DROP TEMPORARY TABLE mypark_parking_seed;
COMMIT;

CREATE TABLE IF NOT EXISTS business_rule_history (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    change_id VARBINARY(32) NOT NULL,
    position INT UNSIGNED NOT NULL,
    kind VARCHAR(24) NOT NULL,
    subject VARCHAR(64) NOT NULL,
    scope_id INT UNSIGNED NOT NULL,
    effective_at BIGINT NOT NULL,
    changed_at BIGINT NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL,
    old_value JSON NULL,
    new_value JSON NOT NULL,
    metadata JSON NULL,
    PRIMARY KEY (workspace_id, change_id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
