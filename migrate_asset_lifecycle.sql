-- Asset lifecycle features and independent approval workflow.
-- Back up the database before importing this migration. Run once for existing installations.
USE asset_tracking;

ALTER TABLE assets
    ADD COLUMN supplier_name VARCHAR(160) NULL AFTER purchase_date,
    ADD COLUMN purchase_order VARCHAR(120) NULL AFTER supplier_name,
    ADD COLUMN purchase_cost DECIMAL(12,2) NULL AFTER purchase_order,
    ADD COLUMN warranty_expiry DATE NULL AFTER purchase_cost,
    ADD COLUMN useful_life_months SMALLINT UNSIGNED NULL AFTER warranty_expiry;

INSERT IGNORE INTO privileges (privilege_key, label, description) VALUES
    ('assets.lifecycle_request', 'Request asset lifecycle changes', 'Request assignments, maintenance, purchases, and disposals for independent review.'),
    ('assets.lifecycle_approve', 'Approve asset lifecycle changes', 'Review and approve lifecycle requests submitted by another user.'),
    ('assets.stocktake', 'Run stocktakes', 'Create stocktakes and record physical asset checks.'),
    ('reports.view', 'View asset reports', 'View and export asset register reports.'),
    ('people.approve', 'Approve people changes', 'Approve people email changes submitted by another user.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
WHERE r.name = 'Administrator';

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
    ON p.privilege_key IN ('assets.lifecycle_request', 'assets.stocktake', 'reports.view')
WHERE r.name = 'Staff';

CREATE TABLE IF NOT EXISTS asset_assignment_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    old_person_id INT UNSIGNED NULL,
    new_person_id INT UNSIGNED NULL,
    old_location_id INT UNSIGNED NULL,
    new_location_id INT UNSIGNED NULL,
    changed_by INT UNSIGNED NULL,
    notes VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_assignment_history_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_assignment_history_old_person FOREIGN KEY (old_person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_assignment_history_new_person FOREIGN KEY (new_person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_assignment_history_old_location FOREIGN KEY (old_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_assignment_history_new_location FOREIGN KEY (new_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_assignment_history_actor FOREIGN KEY (changed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_assignment_history_asset (asset_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS maintenance_records (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    reported_by INT UNSIGNED NULL,
    issue_description VARCHAR(2000) NOT NULL,
    vendor_name VARCHAR(160) NULL,
    status ENUM('Open', 'In Progress', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Open',
    opened_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    cost DECIMAL(12,2) NULL,
    notes TEXT NULL,
    CONSTRAINT fk_maintenance_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_maintenance_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_maintenance_asset (asset_id, opened_at),
    INDEX idx_maintenance_status (status, opened_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stocktake_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    status ENUM('Open', 'Pending Review', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Open',
    created_by INT UNSIGNED NULL,
    reviewed_by INT UNSIGNED NULL,
    notes VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_stocktake_creator FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_stocktake_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_stocktake_status (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stocktake_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id INT UNSIGNED NOT NULL,
    asset_id INT UNSIGNED NOT NULL,
    expected_location_id INT UNSIGNED NULL,
    expected_person_id INT UNSIGNED NULL,
    verified TINYINT(1) NOT NULL DEFAULT 0,
    observed_location_id INT UNSIGNED NULL,
    checked_by INT UNSIGNED NULL,
    checked_at TIMESTAMP NULL,
    notes VARCHAR(500) NULL,
    CONSTRAINT fk_stocktake_item_session FOREIGN KEY (session_id) REFERENCES stocktake_sessions(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_stocktake_item_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_stocktake_expected_location FOREIGN KEY (expected_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_stocktake_expected_person FOREIGN KEY (expected_person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_stocktake_observed_location FOREIGN KEY (observed_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_stocktake_checker FOREIGN KEY (checked_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    UNIQUE KEY uq_stocktake_session_asset (session_id, asset_id),
    INDEX idx_stocktake_item_verified (session_id, verified)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS asset_lifecycle_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    request_type ENUM('Assignment', 'Maintenance', 'MaintenanceComplete', 'Purchase', 'Disposal') NOT NULL,
    payload_json JSON NOT NULL,
    reason VARCHAR(2000) NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected', 'Recalled') NOT NULL DEFAULT 'Pending',
    reviewed_by INT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    recalled_by INT UNSIGNED NULL,
    recalled_at TIMESTAMP NULL,
    recall_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_lifecycle_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lifecycle_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lifecycle_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_lifecycle_recaller FOREIGN KEY (recalled_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_lifecycle_status (status, created_at),
    INDEX idx_lifecycle_asset (asset_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_app_settings_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('people_email_edit_enabled', '1'),
    ('people_email_edit_requires_approval', '1');

CREATE TABLE IF NOT EXISTS people_change_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id INT UNSIGNED NOT NULL,
    field_name ENUM('email') NOT NULL DEFAULT 'email',
    old_value VARCHAR(190) NULL,
    new_value VARCHAR(190) NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    requested_by INT UNSIGNED NOT NULL,
    reviewed_by INT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_people_change_person FOREIGN KEY (person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_people_change_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_people_change_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_people_change_status (status, created_at),
    INDEX idx_people_change_person (person_id, created_at)
) ENGINE=InnoDB;

