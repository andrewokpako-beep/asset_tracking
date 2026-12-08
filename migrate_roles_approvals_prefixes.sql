USE asset_tracking;

CREATE TABLE roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE privileges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    privilege_key VARCHAR(80) NOT NULL UNIQUE,
    label VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE role_privileges (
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
    ('locations.manage', 'Manage locations', 'Add, activate, and deactivate locations.'),
    ('people.manage', 'Manage people', 'Add, activate, and deactivate assignees.'),
    ('users.manage', 'Manage users', 'Create accounts and assign roles.'),
    ('roles.manage', 'Manage roles and privileges', 'Create roles and select their privileges.'),
    ('settings.manage', 'Manage settings', 'Configure asset tag prefixes and sequences.'),
    ('audit.view', 'View audit log', 'View application audit history.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r CROSS JOIN privileges p WHERE r.name = 'Administrator';
INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
    ON p.privilege_key IN ('assets.view', 'assets.manage', 'assets.bad_request', 'audit.view')
WHERE r.name = 'Staff';

ALTER TABLE users ADD COLUMN role_id INT UNSIGNED NULL AFTER password_hash;
UPDATE users u JOIN roles r ON r.name = CASE u.role WHEN 'admin' THEN 'Administrator' ELSE 'Staff' END
SET u.role_id = r.id;
ALTER TABLE users MODIFY role_id INT UNSIGNED NOT NULL;
ALTER TABLE users ADD CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT;

CREATE TABLE asset_tag_prefixes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    prefix VARCHAR(20) NOT NULL UNIQUE,
    next_number INT UNSIGNED NOT NULL DEFAULT 1,
    number_padding TINYINT UNSIGNED NOT NULL DEFAULT 4,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO asset_tag_prefixes (name, prefix, next_number, number_padding)
SELECT 'General', 'AST-', COALESCE(MAX(CAST(SUBSTRING(asset_tag, 5) AS UNSIGNED)), 0) + 1, 4
FROM assets WHERE asset_tag REGEXP '^AST-[0-9]+$';

ALTER TABLE assets MODIFY status ENUM('In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad') NOT NULL DEFAULT 'In Stock';

CREATE TABLE bad_asset_requests (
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

