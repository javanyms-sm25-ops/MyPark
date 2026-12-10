-- Additive upgrade: existing conversations and posts are preserved.
CREATE TABLE IF NOT EXISTS team_message_reads (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    seen_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (workspace_id, post_id, user_id),
    INDEX team_reads_user (workspace_id, user_id, post_id),
    FOREIGN KEY (post_id) REFERENCES team_message_posts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
