-- Adds requester-controlled recall for pending retirement requests.
-- Run once against an existing AssetTrack database.
USE asset_tracking;

ALTER TABLE asset_lifecycle_requests
    MODIFY status ENUM('Pending', 'Approved', 'Rejected', 'Recalled') NOT NULL DEFAULT 'Pending',
    ADD COLUMN recalled_by INT UNSIGNED NULL AFTER decision_note,
    ADD COLUMN recalled_at TIMESTAMP NULL AFTER recalled_by,
    ADD COLUMN recall_note VARCHAR(1000) NULL AFTER recalled_at,
    ADD CONSTRAINT fk_lifecycle_recaller FOREIGN KEY (recalled_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL;
