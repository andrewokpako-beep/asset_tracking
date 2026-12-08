-- Configure which active departments can receive new retirement requests.
-- Run once against an existing AssetTrack database.
USE asset_tracking;

ALTER TABLE departments
    ADD COLUMN can_receive_retirement_requests TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;
