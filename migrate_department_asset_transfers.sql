-- Department intake and acceptance workflow for assigned assets sent for repair or assessment.
USE asset_tracking;

CREATE TABLE IF NOT EXISTS department_asset_transfers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_lifecycle_request_id INT UNSIGNED NULL UNIQUE,
    asset_id INT UNSIGNED NOT NULL,
    from_person_id INT UNSIGNED NOT NULL,
    destination_department_id INT UNSIGNED NOT NULL,
    source_location_id INT UNSIGNED NULL,
    requested_by INT UNSIGNED NOT NULL,
    reason VARCHAR(2000) NOT NULL,
    asset_status_at_initiation VARCHAR(30) NOT NULL,
    status ENUM('Pending', 'Accepted', 'Declined', 'Cancelled') NOT NULL DEFAULT 'Pending',
    responded_by INT UNSIGNED NULL,
    response_note VARCHAR(1000) NULL,
    initiated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at TIMESTAMP NULL,
    received_at TIMESTAMP NULL,
    CONSTRAINT fk_department_transfer_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_transfer_from_person FOREIGN KEY (from_person_id) REFERENCES people(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_transfer_destination FOREIGN KEY (destination_department_id) REFERENCES departments(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_transfer_source_location FOREIGN KEY (source_location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_department_transfer_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_department_transfer_receiver FOREIGN KEY (responded_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_department_transfer_destination (destination_department_id, status, initiated_at),
    INDEX idx_department_transfer_asset (asset_id, status, initiated_at),
    INDEX idx_department_transfer_history (status, received_at, initiated_at)
) ENGINE=InnoDB;

SET @has_legacy_transfer_id = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='department_asset_transfers' AND COLUMN_NAME='legacy_lifecycle_request_id'
);
SET @add_legacy_transfer_id = IF(@has_legacy_transfer_id=0,
    'ALTER TABLE department_asset_transfers ADD COLUMN legacy_lifecycle_request_id INT UNSIGNED NULL UNIQUE AFTER id',
    'SELECT 1'
);
PREPARE add_legacy_transfer_id_stmt FROM @add_legacy_transfer_id;
EXECUTE add_legacy_transfer_id_stmt;
DEALLOCATE PREPARE add_legacy_transfer_id_stmt;

ALTER TABLE asset_lifecycle_requests
    MODIFY status ENUM('Pending', 'Approved', 'Rejected', 'Recalled', 'Superseded') NOT NULL DEFAULT 'Pending';

INSERT IGNORE INTO department_asset_transfers
    (legacy_lifecycle_request_id, asset_id, from_person_id, destination_department_id, source_location_id, requested_by, reason, asset_status_at_initiation, status, initiated_at)
SELECT lr.id, a.id, a.person_id, CAST(JSON_UNQUOTE(JSON_EXTRACT(lr.payload_json, '$.department_id')) AS UNSIGNED), a.location_id, lr.requested_by, lr.reason, a.status, 'Pending', lr.created_at
FROM asset_lifecycle_requests lr
JOIN assets a ON a.id=lr.asset_id AND a.person_id IS NOT NULL
JOIN departments d ON d.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(lr.payload_json, '$.department_id')) AS UNSIGNED)
WHERE lr.request_type='Disposal' AND lr.status='Pending'
  AND JSON_EXTRACT(lr.payload_json, '$.department_id') IS NOT NULL;

UPDATE asset_lifecycle_requests lr
JOIN department_asset_transfers t ON t.legacy_lifecycle_request_id=lr.id
SET lr.status='Superseded', lr.decision_note=CONCAT('Moved to department transfer note TRF-', YEAR(t.initiated_at), '-', LPAD(t.id, 6, '0'))
WHERE lr.request_type='Disposal' AND lr.status='Pending';

INSERT IGNORE INTO privileges (privilege_key, label, description)
VALUES ('reports.department_transfers', 'View department transfer report', 'View and export department asset intake and receipt history.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p ON p.privilege_key='reports.department_transfers'
WHERE r.name IN ('Administrator', 'Admin');
