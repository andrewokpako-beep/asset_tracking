-- Approval workflow for correcting an existing asset's category.
-- Run once on databases that already have the asset lifecycle tables.
USE asset_tracking;

INSERT IGNORE INTO privileges (privilege_key, label, description) VALUES
    ('assets.category_request', 'Request asset category correction', 'Submit an existing asset category correction for independent approval.'),
    ('assets.category_approve', 'Approve asset category corrections', 'Review and approve or reject category correction requests.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
WHERE r.name = 'Administrator' AND p.privilege_key IN ('assets.category_request', 'assets.category_approve');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
WHERE r.name = 'Staff' AND p.privilege_key = 'assets.category_request';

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
