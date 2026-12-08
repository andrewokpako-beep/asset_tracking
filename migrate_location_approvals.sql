USE asset_tracking;

INSERT IGNORE INTO privileges (privilege_key, label, description)
VALUES (
    'locations.approve',
    'Approve location changes',
    'Approve or reject location creation and activation requests submitted by another user.'
);

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id
FROM roles r
JOIN privileges p ON p.privilege_key = 'locations.approve'
WHERE r.name = 'Administrator';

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
