-- Link directory people to sign-in accounts and enable custodian handovers.
-- Run once after migrate_google_auth.sql and migrate_asset_lifecycle.sql.
USE asset_tracking;

SET @has_people_user_id = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='people' AND COLUMN_NAME='user_id'
);
SET @add_people_user_id = IF(@has_people_user_id=0,
    'ALTER TABLE people ADD COLUMN user_id INT UNSIGNED NULL AFTER email',
    'SELECT 1'
);
PREPARE people_user_stmt FROM @add_people_user_id;
EXECUTE people_user_stmt;
DEALLOCATE PREPARE people_user_stmt;

SET @has_people_user_index = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='people' AND INDEX_NAME='uq_people_user_id'
);
SET @add_people_user_index = IF(@has_people_user_index=0,
    'ALTER TABLE people ADD UNIQUE KEY uq_people_user_id (user_id)',
    'SELECT 1'
);
PREPARE people_user_index_stmt FROM @add_people_user_index;
EXECUTE people_user_index_stmt;
DEALLOCATE PREPARE people_user_index_stmt;

SET @has_people_user_fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='people' AND CONSTRAINT_NAME='fk_people_user'
);
SET @add_people_user_fk = IF(@has_people_user_fk=0,
    'ALTER TABLE people ADD CONSTRAINT fk_people_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE people_user_fk_stmt FROM @add_people_user_fk;
EXECUTE people_user_fk_stmt;
DEALLOCATE PREPARE people_user_fk_stmt;

CREATE TABLE IF NOT EXISTS asset_handover_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    from_person_id INT UNSIGNED NOT NULL,
    to_person_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    status ENUM('Pending', 'Accepted', 'Declined', 'Cancelled') NOT NULL DEFAULT 'Pending',
    reason VARCHAR(1000) NOT NULL,
    responded_by INT UNSIGNED NULL,
    response_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at TIMESTAMP NULL,
    CONSTRAINT fk_handover_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_handover_from_person FOREIGN KEY (from_person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_handover_to_person FOREIGN KEY (to_person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_handover_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_handover_responder FOREIGN KEY (responded_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_handover_recipient_status (to_person_id, status, created_at),
    INDEX idx_handover_asset_status (asset_id, status)
) ENGINE=InnoDB;

INSERT IGNORE INTO privileges (privilege_key, label, description)
VALUES ('assets.custodian', 'Manage assigned assets', 'Request retirement or handover for assets assigned to the linked person account.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p ON p.privilege_key='assets.custodian'
WHERE r.name IN ('Administrator', 'Staff');

INSERT IGNORE INTO app_settings (setting_key, setting_value)
VALUES ('people_account_link_enabled', '1');
