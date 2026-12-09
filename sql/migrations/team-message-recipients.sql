-- Additive migration: keep all existing conversations and posts.
-- Run after team-messages.sql, with the target MyPark database selected.
CREATE TABLE IF NOT EXISTS team_message_recipients (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    thread_id BIGINT UNSIGNED NOT NULL,
    recipient_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recipient_id BIGINT UNSIGNED NULL,
    recipient_role ENUM('staff', 'admin', 'superadmin') NOT NULL,
    recipient_name TEXT NOT NULL,
    PRIMARY KEY (workspace_id, thread_id, recipient_key),
    INDEX team_recipient_account (workspace_id, recipient_id, thread_id),
    INDEX team_recipient_role (workspace_id, recipient_role, thread_id),
    FOREIGN KEY (workspace_id, thread_id) REFERENCES team_message_threads (workspace_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
