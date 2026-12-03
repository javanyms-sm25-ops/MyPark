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
