USE asset_tracking;

UPDATE privileges
SET label = 'Manage locations and departments',
    description = 'Add, update, and deactivate locations and their departments.'
WHERE privilege_key = 'locations.manage';

CREATE TABLE departments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    location_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    can_receive_retirement_requests TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_departments_location FOREIGN KEY (location_id) REFERENCES locations(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    UNIQUE KEY uq_departments_location_name (location_id, name),
    INDEX idx_departments_name (name)
) ENGINE=InnoDB;

ALTER TABLE people ADD COLUMN department_id INT UNSIGNED NULL AFTER department;
ALTER TABLE people ADD INDEX idx_people_department (department_id);
ALTER TABLE people ADD CONSTRAINT fk_people_department
    FOREIGN KEY (department_id) REFERENCES departments(id) ON UPDATE CASCADE ON DELETE SET NULL;

INSERT INTO departments (location_id, name)
SELECT NULL, TRIM(department)
FROM people
WHERE department IS NOT NULL AND TRIM(department) <> ''
GROUP BY TRIM(department);

UPDATE people p
JOIN departments d ON d.location_id IS NULL AND d.name = TRIM(p.department)
SET p.department_id = d.id
WHERE p.department IS NOT NULL AND TRIM(p.department) <> '';
