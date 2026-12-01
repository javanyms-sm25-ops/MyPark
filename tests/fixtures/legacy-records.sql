-- The PHP workflows retain their existing record formats. Each business record
-- is saved independently, keyed by its collection and original array key.
CREATE TABLE IF NOT EXISTS mypark_records (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    collection VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    record_key VARBINARY(128) NOT NULL,
    position INT UNSIGNED NOT NULL,
    payload JSON NOT NULL,
    PRIMARY KEY (workspace_id, collection, record_key),
    INDEX mypark_record_order (workspace_id, collection, position),
    FOREIGN KEY (workspace_id) REFERENCES mypark_workspaces (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mypark_record_parts (
    workspace_id VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    collection VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    record_key VARBINARY(128) NOT NULL,
    part_number INT UNSIGNED NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    PRIMARY KEY (workspace_id, collection, record_key, part_number),
    FOREIGN KEY (workspace_id, collection, record_key)
        REFERENCES mypark_records (workspace_id, collection, record_key) ON DELETE CASCADE
) ENGINE=InnoDB;
