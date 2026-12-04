-- Additive migration. Run with the target MyPark database already selected.
CREATE TABLE IF NOT EXISTS work_patrols (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    shift_id BIGINT UNSIGNED NOT NULL,
    lot_id BIGINT UNSIGNED NOT NULL,
    started_at BIGINT NOT NULL,
    finished_at BIGINT NULL,
    state ENUM('active','paused','finished') NOT NULL,
    mode ENUM('manual','gps') NOT NULL,
    simulated TINYINT UNSIGNED NOT NULL DEFAULT 0,
    segment INT UNSIGNED NOT NULL DEFAULT 1,
    segment_started BIGINT NOT NULL,
    seconds_worked INT UNSIGNED NOT NULL DEFAULT 0,
    metres DOUBLE NOT NULL DEFAULT 0,
    lease_until BIGINT NOT NULL,
    last_point_at BIGINT NULL,
    device_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    INDEX patrol_staff (scope, staff_id, finished_at),
    INDEX patrol_site (scope, lot_id, started_at),
    FOREIGN KEY (scope) REFERENCES mypark_workspaces(id),
    FOREIGN KEY (shift_id) REFERENCES attendance_shifts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS work_patrol_points (
    patrol_id BIGINT UNSIGNED NOT NULL,
    recorded_at BIGINT NOT NULL,
    segment INT UNSIGNED NOT NULL,
    lat DECIMAL(9,6) NOT NULL,
    lng DECIMAL(9,6) NOT NULL,
    PRIMARY KEY (patrol_id, recorded_at),
    INDEX patrol_point_expiry (recorded_at),
    FOREIGN KEY (patrol_id) REFERENCES work_patrols(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS work_patrol_inspections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patrol_id BIGINT UNSIGNED NOT NULL,
    checked_at BIGINT NOT NULL,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    result VARCHAR(32) NOT NULL,
    booking_id BIGINT UNSIGNED NULL,
    UNIQUE KEY patrol_inspection_submission (patrol_id,request_key),
    FOREIGN KEY (patrol_id) REFERENCES work_patrols(id) ON DELETE CASCADE
) ENGINE=InnoDB;
