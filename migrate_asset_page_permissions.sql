-- Split asset workflow access into independently assignable page permissions.
-- Import once for existing installations after taking a database backup.
USE asset_tracking;

INSERT IGNORE INTO privileges (privilege_key, label, description) VALUES
    ('assets.assignment_request', 'Request asset assignment changes', 'Request a new location or assignee for an asset.'),
    ('assets.maintenance_request', 'Request asset maintenance', 'Request maintenance or review to close a maintenance record.'),
    ('assets.purchase_request', 'Request purchase detail changes', 'Request purchase, supplier, cost, warranty, or useful-life changes.'),
    ('assets.disposal_request', 'Request asset disposal', 'Request retirement or disposal of an asset.'),
    ('assets.maintenance_view', 'View asset maintenance history', 'View maintenance records and close-review status for assets.'),
    ('assets.request_history', 'View asset request history', 'View lifecycle request history and reviewer decisions for assets.');

-- Preserve existing lifecycle request access when upgrading older roles.
INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT existing.role_id, granular.id
FROM role_privileges existing
JOIN privileges legacy ON legacy.id=existing.privilege_id AND legacy.privilege_key='assets.lifecycle_request'
CROSS JOIN privileges granular
WHERE granular.privilege_key IN (
    'assets.assignment_request', 'assets.maintenance_request', 'assets.purchase_request',
    'assets.disposal_request', 'assets.maintenance_view', 'assets.request_history'
);

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id FROM roles r CROSS JOIN privileges p
WHERE r.name='Administrator'
  AND p.privilege_key IN (
    'assets.assignment_request', 'assets.maintenance_request', 'assets.purchase_request',
    'assets.disposal_request', 'assets.maintenance_view', 'assets.request_history'
  );
