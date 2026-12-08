-- Give each report its own access control so roles can access only their reports.
-- Existing reports.view grants are copied to each report as a one-time migration.
USE asset_tracking;

INSERT IGNORE INTO privileges (privilege_key, label, description) VALUES
    ('reports.assets', 'View asset register report', 'View and export the complete asset register report.'),
    ('reports.warranties', 'View warranty expiry report', 'View and export warranty expiry data.'),
    ('reports.maintenance', 'View maintenance history report', 'View and export maintenance history.'),
    ('reports.assignments', 'View assignment history report', 'View and export asset assignment history.'),
    ('reports.stocktakes', 'View stocktake results report', 'View and export stocktake verification results.');

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT existing.role_id, target_priv.id
FROM role_privileges existing
JOIN privileges legacy ON legacy.id=existing.privilege_id AND legacy.privilege_key='reports.view'
CROSS JOIN privileges target_priv
WHERE target_priv.privilege_key IN (
    'reports.assets', 'reports.warranties', 'reports.maintenance',
    'reports.assignments', 'reports.stocktakes'
);

INSERT IGNORE INTO role_privileges (role_id, privilege_id)
SELECT r.id, p.id
FROM roles r CROSS JOIN privileges p
WHERE r.name='Administrator'
  AND p.privilege_key IN (
    'reports.assets', 'reports.warranties', 'reports.maintenance',
    'reports.assignments', 'reports.stocktakes'
  );

-- Remove the old bundled permission after carrying its grants to the individual reports.
DELETE rp FROM role_privileges rp
JOIN privileges legacy ON legacy.id=rp.privilege_id
WHERE legacy.privilege_key='reports.view';
DELETE FROM privileges WHERE privilege_key='reports.view';
