-- Additive migration. Run with the target MyPark database already selected.
-- Internal messages are separate from member support feedback.
CREATE TABLE IF NOT EXISTS team_message_threads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject VARCHAR(140) NOT NULL,
    location_name TEXT NULL,
    city TEXT NULL,
    status ENUM('open', 'escalated', 'resolved') NOT NULL DEFAULT 'open',
    updated_at BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY team_thread_workspace (workspace_id, id),
    INDEX team_thread_inbox (workspace_id, status, updated_at, id),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS team_message_posts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    thread_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    author_name TEXT NOT NULL,
    author_role ENUM('staff', 'admin', 'superadmin') NOT NULL,
    body TEXT NOT NULL,
    sent_at BIGINT UNSIGNED NOT NULL,
    submission_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    UNIQUE KEY team_post_submission (workspace_id, author_id, submission_id),
    INDEX team_thread_posts (workspace_id, thread_id, id),
    FOREIGN KEY (workspace_id, thread_id) REFERENCES team_message_threads (workspace_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
