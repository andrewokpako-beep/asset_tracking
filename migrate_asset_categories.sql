-- Create an editable asset category list and preserve every category already in use.
-- Import once for existing installations after taking a database backup.
USE asset_tracking;

UPDATE privileges
SET description='Manage asset tag prefixes, sequences, and asset categories.'
WHERE privilege_key='settings.manage';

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
