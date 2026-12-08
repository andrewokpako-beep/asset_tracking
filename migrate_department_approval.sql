-- Adds creator/approver details and approval-gated department creation/moves.
-- Run once on databases that already have the departments table.
USE asset_tracking;

ALTER TABLE departments
    ADD COLUMN created_by INT UNSIGNED NULL AFTER is_active,
    ADD COLUMN approved_by INT UNSIGNED NULL AFTER created_by,
    ADD COLUMN approved_at TIMESTAMP NULL AFTER approved_by,
    ADD CONSTRAINT fk_departments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_departments_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL;

UPDATE departments d
JOIN (
    SELECT entity_id, MAX(actor_id) AS actor_id
    FROM audit_log
    WHERE entity_type='department' AND action='department.created' AND actor_id IS NOT NULL
    GROUP BY entity_id
) created ON created.entity_id=d.id
SET d.created_by=created.actor_id
WHERE d.created_by IS NULL;

INSERT IGNORE INTO privileges (privilege_key, label, description) VALUES
    ('departments.request', 'Request department changes', 'Request new departments/outlets and department location moves for approval.'),
    ('departments.approve', 'Approve department changes', 'Review and approve or reject department creation and location move requests.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r JOIN privileges p
WHERE r.name = 'Administrator' AND p.privilege_key IN ('departments.request', 'departments.approve');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT rp.role_id, p.id FROM role_privileges rp
JOIN privileges existing ON existing.id=rp.privilege_id AND existing.privilege_key='locations.manage'
JOIN privileges p ON p.privilege_key='departments.request';

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT rp.role_id, p.id FROM role_privileges rp
JOIN privileges existing ON existing.id=rp.privilege_id AND existing.privilege_key='locations.approve'
JOIN privileges p ON p.privilege_key='departments.approve';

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
