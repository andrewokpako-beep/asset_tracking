CREATE DATABASE IF NOT EXISTS asset_tracking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE asset_tracking;

CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS privileges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    privilege_key VARCHAR(80) NOT NULL UNIQUE,
    label VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_privileges (
    role_id INT UNSIGNED NOT NULL,
    privilege_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, privilege_id),
    CONSTRAINT fk_role_privileges_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_role_privileges_privilege FOREIGN KEY (privilege_id) REFERENCES privileges(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO roles (name, description, is_system) VALUES
    ('Administrator', 'Full access to all application features.', 1),
    ('Staff', 'Manage assets and view the audit log.', 1);

INSERT IGNORE INTO privileges (privilege_key, label, description) VALUES
    ('assets.view', 'View assets', 'View the asset register and asset details.'),
    ('assets.manage', 'Manage assets', 'Create and update asset records.'),
    ('assets.bad_request', 'Request bad-condition review', 'Submit assets for bad-condition review.'),
    ('assets.bad_approve', 'Approve bad-condition requests', 'Approve or reject requests submitted by another user.'),
    ('assets.assignment_request', 'Request asset assignment changes', 'Request a new location or assignee for an asset.'),
    ('assets.maintenance_request', 'Request asset maintenance', 'Request maintenance or review to close a maintenance record.'),
    ('assets.purchase_request', 'Request purchase detail changes', 'Request purchase, supplier, cost, warranty, or useful-life changes.'),
    ('assets.disposal_request', 'Request asset disposal', 'Request retirement or disposal of an asset.'),
    ('assets.maintenance_view', 'View asset maintenance history', 'View maintenance records and close-review status for assets.'),
    ('assets.request_history', 'View asset request history', 'View lifecycle request history and reviewer decisions for assets.'),
    ('assets.category_request', 'Request asset category correction', 'Submit an existing asset category correction for independent approval.'),
    ('assets.category_approve', 'Approve asset category corrections', 'Review and approve or reject category correction requests.'),
    ('reports.assets', 'View asset register report', 'View and export the complete asset register report.'),
    ('reports.warranties', 'View warranty expiry report', 'View and export warranty expiry data.'),
    ('reports.maintenance', 'View maintenance history report', 'View and export maintenance history.'),
    ('reports.assignments', 'View assignment history report', 'View and export asset assignment history.'),
    ('reports.stocktakes', 'View stocktake results report', 'View and export stocktake verification results.'),
    ('locations.manage', 'Manage locations and departments', 'Add, update, and deactivate locations and their departments.'),
    ('locations.approve', 'Approve location changes', 'Approve or reject location creation and activation requests submitted by another user.'),
    ('departments.request', 'Request department changes', 'Request new departments/outlets and department location moves for approval.'),
    ('departments.approve', 'Approve department changes', 'Review and approve or reject department creation and location move requests.'),
    ('people.manage', 'Manage people', 'Add, activate, and deactivate assignees.'),
    ('users.manage', 'Manage users', 'Create accounts and assign roles.'),
    ('roles.manage', 'Manage roles and privileges', 'Create roles and select their privileges.'),
    ('settings.manage', 'Manage settings', 'Manage asset tag prefixes, sequences, and asset categories.'),
    ('audit.view', 'View audit log', 'View application audit history.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r CROSS JOIN privileges p WHERE r.name = 'Administrator';

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
    ON p.privilege_key IN ('assets.view', 'assets.manage', 'assets.bad_request', 'assets.category_request', 'audit.view')
WHERE r.name = 'Staff';

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS locations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    details VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS location_change_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_type ENUM('Create', 'Activate', 'Deactivate') NOT NULL,
    location_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    details VARCHAR(255) NULL,
    requested_by INT UNSIGNED NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_location_requests_location FOREIGN KEY (location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_location_requests_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_location_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_location_requests_status (status, created_at),
    INDEX idx_location_requests_location (location_id, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS departments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    can_receive_retirement_requests TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    approved_by INT UNSIGNED NULL,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_departments_location FOREIGN KEY (location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_departments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_departments_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    UNIQUE KEY uq_departments_location_name (location_id, name),
    INDEX idx_departments_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS department_change_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_type ENUM('Create', 'Move') NOT NULL,
    department_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    from_location_id INT UNSIGNED NULL,
    to_location_id INT UNSIGNED NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    requested_by INT UNSIGNED NOT NULL,
    reviewed_by INT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_department_request_department FOREIGN KEY (department_id) REFERENCES departments(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_request_from_location FOREIGN KEY (from_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_department_request_to_location FOREIGN KEY (to_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_department_request_status (status, created_at),
    INDEX idx_department_request_record (department_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS people (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NULL,
    department_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_people_department FOREIGN KEY (department_id) REFERENCES departments(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_people_department (department_id),
    INDEX idx_people_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS asset_tag_prefixes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    prefix VARCHAR(20) NOT NULL UNIQUE,
    next_number INT UNSIGNED NOT NULL DEFAULT 1,
    number_padding TINYINT UNSIGNED NOT NULL DEFAULT 4,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_tag VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    category VARCHAR(100) NOT NULL,
    serial_number VARCHAR(120) NULL,
    location_id INT UNSIGNED NOT NULL,
    person_id INT UNSIGNED NULL,
    status ENUM('In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad') NOT NULL DEFAULT 'In Stock',
    purchase_date DATE NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_assets_location FOREIGN KEY (location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_assets_person FOREIGN KEY (person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_assets_name (name),
    INDEX idx_assets_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS asset_category_change_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    old_category VARCHAR(100) NOT NULL,
    new_category VARCHAR(100) NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    requested_by INT UNSIGNED NOT NULL,
    reviewed_by INT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_category_request_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_category_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_category_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_category_request_status (status, created_at),
    INDEX idx_category_request_asset (asset_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS asset_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_asset_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_asset_categories_active (is_active, name)
) ENGINE=InnoDB;

INSERT IGNORE INTO asset_categories (name)
SELECT DISTINCT TRIM(category) FROM assets WHERE TRIM(category) <> '';

INSERT IGNORE INTO asset_categories (name) VALUES
    ('Laptop'), ('Desktop computer'), ('Monitor'), ('Printer'), ('Mobile phone'), ('Other');

CREATE TABLE IF NOT EXISTS bad_asset_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by INT UNSIGNED NULL,
    decision_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    CONSTRAINT fk_bad_requests_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_bad_requests_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_bad_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_bad_requests_status (status, created_at),
    INDEX idx_bad_requests_asset (asset_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT UNSIGNED NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    summary VARCHAR(255) NOT NULL,
    details_json JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_audit_entity (entity_type, entity_id),
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;

INSERT IGNORE INTO asset_tag_prefixes (name, prefix, next_number, number_padding)
VALUES ('General', 'AST-', 1, 4);
