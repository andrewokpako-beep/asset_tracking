-- Run once on an existing AssetTrack database to enable Google sign-in settings
-- and to store a location on each user account.
USE asset_tracking;

SET @has_user_location = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='location_id'
);
SET @add_user_location = IF(@has_user_location=0,
    'ALTER TABLE users ADD COLUMN location_id INT UNSIGNED NULL AFTER role_id',
    'SELECT 1'
);
PREPARE user_location_stmt FROM @add_user_location;
EXECUTE user_location_stmt;
DEALLOCATE PREPARE user_location_stmt;

SET @has_user_location_index = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND INDEX_NAME='idx_users_location_id'
);
SET @add_user_location_index = IF(@has_user_location_index=0,
    'ALTER TABLE users ADD INDEX idx_users_location_id (location_id)',
    'SELECT 1'
);
PREPARE user_location_index_stmt FROM @add_user_location_index;
EXECUTE user_location_index_stmt;
DEALLOCATE PREPARE user_location_index_stmt;

SET @has_user_location_fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='users' AND CONSTRAINT_NAME='fk_users_location'
);
SET @add_user_location_fk = IF(@has_user_location_fk=0,
    'ALTER TABLE users ADD CONSTRAINT fk_users_location FOREIGN KEY (location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE user_location_fk_stmt FROM @add_user_location_fk;
EXECUTE user_location_fk_stmt;
DEALLOCATE PREPARE user_location_fk_stmt;

SET @has_last_login = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='last_login_at'
);
SET @add_last_login = IF(@has_last_login=0,
    'ALTER TABLE users ADD COLUMN last_login_at TIMESTAMP NULL AFTER is_active',
    'SELECT 1'
);
PREPARE last_login_stmt FROM @add_last_login;
EXECUTE last_login_stmt;
DEALLOCATE PREPARE last_login_stmt;

UPDATE users SET last_login_at=created_at WHERE last_login_at IS NULL;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('google_auth_enabled', '0'),
    ('google_auth_configured', '0'),
    ('google_auth_client_id', ''),
    ('google_auth_client_secret', ''),
    ('google_auth_redirect_uri', ''),
    ('google_workspace_domain_only', '0'),
    ('google_workspace_domain', '');
