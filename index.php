<?php
declare(strict_types=1);
require __DIR__ . '/app.php';
if (isset($_GET['x'])) {
    if (!is_string($_GET['x'])) {
        http_response_code(400);
        exit('This link is invalid or has been changed. Return to the workspace and open the page again.');
    }
    try {
        $decodedQuery = app_decrypt_query($_GET['x']);
    } catch (Throwable $error) {
        http_response_code(400);
        exit('This link is invalid or has been changed. Return to the workspace and open the page again.');
    }
    $legacyParams = $_GET;
    unset($legacyParams['x']);
    if ($legacyParams) $decodedQuery = array_replace($decodedQuery, $legacyParams);
    $_GET = $decodedQuery;
    if ($legacyParams) redirect(app_query_url($_GET));
} elseif ($_GET) {
    redirect(app_query_url($_GET));
}
require_auth();

$pdo = db();
$page = (string) ($_GET['page'] ?? 'dashboard');
$dashboardPersonStmt = $pdo->prepare('SELECT id FROM people WHERE user_id=:user_id AND is_active=1 LIMIT 1');
$dashboardPersonStmt->execute(['user_id' => current_user()['id']]);
$dashboardPersonId = (int) ($dashboardPersonStmt->fetchColumn() ?: 0);
$departmentMembershipStmt = $pdo->prepare('SELECT d.id FROM people p JOIN departments d ON d.id=p.department_id WHERE p.user_id=:user_id AND p.is_active=1 AND d.is_active=1 LIMIT 1');
$departmentMembershipStmt->execute(['user_id' => current_user()['id']]);
$userDepartmentId = (int) ($departmentMembershipStmt->fetchColumn() ?: 0);
$hasDepartmentApprovalScope = $userDepartmentId > 0;
if ($page === 'dashboard' && !has_privilege('assets.view') && !$dashboardPersonId) {
    $page = 'standby';
}
if ($page === 'welcome') {
    if (empty($_SESSION['first_google_sign_in'])) redirect('index.php');
    unset($_SESSION['first_google_sign_in']);
}
$reportCatalog = [
    'assets' => ['title' => 'Complete asset register', 'description' => 'Full asset identity, status, location, assignment, purchase and warranty data.', 'icon' => '▦', 'privilege' => 'reports.assets'],
    'warranties' => ['title' => 'Warranty expiry', 'description' => 'Expiry dates and remaining warranty time, including upcoming and expired items.', 'icon' => '◷', 'privilege' => 'reports.warranties'],
    'maintenance' => ['title' => 'Maintenance history', 'description' => 'Issue, provider, progress, dates, costs and reporting user.', 'icon' => '⚒', 'privilege' => 'reports.maintenance'],
    'assignments' => ['title' => 'Assignment history', 'description' => 'Previous and new custodians and locations with actor and change date.', 'icon' => '↔', 'privilege' => 'reports.assignments'],
    'stocktakes' => ['title' => 'Stocktake results', 'description' => 'Snapshot, expected and observed location, verification and checker details.', 'icon' => '✓', 'privilege' => 'reports.stocktakes'],
    'department_transfers' => ['title' => 'Department asset transfers', 'description' => 'Track assets sent for repair or assessment, including who sent them, where they went, who received them, and when.', 'icon' => '⇢', 'privilege' => 'reports.department_transfers'],
];

$titles = [
    'dashboard' => 'Dashboard',
    'welcome' => 'Welcome to AssetTrack',
    'standby' => 'Access setup',
    'assets' => 'Assets',
    'asset' => 'Asset details',
    'asset_assignment' => 'Asset assignment request',
    'asset_maintenance_request' => 'Asset maintenance request',
    'asset_purchase_request' => 'Asset purchase request',
    'asset_disposal' => 'Send asset to a department',
    'asset_maintenance_history' => 'Asset maintenance history',
    'asset_request_history' => 'Asset request history',
    'asset_condition_review' => 'Asset condition review',
    'asset_category_request' => 'Correct asset category',
    'asset_form' => 'Asset details',
    'locations' => 'Locations',
    'people' => 'People',
    'users' => 'User accounts',
    'roles' => 'Roles and privileges',
    'settings' => 'Settings',
    'categories' => 'Asset categories',
    'approvals' => 'Approvals',
    'audit' => 'Audit log',
    'stocktakes' => 'Stocktakes',
    'reports' => 'Asset reports',
    'report' => 'Asset report',
    'asset_transfer_note' => 'Department transfer note',
];
$requestedReport = (string) ($_GET['report'] ?? '');
if ($page === 'report' && isset($reportCatalog[$requestedReport])) {
    $titles['report'] = $reportCatalog[$requestedReport]['title'];
}
$pagePrivileges = [
    'assets' => 'assets.view',
    'asset' => 'assets.view',
    'asset_assignment' => 'assets.assignment_request',
    'asset_maintenance_request' => 'assets.maintenance_request',
    'asset_purchase_request' => 'assets.purchase_request',
    'asset_disposal' => 'assets.custodian',
    'asset_maintenance_history' => 'assets.maintenance_view',
    'asset_request_history' => 'assets.request_history',
    'asset_condition_review' => 'assets.bad_request',
    'asset_category_request' => 'assets.category_request',
    'asset_form' => 'assets.manage',
    'users' => 'users.manage',
    'roles' => 'roles.manage',
    'settings' => 'settings.manage',
    'categories' => 'settings.manage',
    'audit' => 'audit.view',
    'stocktakes' => 'assets.stocktake',
    'asset_transfer_note' => 'assets.custodian',
];
if (isset($pagePrivileges[$page])) {
    require_privilege($pagePrivileges[$page]);
}
if ($page === 'report' && isset($reportCatalog[$requestedReport])) {
    require_privilege($reportCatalog[$requestedReport]['privilege']);
}
if ($page === 'reports' && ($_GET['export'] ?? '') !== 'csv') {
    foreach ($reportCatalog as $reportKey => $reportInfo) {
        if (has_privilege($reportInfo['privilege'])) {
            redirect('index.php?page=report&report=' . rawurlencode($reportKey));
        }
    }
    http_response_code(403);
    exit('You do not have permission to view any report.');
}
if (
    $page === 'approvals'
    && !has_privilege('assets.bad_approve')
    && !has_privilege('assets.bad_request')
    && !has_privilege('locations.approve')
    && !has_privilege('locations.manage')
    && !has_privilege('assets.lifecycle_request')
    && !has_privilege('assets.assignment_request')
    && !has_privilege('assets.maintenance_request')
    && !has_privilege('assets.purchase_request')
    && !has_privilege('assets.disposal_request')
    && !has_privilege('assets.lifecycle_approve')
    && !has_privilege('assets.category_request')
    && !has_privilege('assets.category_approve')
    && !has_privilege('departments.request')
    && !has_privilege('departments.approve')
    && !has_privilege('people.approve')
    && !$hasDepartmentApprovalScope
) {
    http_response_code(403);
    exit('You do not have permission to view this page.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        $decisionNoteFields = [
            'review_category_change' => 'decision_note',
            'respond_department_asset_transfer' => 'response_note',
            'respond_asset_handover' => 'response_note',
            'review_lifecycle' => 'decision_note',
            'review_stocktake' => 'decision_note',
            'review_person_email' => 'decision_note',
            'approve_google_signup' => 'decision_note',
            'review_bad_request' => 'decision_note',
            'review_department_request' => 'decision_note',
            'review_location_request' => 'decision_note',
        ];
        if (isset($decisionNoteFields[$action])) {
            $reviewNote = trim((string) ($_POST[$decisionNoteFields[$action]] ?? ''));
            if ($reviewNote === '') {
                throw new InvalidArgumentException('A note is required before you can approve, decline, reject, or return this request.');
            }
            if (strlen($reviewNote) > 1000) {
                throw new InvalidArgumentException('Keep the decision note within 1000 characters.');
            }
        }

        if ($action === 'save_asset') {
            require_privilege('assets.manage');
            $id = (int) ($_POST['id'] ?? 0);
            $tag = trim((string) ($_POST['asset_tag'] ?? ''));
            $prefixId = (int) ($_POST['prefix_id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $serial = trim((string) ($_POST['serial_number'] ?? ''));
            $locationId = (int) ($_POST['location_id'] ?? 0);
            $personId = (int) ($_POST['person_id'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');
            $purchaseDate = trim((string) ($_POST['purchase_date'] ?? ''));
            $supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
            $purchaseOrder = trim((string) ($_POST['purchase_order'] ?? ''));
            $purchaseCostRaw = trim((string) ($_POST['purchase_cost'] ?? ''));
            $warrantyExpiry = trim((string) ($_POST['warranty_expiry'] ?? ''));
            $usefulLifeRaw = trim((string) ($_POST['useful_life_months'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if (($id > 0 && $tag === '') || ($id === 0 && $prefixId < 1) || $name === '' || $categoryId < 1 || $locationId < 1) {
                throw new InvalidArgumentException('Asset name, category, location, and a tag prefix are required.');
            }
            if (!in_array($status, ['In Stock', 'Assigned', 'In Repair', 'Retired'], true)) {
                throw new InvalidArgumentException('Choose a valid asset status.');
            }
            if ($status === 'Assigned' && $personId < 1) {
                throw new InvalidArgumentException('An assigned asset must have a person selected.');
            }
            if ($personId > 0 && $status === 'In Stock') {
                $status = 'Assigned';
            }
            if ($status === 'Retired') {
                $personId = 0;
            }
            if ($purchaseDate !== '') {
                $date = DateTime::createFromFormat('!Y-m-d', $purchaseDate);
                if (!$date || $date->format('Y-m-d') !== $purchaseDate) {
                    throw new InvalidArgumentException('Enter a valid purchase date.');
                }
            }
            if ($warrantyExpiry !== '') {
                $warrantyDate = DateTime::createFromFormat('!Y-m-d', $warrantyExpiry);
                if (!$warrantyDate || $warrantyDate->format('Y-m-d') !== $warrantyExpiry) {
                    throw new InvalidArgumentException('Enter a valid warranty expiry date.');
                }
            }
            if (strlen($supplierName) > 160 || strlen($purchaseOrder) > 120
                || ($purchaseCostRaw !== '' && (!is_numeric($purchaseCostRaw) || (float) $purchaseCostRaw < 0))
                || ($usefulLifeRaw !== '' && (!ctype_digit($usefulLifeRaw) || (int) $usefulLifeRaw < 1 || (int) $usefulLifeRaw > 65535))) {
                throw new InvalidArgumentException('Check supplier, purchase cost, purchase order, or useful life values.');
            }
            $currentAsset = null;
            if ($id > 0) {
                $currentStmt = $pdo->prepare('SELECT id, asset_tag, category, location_id, person_id FROM assets WHERE id = :id');
                $currentStmt->execute(['id' => $id]);
                $currentAsset = $currentStmt->fetch();
                if (!$currentAsset) {
                    throw new InvalidArgumentException('That asset could not be found.');
                }
                $tag = $currentAsset['asset_tag'];
            }
            if ($id === 0) {
                $requiredValues = [
                    'serial_number' => $serial,
                    'person_id' => $personId > 0 ? (string) $personId : '',
                    'purchase_date' => $purchaseDate,
                    'supplier_name' => $supplierName,
                    'purchase_order' => $purchaseOrder,
                    'purchase_cost' => $purchaseCostRaw,
                    'warranty_expiry' => $warrantyExpiry,
                    'useful_life_months' => $usefulLifeRaw,
                    'notes' => $notes,
                ];
                $fieldLabels = asset_optional_field_labels();
                foreach (asset_required_field_keys() as $requiredField) {
                    if (trim((string) ($requiredValues[$requiredField] ?? '')) === '') {
                        throw new InvalidArgumentException($fieldLabels[$requiredField] . ' is required by the current asset settings.');
                    }
                }
            }
            $categoryStmt = $pdo->prepare('SELECT name, is_active FROM asset_categories WHERE id=:id');
            $categoryStmt->execute(['id' => $categoryId]);
            $categoryRecord = $categoryStmt->fetch();
            if (!$categoryRecord || (!(int) $categoryRecord['is_active'] && ($currentAsset['category'] ?? null) !== $categoryRecord['name'])) {
                throw new InvalidArgumentException('Choose an active asset category.');
            }
            $category = $categoryRecord['name'];
            $checkLocation = $pdo->prepare('SELECT id, is_active FROM locations WHERE id = :id');
            $checkLocation->execute(['id' => $locationId]);
            $location = $checkLocation->fetch();
            if (!$location || (!(int) $location['is_active'] && (int) ($currentAsset['location_id'] ?? 0) !== $locationId)) {
                throw new InvalidArgumentException('Choose an active location.');
            }
            if ($personId > 0) {
                $checkPerson = $pdo->prepare('SELECT id, is_active FROM people WHERE id = :id');
                $checkPerson->execute(['id' => $personId]);
                $person = $checkPerson->fetch();
                if (!$person || (!(int) $person['is_active'] && (int) ($currentAsset['person_id'] ?? 0) !== $personId)) {
                    throw new InvalidArgumentException('Choose a valid person.');
                }
            }

            $values = [
                'asset_tag' => $id > 0 ? $tag : '',
                'name' => $name,
                'category' => $category,
                'serial_number' => $serial !== '' ? $serial : null,
                'location_id' => $locationId,
                'person_id' => $personId > 0 ? $personId : null,
                'status' => $status,
                'purchase_date' => $purchaseDate !== '' ? $purchaseDate : null,
                'supplier_name' => $supplierName !== '' ? $supplierName : null,
                'purchase_order' => $purchaseOrder !== '' ? $purchaseOrder : null,
                'purchase_cost' => $purchaseCostRaw !== '' ? number_format((float) $purchaseCostRaw, 2, '.', '') : null,
                'warranty_expiry' => $warrantyExpiry !== '' ? $warrantyExpiry : null,
                'useful_life_months' => $usefulLifeRaw !== '' ? (int) $usefulLifeRaw : null,
                'notes' => $notes !== '' ? $notes : null,
            ];
            $pdo->beginTransaction();
            if ($id > 0) {
                $find = $pdo->prepare('SELECT * FROM assets WHERE id = :id FOR UPDATE');
                $find->execute(['id' => $id]);
                $before = $find->fetch();
                if (!$before) {
                    throw new InvalidArgumentException('That asset could not be found.');
                }
                if ((int) $before['location_id'] !== $locationId || (int) ($before['person_id'] ?? 0) !== $personId) {
                    throw new InvalidArgumentException('Assignment and location changes need independent approval. Submit a lifecycle request from the asset details page.');
                }
                foreach (['supplier_name', 'purchase_order', 'purchase_cost', 'warranty_expiry', 'useful_life_months'] as $purchaseField) {
                    if ((string) ($before[$purchaseField] ?? '') !== (string) ($values[$purchaseField] ?? '')) {
                        throw new InvalidArgumentException('Purchase and warranty changes need independent approval. Submit a purchase request from the asset details page.');
                    }
                }
                $stmt = $pdo->prepare(
                    'UPDATE assets SET asset_tag=:asset_tag, name=:name, category=:category,
                     serial_number=:serial_number, location_id=:location_id, person_id=:person_id,
                     status=:status, purchase_date=:purchase_date, supplier_name=:supplier_name,
                     purchase_order=:purchase_order, purchase_cost=:purchase_cost, warranty_expiry=:warranty_expiry,
                     useful_life_months=:useful_life_months, notes=:notes WHERE id=:id'
                );
                $stmt->execute($values + ['id' => $id]);
                $changedLocation = (int) $before['location_id'] !== $locationId;
                $changedPerson = (int) ($before['person_id'] ?? 0) !== $personId;
                $event = ($changedLocation || $changedPerson) ? 'asset.moved_or_assigned' : 'asset.updated';
                $summary = ($changedLocation || $changedPerson)
                    ? 'Updated asset assignment or location: ' . $tag
                    : 'Updated asset: ' . $tag;
                audit($pdo, 'asset', $id, $event, $summary, ['before' => $before, 'after' => $values]);
                $pdo->commit();
                flash('success', 'Asset changes saved.');
                redirect('index.php?page=asset&id=' . $id);
            }
            $prefixStmt = $pdo->prepare(
                'SELECT id, prefix, next_number, number_padding FROM asset_tag_prefixes
                 WHERE id = :id AND is_active = 1 FOR UPDATE'
            );
            $prefixStmt->execute(['id' => $prefixId]);
            $prefix = $prefixStmt->fetch();
            if (!$prefix) {
                throw new InvalidArgumentException('Choose an active asset tag prefix.');
            }
            if ((int) $prefix['next_number'] >= 4294967295) {
                throw new InvalidArgumentException('This prefix has reached the maximum sequence number.');
            }
            $tag = $prefix['prefix'] . str_pad((string) $prefix['next_number'], (int) $prefix['number_padding'], '0', STR_PAD_LEFT);
            if (strlen($tag) > 80) {
                throw new InvalidArgumentException('The generated asset tag is too long. Adjust the prefix or number padding in Settings.');
            }
            $values['asset_tag'] = $tag;
            $advance = $pdo->prepare('UPDATE asset_tag_prefixes SET next_number = next_number + 1 WHERE id = :id');
            $advance->execute(['id' => $prefixId]);
            $stmt = $pdo->prepare(
                'INSERT INTO assets (asset_tag, name, category, serial_number, location_id, person_id, status, purchase_date,
                 supplier_name, purchase_order, purchase_cost, warranty_expiry, useful_life_months, notes)
                 VALUES (:asset_tag, :name, :category, :serial_number, :location_id, :person_id, :status, :purchase_date,
                 :supplier_name, :purchase_order, :purchase_cost, :warranty_expiry, :useful_life_months, :notes)'
            );
            $stmt->execute($values);
            $id = (int) $pdo->lastInsertId();
            if ($personId > 0) {
                $assignment = $pdo->prepare(
                    'INSERT INTO asset_assignment_history (asset_id, new_person_id, new_location_id, changed_by, notes)
                     VALUES (:asset_id, :new_person_id, :new_location_id, :changed_by, :notes)'
                );
                $assignment->execute(['asset_id' => $id, 'new_person_id' => $personId, 'new_location_id' => $locationId, 'changed_by' => current_user()['id'], 'notes' => 'Initial assignment.']);
            }
            audit($pdo, 'asset', $id, 'asset.created', 'Created asset: ' . $tag, ['prefix_id' => $prefixId, 'after' => $values]);
            $pdo->commit();
            flash('success', 'Asset added to the register.');
            redirect('index.php?page=asset&id=' . $id);
        }

        if ($action === 'request_category_change') {
            require_privilege('assets.category_request');
            $assetId = (int) ($_POST['asset_id'] ?? 0);
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $assetStmt = $pdo->prepare('SELECT id, asset_tag, category FROM assets WHERE id=:id');
            $assetStmt->execute(['id' => $assetId]);
            $assetRow = $assetStmt->fetch();
            $categoryStmt = $pdo->prepare('SELECT name FROM asset_categories WHERE id=:id AND is_active=1');
            $categoryStmt->execute(['id' => $categoryId]);
            $newCategory = $categoryStmt->fetchColumn();
            if (!$assetRow || !$newCategory || $reason === '' || strlen($reason) > 1000) {
                throw new InvalidArgumentException('Choose an active category and provide a reason up to 1000 characters.');
            }
            if ($newCategory === $assetRow['category']) {
                throw new InvalidArgumentException('Choose a category different from the asset’s current category.');
            }
            $pending = $pdo->prepare('SELECT id FROM asset_category_change_requests WHERE asset_id=:asset_id AND status="Pending" LIMIT 1');
            $pending->execute(['asset_id' => $assetId]);
            if ($pending->fetch()) {
                throw new InvalidArgumentException('A category correction is already awaiting approval for this asset.');
            }
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO asset_category_change_requests (asset_id, old_category, new_category, reason, requested_by) VALUES (:asset_id, :old_category, :new_category, :reason, :requested_by)');
            $insert->execute(['asset_id' => $assetId, 'old_category' => $assetRow['category'], 'new_category' => $newCategory, 'reason' => $reason, 'requested_by' => current_user()['id']]);
            $requestId = (int) $pdo->lastInsertId();
            audit($pdo, 'asset_category_request', $requestId, 'asset.category_change.requested', 'Requested category correction for ' . $assetRow['asset_tag'], ['asset_id' => $assetId, 'asset_tag' => $assetRow['asset_tag'], 'old_category' => $assetRow['category'], 'new_category' => $newCategory, 'reason' => $reason]);
            $pdo->commit();
            flash('success', 'Category correction submitted for approval. The asset category will change after approval.');
            redirect('index.php?page=asset_category_request&id=' . $assetId);
        }

        if ($action === 'review_category_change') {
            require_privilege('assets.category_approve');
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['decision_note'] ?? ''));
            if ($requestId < 1 || !in_array($decision, ['Approved', 'Rejected'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose a decision and keep the decision note within 1000 characters.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT r.*, a.asset_tag, a.category AS current_category FROM asset_category_change_requests r JOIN assets a ON a.id=r.asset_id WHERE r.id=:id FOR UPDATE');
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request || $request['status'] !== 'Pending') {
                throw new InvalidArgumentException('This category request is no longer pending.');
            }
            if ((int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()) {
                throw new InvalidArgumentException('You cannot approve a category correction you submitted.');
            }
            if ($decision === 'Approved') {
                if ($request['current_category'] !== $request['old_category']) {
                    throw new InvalidArgumentException('The asset category changed after this request was submitted. Reject this outdated request and submit a new correction.');
                }
                $validCategory = $pdo->prepare('SELECT id FROM asset_categories WHERE name=:name AND is_active=1');
                $validCategory->execute(['name' => $request['new_category']]);
                if (!$validCategory->fetch()) {
                    throw new InvalidArgumentException('The proposed category is no longer active. Reject the request and choose an active category.');
                }
                $updateAsset = $pdo->prepare('UPDATE assets SET category=:category WHERE id=:id AND category=:old_category');
                $updateAsset->execute(['category' => $request['new_category'], 'id' => $request['asset_id'], 'old_category' => $request['old_category']]);
                if ($updateAsset->rowCount() !== 1) {
                    throw new InvalidArgumentException('The asset category changed before approval. Review the current asset record and reject this outdated request.');
                }
                audit($pdo, 'asset', (int) $request['asset_id'], 'asset.category_changed', 'Approved category correction for ' . $request['asset_tag'], ['before' => $request['old_category'], 'after' => $request['new_category'], 'request_id' => $requestId, 'requested_by' => $request['requested_by'], 'approved_by' => current_user()['id'], 'reason' => $request['reason'], 'review_note' => $note]);
            }
            $updateRequest = $pdo->prepare('UPDATE asset_category_change_requests SET status=:status, reviewed_by=:reviewed_by, decision_note=:decision_note, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id');
            $updateRequest->execute(['status' => $decision, 'reviewed_by' => current_user()['id'], 'decision_note' => $note ?: null, 'id' => $requestId]);
            audit($pdo, 'asset_category_request', $requestId, 'asset.category_change.' . strtolower($decision), $decision . ' category correction for ' . $request['asset_tag'], ['asset_id' => $request['asset_id'], 'old_category' => $request['old_category'], 'new_category' => $request['new_category'], 'reason' => $request['reason'], 'decision_note' => $note]);
            $pdo->commit();
            flash('success', 'Category correction ' . strtolower($decision) . '.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'request_lifecycle') {
            $type = (string) ($_POST['request_type'] ?? '');
            $requestPrivilege = [
                'Assignment' => 'assets.assignment_request',
                'Maintenance' => 'assets.maintenance_request',
                'MaintenanceComplete' => 'assets.maintenance_request',
                'Purchase' => 'assets.purchase_request',
            ][$type] ?? null;
            if ($requestPrivilege === null) {
                throw new InvalidArgumentException('Choose a valid request type.');
            }
            require_privilege($requestPrivilege);
            $assetId = (int) ($_POST['asset_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $assetStmt = $pdo->prepare('SELECT id, asset_tag, status, person_id FROM assets WHERE id=:id');
            $assetStmt->execute(['id' => $assetId]);
            $assetRow = $assetStmt->fetch();
            if (!$assetRow || !in_array($type, ['Assignment', 'Maintenance', 'MaintenanceComplete', 'Purchase'], true) || $reason === '' || strlen($reason) > 2000) {
                throw new InvalidArgumentException('Choose a valid request type and provide a reason.');
            }
            $payload = [];
            if ($type === 'Assignment') {
                $payload = ['location_id' => (int) ($_POST['location_id'] ?? 0), 'person_id' => (int) ($_POST['person_id'] ?? 0)];
                if ($payload['location_id'] < 1) {
                    throw new InvalidArgumentException('Choose the requested location.');
                }
                $check = $pdo->prepare('SELECT id FROM locations WHERE id=:id AND is_active=1');
                $check->execute(['id' => $payload['location_id']]);
                if (!$check->fetch()) {
                    throw new InvalidArgumentException('Choose an active location.');
                }
                if ($payload['person_id'] > 0) {
                    $check = $pdo->prepare('SELECT id FROM people WHERE id=:id AND is_active=1');
                    $check->execute(['id' => $payload['person_id']]);
                    if (!$check->fetch()) {
                        throw new InvalidArgumentException('Choose an active assignee.');
                    }
                }
            } elseif ($type === 'Maintenance') {
                $payload = ['issue' => trim((string) ($_POST['issue'] ?? '')), 'vendor' => trim((string) ($_POST['vendor'] ?? ''))];
                if ($payload['issue'] === '' || strlen($payload['issue']) > 2000 || strlen($payload['vendor']) > 160) {
                    throw new InvalidArgumentException('Describe the issue and keep vendor details within 160 characters.');
                }
            } elseif ($type === 'MaintenanceComplete') {
                $maintenanceId = (int) ($_POST['maintenance_id'] ?? 0);
                $cost = trim((string) ($_POST['maintenance_cost'] ?? ''));
                $maintenanceCheck = $pdo->prepare('SELECT id FROM maintenance_records WHERE id=:id AND asset_id=:asset_id AND status IN ("Open", "In Progress")');
                $maintenanceCheck->execute(['id' => $maintenanceId, 'asset_id' => $assetId]);
                if (!$maintenanceCheck->fetch() || ($cost !== '' && (!is_numeric($cost) || (float) $cost < 0))) {
                    throw new InvalidArgumentException('Choose an open maintenance record and enter a valid cost.');
                }
                $payload = ['maintenance_id' => $maintenanceId, 'cost' => $cost !== '' ? number_format((float) $cost, 2, '.', '') : null, 'completion_notes' => trim((string) ($_POST['completion_notes'] ?? ''))];
            } elseif ($type === 'Purchase') {
                $cost = trim((string) ($_POST['purchase_cost'] ?? ''));
                $warranty = trim((string) ($_POST['warranty_expiry'] ?? ''));
                $life = trim((string) ($_POST['useful_life_months'] ?? ''));
                if ($cost !== '' && (!is_numeric($cost) || (float) $cost < 0)) {
                    throw new InvalidArgumentException('Enter a valid non-negative purchase cost.');
                }
                if ($warranty !== '' && (!DateTime::createFromFormat('!Y-m-d', $warranty) || DateTime::createFromFormat('!Y-m-d', $warranty)->format('Y-m-d') !== $warranty)) {
                    throw new InvalidArgumentException('Enter a valid warranty expiry date.');
                }
                if ($life !== '' && (!ctype_digit($life) || (int) $life > 65535)) {
                    throw new InvalidArgumentException('Useful life must be a positive number of months.');
                }
                $payload = [
                    'supplier_name' => trim((string) ($_POST['supplier_name'] ?? '')) ?: null,
                    'purchase_order' => trim((string) ($_POST['purchase_order'] ?? '')) ?: null,
                    'purchase_cost' => $cost !== '' ? number_format((float) $cost, 2, '.', '') : null,
                    'purchase_date' => trim((string) ($_POST['purchase_date'] ?? '')) ?: null,
                    'warranty_expiry' => $warranty ?: null,
                    'useful_life_months' => $life !== '' ? (int) $life : null,
                ];
                if (strlen((string) $payload['supplier_name']) > 160 || strlen((string) $payload['purchase_order']) > 120) {
                    throw new InvalidArgumentException('Supplier or purchase order value is too long.');
                }
            }
            $pending = $pdo->prepare('SELECT id FROM asset_lifecycle_requests WHERE asset_id=:asset_id AND request_type=:request_type AND status="Pending" LIMIT 1');
            $pending->execute(['asset_id' => $assetId, 'request_type' => $type]);
            if ($pending->fetch()) {
                throw new InvalidArgumentException('A request of this type is already pending for this asset.');
            }
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO asset_lifecycle_requests (asset_id, request_type, payload_json, reason, requested_by) VALUES (:asset_id, :request_type, :payload_json, :reason, :requested_by)');
            $insert->execute(['asset_id' => $assetId, 'request_type' => $type, 'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'reason' => $reason, 'requested_by' => current_user()['id']]);
            $requestId = (int) $pdo->lastInsertId();
            audit($pdo, 'asset_lifecycle_request', $requestId, 'lifecycle.requested', 'Requested ' . strtolower($type) . ' change for ' . $assetRow['asset_tag'], ['asset_id' => $assetId, 'request_type' => $type, 'payload' => $payload, 'reason' => $reason]);
            $pdo->commit();
            flash('success', 'Request submitted for independent approval.');
            $requestPage = [
                'Assignment' => 'asset_assignment',
                'Maintenance' => 'asset_maintenance_request',
                'MaintenanceComplete' => 'asset_maintenance_history',
                'Purchase' => 'asset_purchase_request',
            ][$type] ?? 'asset';
            if (($_POST['return_page'] ?? '') === 'dashboard') redirect('index.php');
            redirect('index.php?page=' . $requestPage . '&id=' . $assetId);
        }

        if ($action === 'create_department_asset_transfer') {
            require_privilege('assets.custodian');
            $assetId = (int) ($_POST['asset_id'] ?? 0);
            $departmentId = (int) ($_POST['department_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $personStmt = $pdo->prepare('SELECT id FROM people WHERE user_id=:user_id AND is_active=1 LIMIT 1');
            $personStmt->execute(['user_id' => current_user()['id']]);
            $fromPersonId = (int) ($personStmt->fetchColumn() ?: 0);
            if (!$fromPersonId || $assetId < 1 || $departmentId < 1 || $reason === '' || strlen($reason) > 2000) {
                throw new InvalidArgumentException('Choose a destination department and explain why the asset is being sent.');
            }
            $pdo->beginTransaction();
            $assetStmt = $pdo->prepare('SELECT id, asset_tag, name, person_id, location_id, status FROM assets WHERE id=:id FOR UPDATE');
            $assetStmt->execute(['id' => $assetId]);
            $asset = $assetStmt->fetch();
            if (!$asset || (int) $asset['person_id'] !== $fromPersonId || in_array($asset['status'], ['Retired', 'Bad'], true)) {
                throw new InvalidArgumentException('You can only send an active asset currently assigned to you.');
            }
            $destinationStmt = $pdo->prepare('SELECT id, name FROM departments WHERE id=:id AND is_active=1 AND can_receive_retirement_requests=1');
            $destinationStmt->execute(['id' => $departmentId]);
            $destination = $destinationStmt->fetch();
            if (!$destination) throw new InvalidArgumentException('Choose an active department enabled to receive assets.');
            $pendingStmt = $pdo->prepare('SELECT id FROM department_asset_transfers WHERE asset_id=:asset_id AND status="Pending" LIMIT 1');
            $pendingStmt->execute(['asset_id' => $assetId]);
            if ($pendingStmt->fetch()) throw new InvalidArgumentException('This asset already has a department transfer awaiting receipt.');
            $pendingHandover = $pdo->prepare('SELECT id FROM asset_handover_requests WHERE asset_id=:asset_id AND status="Pending" LIMIT 1');
            $pendingHandover->execute(['asset_id' => $assetId]);
            if ($pendingHandover->fetch()) throw new InvalidArgumentException('This asset has a colleague handover waiting for a response. Resolve it before sending the asset to a department.');
            $insert = $pdo->prepare('INSERT INTO department_asset_transfers (asset_id, from_person_id, destination_department_id, requested_by, source_location_id, reason, asset_status_at_initiation) VALUES (:asset_id, :person_id, :department_id, :user_id, :source_location_id, :reason, :asset_status)');
            $insert->execute(['asset_id' => $assetId, 'person_id' => $fromPersonId, 'department_id' => $departmentId, 'user_id' => current_user()['id'], 'source_location_id' => $asset['location_id'], 'reason' => $reason, 'asset_status' => $asset['status']]);
            $transferId = (int) $pdo->lastInsertId();
            audit($pdo, 'department_asset_transfer', $transferId, 'asset.department_transfer.initiated', 'Sent ' . $asset['asset_tag'] . ' to ' . $destination['name'] . ' for assessment', ['asset_id' => $assetId, 'asset_tag' => $asset['asset_tag'], 'asset_name' => $asset['name'], 'sent_by_person_id' => $fromPersonId, 'destination_department_id' => $departmentId, 'initiated_by' => current_user()['id'], 'asset_status_at_initiation' => $asset['status'], 'reason' => $reason]);
            $pdo->commit();
            flash('success', 'Transfer note #' . $transferId . ' was sent to ' . $destination['name'] . ' for receipt.');
            if (($_POST['return_page'] ?? '') === 'asset_disposal') redirect('index.php?page=asset_disposal&id=' . $assetId);
            redirect('index.php');
        }

        if ($action === 'respond_department_asset_transfer') {
            $transferId = (int) ($_POST['transfer_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['response_note'] ?? ''));
            if ($transferId < 1 || !in_array($decision, ['Accepted', 'Declined'], true) || strlen($note) > 1000) throw new InvalidArgumentException('Choose whether to accept or decline receipt and keep the note within 1000 characters.');
            $pdo->beginTransaction();
            $transferStmt = $pdo->prepare('SELECT t.*, a.asset_tag, a.name AS asset_name, a.person_id AS current_person_id, a.location_id AS current_location_id, a.status AS current_asset_status, p.name AS sender_name, d.name AS destination_name, d.location_id AS destination_location_id, d.can_receive_retirement_requests FROM department_asset_transfers t JOIN assets a ON a.id=t.asset_id JOIN people p ON p.id=t.from_person_id JOIN departments d ON d.id=t.destination_department_id WHERE t.id=:id FOR UPDATE');
            $transferStmt->execute(['id' => $transferId]);
            $transfer = $transferStmt->fetch();
            $membershipStmt = $pdo->prepare('SELECT 1 FROM people p JOIN departments d ON d.id=p.department_id WHERE p.user_id=:user_id AND p.is_active=1 AND d.id=:department_id AND d.is_active=1 LIMIT 1');
            $membershipStmt->execute(['user_id' => current_user()['id'], 'department_id' => (int) ($transfer['destination_department_id'] ?? 0)]);
            if (!$transfer || $transfer['status'] !== 'Pending' || !$membershipStmt->fetchColumn()) throw new InvalidArgumentException('This transfer is not pending for your department.');
            if ($decision === 'Accepted') {
                if ((int) $transfer['current_person_id'] !== (int) $transfer['from_person_id'] || in_array($transfer['current_asset_status'], ['Retired', 'Bad'], true)) throw new InvalidArgumentException('The asset assignment or status changed, so this transfer cannot be received.');
                $newLocationId = (int) ($transfer['destination_location_id'] ?? 0) ?: (int) $transfer['current_location_id'];
                $pdo->prepare('UPDATE assets SET location_id=:location_id, person_id=NULL, status="In Repair" WHERE id=:id')->execute(['location_id' => $newLocationId, 'id' => $transfer['asset_id']]);
                $pdo->prepare('INSERT INTO asset_assignment_history (asset_id, old_person_id, new_person_id, old_location_id, new_location_id, changed_by, notes) VALUES (:asset_id, :old_person_id, NULL, :old_location_id, :new_location_id, :changed_by, :notes)')->execute(['asset_id' => $transfer['asset_id'], 'old_person_id' => $transfer['from_person_id'], 'old_location_id' => $transfer['current_location_id'], 'new_location_id' => $newLocationId, 'changed_by' => current_user()['id'], 'notes' => 'Received by ' . $transfer['destination_name'] . ' under transfer note #' . $transferId . ': ' . $transfer['reason']]);
            }
            $pdo->prepare('UPDATE department_asset_transfers SET status=:status, responded_by=:received_by, response_note=:response_note, responded_at=CURRENT_TIMESTAMP, received_at=IF(:accepted=1,CURRENT_TIMESTAMP,NULL) WHERE id=:id AND status="Pending"')->execute(['status' => $decision, 'received_by' => current_user()['id'], 'response_note' => $note ?: null, 'accepted' => $decision === 'Accepted' ? 1 : 0, 'id' => $transferId]);
            audit($pdo, 'department_asset_transfer', $transferId, 'asset.department_transfer.' . strtolower($decision), ($decision === 'Accepted' ? 'Received ' : 'Declined receipt of ') . $transfer['asset_tag'] . ' at ' . $transfer['destination_name'], ['asset_id' => $transfer['asset_id'], 'asset_tag' => $transfer['asset_tag'], 'destination_department_id' => $transfer['destination_department_id'], 'received_by' => current_user()['id'], 'received_at' => $decision === 'Accepted' ? date(DATE_ATOM) : null, 'decision' => $decision, 'asset_status_after_receipt' => $decision === 'Accepted' ? 'In Repair' : $transfer['current_asset_status'], 'response_note' => $note]);
            $pdo->commit();
            flash('success', $decision === 'Accepted' ? 'Receipt confirmed. The asset is now marked In Repair at the receiving department.' : 'Transfer declined. The asset remains assigned to the sender.');
            redirect('index.php');
        }

        if ($action === 'recall_department_asset_transfer') {
            require_privilege('assets.custodian');
            $transferId = (int) ($_POST['transfer_id'] ?? 0);
            $assetId = (int) ($_POST['asset_id'] ?? 0);
            $recallNote = trim((string) ($_POST['recall_note'] ?? ''));
            $personStmt = $pdo->prepare('SELECT id FROM people WHERE user_id=:user_id AND is_active=1 LIMIT 1');
            $personStmt->execute(['user_id' => current_user()['id']]);
            $personId = (int) ($personStmt->fetchColumn() ?: 0);
            if ($transferId < 1 || $assetId < 1 || !$personId || strlen($recallNote) < 3 || strlen($recallNote) > 1000) throw new InvalidArgumentException('Enter a recall reason between 3 and 1000 characters.');
            $pdo->beginTransaction();
            $transferStmt = $pdo->prepare('SELECT t.*, a.asset_tag, a.person_id AS current_person_id FROM department_asset_transfers t JOIN assets a ON a.id=t.asset_id WHERE t.id=:id AND t.asset_id=:asset_id FOR UPDATE');
            $transferStmt->execute(['id' => $transferId, 'asset_id' => $assetId]);
            $transfer = $transferStmt->fetch();
            if (!$transfer || $transfer['status'] !== 'Pending' || (int) $transfer['requested_by'] !== (int) current_user()['id'] || (int) $transfer['from_person_id'] !== $personId || (int) $transfer['current_person_id'] !== $personId) throw new InvalidArgumentException('This transfer can only be recalled by its sender while it is still awaiting department receipt.');
            $cancel = $pdo->prepare('UPDATE department_asset_transfers SET status="Cancelled", responded_by=:cancelled_by, response_note=:recall_note, responded_at=CURRENT_TIMESTAMP, received_at=NULL WHERE id=:id AND status="Pending"');
            $cancel->execute(['cancelled_by' => current_user()['id'], 'recall_note' => $recallNote, 'id' => $transferId]);
            if ($cancel->rowCount() !== 1) throw new InvalidArgumentException('The receiving department has already responded, so this transfer can no longer be recalled.');
            audit($pdo, 'department_asset_transfer', $transferId, 'asset.department_transfer.cancelled', 'Recalled transfer of ' . $transfer['asset_tag'], ['asset_id' => $assetId, 'transfer_id' => $transferId, 'recalled_by' => current_user()['id'], 'sender_person_id' => $personId, 'reason' => $recallNote]);
            $pdo->commit();
            flash('success', 'Transfer recalled. The asset remains assigned to you.');
            if (($_POST['return_page'] ?? '') === 'asset_disposal') redirect('index.php?page=asset_disposal&id=' . $assetId);
            redirect('index.php');
        }

        if ($action === 'create_asset_handover') {
            require_privilege('assets.custodian');
            $assetId = (int) ($_POST['asset_id'] ?? 0);
            $toPersonId = (int) ($_POST['to_person_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $fromPersonStmt = $pdo->prepare('SELECT id FROM people WHERE user_id=:user_id AND is_active=1 LIMIT 1');
            $fromPersonStmt->execute(['user_id' => current_user()['id']]);
            $fromPersonId = (int) ($fromPersonStmt->fetchColumn() ?: 0);
            if (!$fromPersonId) throw new InvalidArgumentException('Link your user account to a People record before requesting an asset handover.');
            if ($assetId < 1 || $toPersonId < 1 || $toPersonId === $fromPersonId || $reason === '' || strlen($reason) > 1000) {
                throw new InvalidArgumentException('Choose another linked person and provide a reason up to 1000 characters.');
            }
            $pdo->beginTransaction();
            $assetStmt = $pdo->prepare('SELECT id, asset_tag, person_id, status FROM assets WHERE id=:id FOR UPDATE');
            $assetStmt->execute(['id' => $assetId]);
            $asset = $assetStmt->fetch();
            if (!$asset || (int) $asset['person_id'] !== $fromPersonId || in_array($asset['status'], ['Retired', 'Bad'], true)) {
                throw new InvalidArgumentException('You can only hand over an active asset assigned to you.');
            }
            $recipientStmt = $pdo->prepare('SELECT p.id, p.name FROM people p JOIN users u ON u.id=p.user_id JOIN people sender ON sender.id=:sender_person_id WHERE p.id=:id AND p.is_active=1 AND u.is_active=1 AND p.department_id IS NOT NULL AND p.department_id=sender.department_id');
            $recipientStmt->execute(['id' => $toPersonId, 'sender_person_id' => $fromPersonId]);
            $recipient = $recipientStmt->fetch();
            if (!$recipient) throw new InvalidArgumentException('The recipient needs an active user account linked in Settings before they can accept a handover.');
            $pendingStmt = $pdo->prepare('SELECT id FROM asset_handover_requests WHERE asset_id=:asset_id AND status="Pending" LIMIT 1');
            $pendingStmt->execute(['asset_id' => $assetId]);
            if ($pendingStmt->fetch()) throw new InvalidArgumentException('This asset already has a handover waiting for a response.');
            $pendingTransfer = $pdo->prepare('SELECT id FROM department_asset_transfers WHERE asset_id=:asset_id AND status="Pending" LIMIT 1');
            $pendingTransfer->execute(['asset_id' => $assetId]);
            if ($pendingTransfer->fetch()) throw new InvalidArgumentException('This asset is already on its way to a department. Resolve that transfer before handing it over to a colleague.');
            $insert = $pdo->prepare('INSERT INTO asset_handover_requests (asset_id, from_person_id, to_person_id, requested_by, reason) VALUES (:asset_id, :from_person_id, :to_person_id, :requested_by, :reason)');
            $insert->execute(['asset_id' => $assetId, 'from_person_id' => $fromPersonId, 'to_person_id' => $toPersonId, 'requested_by' => current_user()['id'], 'reason' => $reason]);
            $requestId = (int) $pdo->lastInsertId();
            audit($pdo, 'asset_handover_request', $requestId, 'asset.handover.requested', 'Requested handover of ' . $asset['asset_tag'] . ' to ' . $recipient['name'], ['asset_id' => $assetId, 'asset_tag' => $asset['asset_tag'], 'from_person_id' => $fromPersonId, 'to_person_id' => $toPersonId, 'requested_by' => current_user()['id'], 'reason' => $reason]);
            $pdo->commit();
            flash('success', 'Handover request sent to ' . $recipient['name'] . ' for acceptance.');
            redirect('index.php');
        }

        if ($action === 'respond_asset_handover') {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['response_note'] ?? ''));
            $recipientStmt = $pdo->prepare('SELECT id FROM people WHERE user_id=:user_id AND is_active=1 LIMIT 1');
            $recipientStmt->execute(['user_id' => current_user()['id']]);
            $recipientPersonId = (int) ($recipientStmt->fetchColumn() ?: 0);
            if ($requestId < 1 || !$recipientPersonId || !in_array($decision, ['Accepted', 'Declined'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose a valid handover response.');
            }
            $pdo->beginTransaction();
            $requestStmt = $pdo->prepare('SELECT h.*, a.asset_tag, a.person_id AS current_person_id, a.location_id, a.status AS asset_status, oldp.name AS from_name, newp.name AS to_name, recipientloc.id AS recipient_location_id FROM asset_handover_requests h JOIN assets a ON a.id=h.asset_id JOIN people oldp ON oldp.id=h.from_person_id JOIN people newp ON newp.id=h.to_person_id LEFT JOIN departments recipientdept ON recipientdept.id=newp.department_id LEFT JOIN locations recipientloc ON recipientloc.id=recipientdept.location_id AND recipientloc.is_active=1 WHERE h.id=:id FOR UPDATE');
            $requestStmt->execute(['id' => $requestId]);
            $request = $requestStmt->fetch();
            if (!$request || $request['status'] !== 'Pending' || (int) $request['to_person_id'] !== $recipientPersonId) {
                throw new InvalidArgumentException('This handover is no longer pending for your account.');
            }
            if ($decision === 'Accepted') {
                if ((int) $request['current_person_id'] !== (int) $request['from_person_id'] || in_array($request['asset_status'], ['Retired', 'Bad'], true)) {
                    throw new InvalidArgumentException('The asset assignment has changed, so this handover can no longer be accepted.');
                }
                $newLocationId = (int) ($request['recipient_location_id'] ?? 0) ?: (int) $request['location_id'];
                $updateAsset = $pdo->prepare('UPDATE assets SET person_id=:person_id, location_id=:location_id, status="Assigned" WHERE id=:id');
                $updateAsset->execute(['person_id' => $recipientPersonId, 'location_id' => $newLocationId, 'id' => $request['asset_id']]);
                $history = $pdo->prepare('INSERT INTO asset_assignment_history (asset_id, old_person_id, new_person_id, old_location_id, new_location_id, changed_by, notes) VALUES (:asset_id, :old_person_id, :new_person_id, :old_location_id, :new_location_id, :changed_by, :notes)');
                $history->execute(['asset_id' => $request['asset_id'], 'old_person_id' => $request['from_person_id'], 'new_person_id' => $recipientPersonId, 'old_location_id' => $request['location_id'], 'new_location_id' => $newLocationId, 'changed_by' => current_user()['id'], 'notes' => 'Accepted handover request #' . $requestId . ': ' . $request['reason']]);
                audit($pdo, 'asset', (int) $request['asset_id'], 'asset.handover.accepted', 'Handover accepted for ' . $request['asset_tag'], ['request_id' => $requestId, 'from_person' => $request['from_name'], 'to_person' => $request['to_name'], 'previous_location_id' => $request['location_id'], 'new_location_id' => $newLocationId, 'accepted_by' => current_user()['id'], 'reason' => $request['reason']]);
            }
            $updateRequest = $pdo->prepare('UPDATE asset_handover_requests SET status=:status, responded_by=:responded_by, response_note=:response_note, responded_at=CURRENT_TIMESTAMP WHERE id=:id');
            $updateRequest->execute(['status' => $decision, 'responded_by' => current_user()['id'], 'response_note' => $note ?: null, 'id' => $requestId]);
            audit($pdo, 'asset_handover_request', $requestId, 'asset.handover.' . strtolower($decision), $decision . ' handover for ' . $request['asset_tag'], ['asset_id' => $request['asset_id'], 'from_person' => $request['from_name'], 'to_person' => $request['to_name'], 'responded_by' => current_user()['id'], 'response_note' => $note]);
            $pdo->commit();
            flash('success', $decision === 'Accepted' ? 'Handover accepted. The asset is now assigned to you.' : 'Handover declined.');
            redirect('index.php');
        }

        if ($action === 'review_lifecycle') {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['decision_note'] ?? ''));
            if ($requestId < 1 || !in_array($decision, ['Approved', 'Rejected'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose a decision and keep the note within 1000 characters.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT lr.*, a.asset_tag, a.person_id, a.location_id, a.status AS asset_status FROM asset_lifecycle_requests lr JOIN assets a ON a.id=lr.asset_id WHERE lr.id=:id AND lr.request_type<>"Disposal" FOR UPDATE');
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request || $request['status'] !== 'Pending') {
                throw new InvalidArgumentException('This request is no longer pending.');
            }
            if ((int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()) {
                throw new InvalidArgumentException('You cannot review a request you submitted.');
            }
            $payload = json_decode($request['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!has_privilege('assets.lifecycle_approve')) {
                $destinationDepartmentId = (int) ($payload['department_id'] ?? 0);
                $departmentReviewer = $pdo->prepare('SELECT 1 FROM people p JOIN departments d ON d.id=p.department_id WHERE p.user_id=:user_id AND p.department_id=:department_id AND p.is_active=1 AND d.is_active=1 LIMIT 1');
                $departmentReviewer->execute(['user_id' => current_user()['id'], 'department_id' => $destinationDepartmentId]);
                if ($request['request_type'] !== 'Disposal' || $destinationDepartmentId < 1 || !$departmentReviewer->fetchColumn()) {
                    throw new InvalidArgumentException('Only a reviewer with approval access or an active person linked to the receiving department can decide this request.');
                }
            }
            if ($decision === 'Approved') {
                if ($request['request_type'] === 'Assignment') {
                    $locationId = (int) $payload['location_id'];
                    $personId = (int) ($payload['person_id'] ?? 0);
                    $update = $pdo->prepare('UPDATE assets SET location_id=:location_id, person_id=:person_id, status=:status WHERE id=:id');
                    $update->execute(['location_id' => $locationId, 'person_id' => $personId > 0 ? $personId : null, 'status' => $personId > 0 ? 'Assigned' : 'In Stock', 'id' => $request['asset_id']]);
                    $history = $pdo->prepare('INSERT INTO asset_assignment_history (asset_id, old_person_id, new_person_id, old_location_id, new_location_id, changed_by, notes) VALUES (:asset_id, :old_person_id, :new_person_id, :old_location_id, :new_location_id, :changed_by, :notes)');
                    $history->execute(['asset_id' => $request['asset_id'], 'old_person_id' => $request['person_id'], 'new_person_id' => $personId ?: null, 'old_location_id' => $request['location_id'], 'new_location_id' => $locationId, 'changed_by' => current_user()['id'], 'notes' => $request['reason']]);
                } elseif ($request['request_type'] === 'Maintenance') {
                    $insert = $pdo->prepare('INSERT INTO maintenance_records (asset_id, reported_by, issue_description, vendor_name) VALUES (:asset_id, :reported_by, :issue_description, :vendor_name)');
                    $insert->execute(['asset_id' => $request['asset_id'], 'reported_by' => $request['requested_by'], 'issue_description' => $payload['issue'], 'vendor_name' => $payload['vendor'] ?: null]);
                    $pdo->prepare('UPDATE assets SET status="In Repair" WHERE id=:id')->execute(['id' => $request['asset_id']]);
                    audit($pdo, 'maintenance', (int) $pdo->lastInsertId(), 'maintenance.opened', 'Opened maintenance for ' . $request['asset_tag'], ['issue' => $payload['issue'], 'vendor' => $payload['vendor'], 'request_id' => $requestId]);
                } elseif ($request['request_type'] === 'MaintenanceComplete') {
                    $complete = $pdo->prepare('UPDATE maintenance_records SET status="Completed", completed_at=CURRENT_TIMESTAMP, cost=:cost, notes=CONCAT(COALESCE(notes,""), :completion_note) WHERE id=:id AND asset_id=:asset_id AND status IN ("Open", "In Progress")');
                    $complete->execute(['cost' => $payload['cost'], 'completion_note' => $payload['completion_notes'] !== '' ? "\n" . $payload['completion_notes'] : '', 'id' => $payload['maintenance_id'], 'asset_id' => $request['asset_id']]);
                    if ($complete->rowCount() < 1) { throw new InvalidArgumentException('The maintenance record was already completed.'); }
                    $pdo->prepare('UPDATE assets SET status=IF(person_id IS NULL,"In Stock","Assigned") WHERE id=:id')->execute(['id' => $request['asset_id']]);
                    audit($pdo, 'maintenance', (int) $payload['maintenance_id'], 'maintenance.completed', 'Completed maintenance for ' . $request['asset_tag'], ['completed_by' => current_user()['id'], 'cost' => $payload['cost'], 'notes' => $payload['completion_notes'], 'request_id' => $requestId]);
                } elseif ($request['request_type'] === 'Purchase') {
                    $update = $pdo->prepare('UPDATE assets SET supplier_name=:supplier_name, purchase_order=:purchase_order, purchase_cost=:purchase_cost, purchase_date=:purchase_date, warranty_expiry=:warranty_expiry, useful_life_months=:useful_life_months WHERE id=:id');
                    $update->execute($payload + ['id' => $request['asset_id']]);
                } elseif ($request['request_type'] === 'Disposal') {
                    $pendingHandovers = $pdo->prepare('SELECT id FROM asset_handover_requests WHERE asset_id=:asset_id AND status="Pending" FOR UPDATE');
                    $pendingHandovers->execute(['asset_id' => $request['asset_id']]);
                    foreach ($pendingHandovers->fetchAll(PDO::FETCH_COLUMN) as $handoverId) {
                        $pdo->prepare('UPDATE asset_handover_requests SET status="Cancelled", response_note="Cancelled because the asset was retired", responded_by=:reviewer, responded_at=CURRENT_TIMESTAMP WHERE id=:id')
                            ->execute(['reviewer' => current_user()['id'], 'id' => $handoverId]);
                        audit($pdo, 'asset_handover_request', (int) $handoverId, 'asset.handover.cancelled', 'Cancelled handover because asset ' . $request['asset_tag'] . ' was retired', ['retirement_request_id' => $requestId, 'cancelled_by' => current_user()['id']]);
                    }
                    $pdo->prepare('UPDATE assets SET status="Retired", person_id=NULL WHERE id=:id')->execute(['id' => $request['asset_id']]);
                }
                audit($pdo, 'asset', (int) $request['asset_id'], 'lifecycle.' . strtolower($request['request_type']) . '.approved', 'Approved ' . strtolower($request['request_type']) . ' request for ' . $request['asset_tag'], ['before' => ['person_id' => $request['person_id'], 'location_id' => $request['location_id'], 'status' => $request['asset_status']], 'request' => $payload, 'reason' => $request['reason'], 'review_note' => $note]);
            }
            $updateRequest = $pdo->prepare('UPDATE asset_lifecycle_requests SET status=:status, reviewed_by=:reviewed_by, decision_note=:decision_note, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id');
            $updateRequest->execute(['status' => $decision, 'reviewed_by' => current_user()['id'], 'decision_note' => $note ?: null, 'id' => $requestId]);
            audit($pdo, 'asset_lifecycle_request', $requestId, 'lifecycle.' . strtolower($decision), $decision . ' ' . strtolower($request['request_type']) . ' request for ' . $request['asset_tag'], ['asset_id' => $request['asset_id'], 'payload' => $payload, 'reason' => $request['reason'], 'decision_note' => $note]);
            $pdo->commit();
            flash('success', 'Lifecycle request ' . strtolower($decision) . '.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'create_stocktake') {
            require_privilege('assets.stocktake');
            $name = trim((string) ($_POST['name'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($name === '' || strlen($name) > 160 || strlen($notes) > 1000) {
                throw new InvalidArgumentException('Enter a stocktake name up to 160 characters and notes up to 1000.');
            }
            $pdo->beginTransaction();
            $create = $pdo->prepare('INSERT INTO stocktake_sessions (name, created_by, notes) VALUES (:name, :created_by, :notes)');
            $create->execute(['name' => $name, 'created_by' => current_user()['id'], 'notes' => $notes ?: null]);
            $sessionId = (int) $pdo->lastInsertId();
            $snapshot = $pdo->prepare('INSERT INTO stocktake_items (session_id, asset_id, expected_location_id, expected_person_id) SELECT :session_id, id, location_id, person_id FROM assets WHERE status<>"Retired"');
            $snapshot->execute(['session_id' => $sessionId]);
            audit($pdo, 'stocktake', $sessionId, 'stocktake.created', 'Created stocktake: ' . $name, ['created_by' => current_user()['id'], 'items' => $snapshot->rowCount(), 'notes' => $notes]);
            $pdo->commit();
            flash('success', 'Stocktake created. Record the assets found, then submit it for review.');
            redirect('index.php?page=stocktakes&id=' . $sessionId);
        }

        if ($action === 'verify_stocktake_item') {
            require_privilege('assets.stocktake');
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            $itemId = (int) ($_POST['item_id'] ?? 0);
            $locationId = (int) ($_POST['observed_location_id'] ?? 0);
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $pdo->beginTransaction();
            $sessionStmt = $pdo->prepare('SELECT status FROM stocktake_sessions WHERE id=:id FOR UPDATE');
            $sessionStmt->execute(['id' => $sessionId]);
            if ($sessionStmt->fetchColumn() !== 'Open') {
                throw new InvalidArgumentException('Only an open stocktake can be updated.');
            }
            if ($locationId > 0) {
                $check = $pdo->prepare('SELECT id FROM locations WHERE id=:id');
                $check->execute(['id' => $locationId]);
                if (!$check->fetch()) {
                    throw new InvalidArgumentException('Choose a valid observed location.');
                }
            }
            $update = $pdo->prepare('UPDATE stocktake_items SET verified=1, observed_location_id=:location_id, checked_by=:checked_by, checked_at=CURRENT_TIMESTAMP, notes=:notes WHERE id=:id AND session_id=:session_id');
            $update->execute(['location_id' => $locationId > 0 ? $locationId : null, 'checked_by' => current_user()['id'], 'notes' => $notes ?: null, 'id' => $itemId, 'session_id' => $sessionId]);
            if ($update->rowCount() < 1) {
                throw new InvalidArgumentException('Stocktake item not found or unchanged.');
            }
            audit($pdo, 'stocktake', $sessionId, 'stocktake.item_verified', 'Verified an asset during stocktake', ['item_id' => $itemId, 'observed_location_id' => $locationId ?: null, 'checked_by' => current_user()['id'], 'notes' => $notes]);
            $pdo->commit();
            flash('success', 'Stocktake entry recorded.');
            redirect('index.php?page=stocktakes&id=' . $sessionId);
        }

        if ($action === 'submit_stocktake') {
            require_privilege('assets.stocktake');
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT name, status FROM stocktake_sessions WHERE id=:id FOR UPDATE');
            $find->execute(['id' => $sessionId]);
            $session = $find->fetch();
            if (!$session || $session['status'] !== 'Open') {
                throw new InvalidArgumentException('Only an open stocktake can be submitted.');
            }
            $update = $pdo->prepare('UPDATE stocktake_sessions SET status="Pending Review" WHERE id=:id');
            $update->execute(['id' => $sessionId]);
            audit($pdo, 'stocktake', $sessionId, 'stocktake.submitted', 'Submitted stocktake for approval: ' . $session['name'], ['submitted_by' => current_user()['id']]);
            $pdo->commit();
            flash('success', 'Stocktake submitted for independent review.');
            redirect('index.php?page=stocktakes&id=' . $sessionId);
        }

        if ($action === 'review_stocktake') {
            require_privilege('assets.lifecycle_approve');
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            if (!in_array($decision, ['Approved', 'Rejected'], true)) {
                throw new InvalidArgumentException('Choose a stocktake review decision.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT s.*, u.id AS owner_id FROM stocktake_sessions s LEFT JOIN users u ON u.id=s.created_by WHERE s.id=:id FOR UPDATE');
            $find->execute(['id' => $sessionId]);
            $session = $find->fetch();
            if (!$session || $session['status'] !== 'Pending Review' || ((int) $session['owner_id'] === (int) current_user()['id'] && !can_approve_own_requests())) {
                throw new InvalidArgumentException('This stocktake is no longer reviewable, or you created it.');
            }
            $status = $decision === 'Approved' ? 'Completed' : 'Open';
            $update = $pdo->prepare('UPDATE stocktake_sessions SET status=:status, reviewed_by=:reviewed_by, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id');
            $update->execute(['status' => $status, 'reviewed_by' => current_user()['id'], 'id' => $sessionId]);
            $reviewNote = trim((string) ($_POST['decision_note'] ?? ''));
            audit($pdo, 'stocktake', $sessionId, 'stocktake.' . strtolower($decision), $decision . ' stocktake: ' . $session['name'], ['reviewer_id' => current_user()['id'], 'previous_status' => 'Pending Review', 'status' => $status, 'decision_note' => $reviewNote]);
            $pdo->commit();
            flash('success', $decision === 'Approved' ? 'Stocktake completed.' : 'Stocktake returned for correction.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'add_location') {
            require_privilege('locations.manage');
            $name = trim((string) ($_POST['name'] ?? ''));
            $details = trim((string) ($_POST['details'] ?? ''));
            if ($name === '' || strlen($name) > 120 || strlen($details) > 255) {
                throw new InvalidArgumentException('Enter a location name (up to 120 characters) and details no longer than 255 characters.');
            }
            $existing = $pdo->prepare('SELECT id FROM locations WHERE name=:name');
            $existing->execute(['name' => $name]);
            $pending = $pdo->prepare(
                'SELECT id FROM location_change_requests
                 WHERE request_type="Create" AND status="Pending" AND name=:name LIMIT 1'
            );
            $pending->execute(['name' => $name]);
            if ($existing->fetch()) {
                throw new InvalidArgumentException('A location named “' . $name . '” already exists. Choose a different name.');
            }
            if ($pending->fetch()) {
                throw new InvalidArgumentException('A request to create “' . $name . '” is already awaiting approval. Check the Approvals page for its status.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO location_change_requests (request_type, name, details, requested_by)
                 VALUES ("Create", :name, :details, :requested_by)'
            );
            $stmt->execute([
                'name' => $name,
                'details' => $details !== '' ? $details : null,
                'requested_by' => current_user()['id'],
            ]);
            $id = (int) $pdo->lastInsertId();
            audit($pdo, 'location_request', $id, 'location.requested_create', 'Requested location creation: ' . $name);
            $pdo->commit();
            flash('success', 'Location creation request sent for approval.');
            redirect('index.php?page=locations');
        }

        if ($action === 'add_department') {
            require_privilege('departments.request');
            $name = trim((string) ($_POST['name'] ?? ''));
            $locationId = (int) ($_POST['location_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($name === '' || strlen($name) > 120 || $locationId < 1 || $reason === '' || strlen($reason) > 1000) {
                throw new InvalidArgumentException('Enter a department name, choose a location, and provide a reason up to 1000 characters.');
            }
            $locationStmt = $pdo->prepare('SELECT id, name, is_active FROM locations WHERE id=:id');
            $locationStmt->execute(['id' => $locationId]);
            $location = $locationStmt->fetch();
            if (!$location || !(int) $location['is_active']) {
                throw new InvalidArgumentException('Choose an active location for this department.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM departments WHERE location_id=:location_id AND LOWER(name)=LOWER(:name)');
            $duplicate->execute(['location_id' => $locationId, 'name' => $name]);
            if ($duplicate->fetch()) {
                throw new InvalidArgumentException('That department already exists at this location.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM department_change_requests WHERE to_location_id=:location_id AND LOWER(name)=LOWER(:name) AND status="Pending"');
            $duplicate->execute(['location_id' => $locationId, 'name' => $name]);
            if ($duplicate->fetch()) {
                throw new InvalidArgumentException('A request for that department at this location is already awaiting approval.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO department_change_requests (request_type, name, to_location_id, reason, requested_by) VALUES ("Create", :name, :location_id, :reason, :requested_by)');
            $stmt->execute(['location_id' => $locationId, 'name' => $name, 'reason' => $reason, 'requested_by' => current_user()['id']]);
            $id = (int) $pdo->lastInsertId();
            audit($pdo, 'department_request', $id, 'department.create.requested', 'Requested department creation: ' . $name . ' at ' . $location['name'], ['name' => $name, 'location_id' => $locationId, 'location' => $location['name'], 'reason' => $reason]);
            $pdo->commit();
            flash('success', 'Department creation submitted for approval.');
            redirect('index.php?page=locations');
        }

        if ($action === 'request_department_move') {
            require_privilege('departments.request');
            $departmentId = (int) ($_POST['department_id'] ?? 0);
            $locationId = (int) ($_POST['location_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($departmentId < 1 || $locationId < 1 || $reason === '' || strlen($reason) > 1000) {
                throw new InvalidArgumentException('Choose a new location and provide a reason up to 1000 characters.');
            }
            $departmentStmt = $pdo->prepare('SELECT d.id, d.location_id, d.name, l.name AS location_name FROM departments d LEFT JOIN locations l ON l.id=d.location_id WHERE d.id=:id');
            $departmentStmt->execute(['id' => $departmentId]);
            $department = $departmentStmt->fetch();
            $locationStmt = $pdo->prepare('SELECT id, name, is_active FROM locations WHERE id=:id');
            $locationStmt->execute(['id' => $locationId]);
            $location = $locationStmt->fetch();
            if (!$department || !$location || !(int) $location['is_active']) {
                throw new InvalidArgumentException('Choose a valid active location.');
            }
            if ((int) $department['location_id'] === $locationId) {
                throw new InvalidArgumentException('Choose a different location from the department’s current location.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM departments WHERE location_id=:location_id AND LOWER(name)=LOWER(:name) AND id<>:id');
            $duplicate->execute(['location_id' => $locationId, 'name' => $department['name'], 'id' => $departmentId]);
            if ($duplicate->fetch()) {
                throw new InvalidArgumentException('A department with this name already exists at the selected location.');
            }
            $pendingDuplicate = $pdo->prepare('SELECT id FROM department_change_requests WHERE to_location_id=:location_id AND LOWER(name)=LOWER(:name) AND status="Pending" AND (department_id IS NULL OR department_id<>:department_id) LIMIT 1');
            $pendingDuplicate->execute(['location_id' => $locationId, 'name' => $department['name'], 'department_id' => $departmentId]);
            if ($pendingDuplicate->fetch()) {
                throw new InvalidArgumentException('A request to create or move a department with this name to the selected location is already pending.');
            }
            $pending = $pdo->prepare('SELECT id FROM department_change_requests WHERE department_id=:department_id AND status="Pending" LIMIT 1');
            $pending->execute(['department_id' => $departmentId]);
            if ($pending->fetch()) {
                throw new InvalidArgumentException('A change for this department is already awaiting approval.');
            }
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO department_change_requests (request_type, department_id, name, from_location_id, to_location_id, reason, requested_by) VALUES ("Move", :department_id, :name, :from_location_id, :to_location_id, :reason, :requested_by)');
            $insert->execute(['department_id' => $departmentId, 'name' => $department['name'], 'from_location_id' => $department['location_id'], 'to_location_id' => $locationId, 'reason' => $reason, 'requested_by' => current_user()['id']]);
            $requestId = (int) $pdo->lastInsertId();
            audit($pdo, 'department_request', $requestId, 'department.move.requested', 'Requested move for department: ' . $department['name'], ['department_id' => $departmentId, 'department' => $department['name'], 'from_location_id' => $department['location_id'], 'from_location' => $department['location_name'] ?? null, 'to_location_id' => $locationId, 'to_location' => $location['name'], 'reason' => $reason]);
            $pdo->commit();
            flash('success', 'Department location move submitted for approval.');
            redirect('index.php?page=locations');
        }

        if ($action === 'update_department') {
            throw new InvalidArgumentException('Department names cannot be changed. Use the Move location action to request a location change.');
        }

        if ($action === 'add_person') {
            require_privilege('people.manage');
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $departmentId = (int) ($_POST['department_id'] ?? 0);
            if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                throw new InvalidArgumentException('Enter a person name and a valid email address.');
            }
            if ($departmentId > 0) {
                $departmentStmt = $pdo->prepare('SELECT id FROM departments WHERE id=:id AND is_active=1');
                $departmentStmt->execute(['id' => $departmentId]);
                if (!$departmentStmt->fetch()) {
                    throw new InvalidArgumentException('Choose an active department.');
                }
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO people (name, email, department_id) VALUES (:name, :email, :department_id)');
            $stmt->execute([
                'name' => $name,
                'email' => $email !== '' ? $email : null,
                'department_id' => $departmentId > 0 ? $departmentId : null,
            ]);
            $id = (int) $pdo->lastInsertId();
            audit($pdo, 'person', $id, 'person.created', 'Added person: ' . $name, ['department_id' => $departmentId ?: null]);
            $pdo->commit();
            flash('success', 'Person added.');
            redirect('index.php?page=people');
        }

        if ($action === 'save_person_department') {
            require_privilege('people.manage');
            $personId = (int) ($_POST['person_id'] ?? 0);
            $departmentId = (int) ($_POST['department_id'] ?? 0);
            $personStmt = $pdo->prepare('SELECT id, name, department_id FROM people WHERE id=:id');
            $personStmt->execute(['id' => $personId]);
            $person = $personStmt->fetch();
            if (!$person) {
                throw new InvalidArgumentException('Choose a valid person.');
            }
            if ($departmentId > 0) {
                $departmentStmt = $pdo->prepare('SELECT id, name, is_active FROM departments WHERE id=:id');
                $departmentStmt->execute(['id' => $departmentId]);
                $department = $departmentStmt->fetch();
                if (!$department || (!(int) $department['is_active'] && (int) ($person['department_id'] ?? 0) !== $departmentId)) {
                    throw new InvalidArgumentException('Choose an active department.');
                }
            } else {
                $department = null;
            }
            if ((int) ($person['department_id'] ?? 0) !== $departmentId) {
                $oldDepartment = null;
                if ($person['department_id']) {
                    $oldDepartmentStmt = $pdo->prepare('SELECT name FROM departments WHERE id=:id');
                    $oldDepartmentStmt->execute(['id' => $person['department_id']]);
                    $oldDepartment = $oldDepartmentStmt->fetchColumn() ?: null;
                }
                $pdo->beginTransaction();
                $update = $pdo->prepare('UPDATE people SET department_id=:department_id WHERE id=:id');
                $update->execute(['department_id' => $departmentId > 0 ? $departmentId : null, 'id' => $personId]);
                audit(
                    $pdo,
                    'person',
                    $personId,
                    'person.department_changed',
                    'Changed department for ' . $person['name'],
                    ['before' => $oldDepartment, 'after' => $department['name'] ?? null]
                );
                $pdo->commit();
            }
            flash('success', 'Department assignment saved.');
            redirect('index.php?page=people');
        }

        if ($action === 'save_person_user_link') {
            require_privilege('settings.manage');
            $personId = (int) ($_POST['person_id'] ?? 0);
            $userId = (int) ($_POST['user_id'] ?? 0);
            $personStmt = $pdo->prepare('SELECT id, name, user_id FROM people WHERE id=:id');
            $personStmt->execute(['id' => $personId]);
            $person = $personStmt->fetch();
            if (!$person) throw new InvalidArgumentException('Choose a valid person record.');
            $user = null;
            if ($userId > 0) {
                $userStmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id=:id AND is_active=1');
                $userStmt->execute(['id' => $userId]);
                $user = $userStmt->fetch();
                if (!$user) throw new InvalidArgumentException('Choose an active user account.');
                $linkedElsewhere = $pdo->prepare('SELECT name FROM people WHERE user_id=:user_id AND id<>:person_id LIMIT 1');
                $linkedElsewhere->execute(['user_id' => $userId, 'person_id' => $personId]);
                if ($linkedElsewhere->fetchColumn()) throw new InvalidArgumentException('That account is already linked to another person.');
            }
            if ((int) ($person['user_id'] ?? 0) !== $userId) {
                $pdo->beginTransaction();
                $update = $pdo->prepare('UPDATE people SET user_id=:user_id WHERE id=:id');
                $update->execute(['user_id' => $userId > 0 ? $userId : null, 'id' => $personId]);
                audit($pdo, 'person', $personId, 'person.user_link_changed', $user ? 'Linked user account to person: ' . $person['name'] : 'Removed user account link from person: ' . $person['name'], ['before_user_id' => $person['user_id'], 'after_user_id' => $userId ?: null, 'account_email' => $user['email'] ?? null, 'changed_by' => current_user()['id']]);
                $pdo->commit();
            }
            flash('success', $user ? 'Person linked to user account.' : 'User account link removed.');
            redirect('index.php?page=settings');
        }

        if ($action === 'save_person_email') {
            require_privilege('people.manage');
            if (app_setting('people_email_edit_enabled', '1') !== '1') {
                throw new InvalidArgumentException('People email editing is disabled in Settings.');
            }
            $personId = (int) ($_POST['person_id'] ?? 0);
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid email address or leave it blank.');
            }
            $find = $pdo->prepare('SELECT id, name, email FROM people WHERE id=:id');
            $find->execute(['id' => $personId]);
            $person = $find->fetch();
            if (!$person) {
                throw new InvalidArgumentException('Person not found.');
            }
            if ($email === (string) ($person['email'] ?? '')) {
                flash('success', 'Email address is unchanged.');
                redirect('index.php?page=people');
            }
            if (app_setting('people_email_edit_requires_approval', '1') === '1') {
                if ($reason === '' || strlen($reason) > 1000) {
                    throw new InvalidArgumentException('Provide a reason of up to 1000 characters for this email change.');
                }
                $pending = $pdo->prepare('SELECT id FROM people_change_requests WHERE person_id=:person_id AND field_name="email" AND status="Pending" LIMIT 1');
                $pending->execute(['person_id' => $personId]);
                if ($pending->fetch()) {
                    throw new InvalidArgumentException('An email change request is already pending for this person.');
                }
                $pdo->beginTransaction();
                $insert = $pdo->prepare('INSERT INTO people_change_requests (person_id, old_value, new_value, reason, requested_by) VALUES (:person_id, :old_value, :new_value, :reason, :requested_by)');
                $insert->execute(['person_id' => $personId, 'old_value' => $person['email'], 'new_value' => $email ?: null, 'reason' => $reason, 'requested_by' => current_user()['id']]);
                $requestId = (int) $pdo->lastInsertId();
                audit($pdo, 'people_change_request', $requestId, 'person.email_change_requested', 'Requested email change for ' . $person['name'], ['person_id' => $personId, 'old_email' => $person['email'], 'new_email' => $email ?: null, 'reason' => $reason]);
                $pdo->commit();
                flash('success', 'Email change sent for independent approval.');
            } else {
                $pdo->beginTransaction();
                $update = $pdo->prepare('UPDATE people SET email=:email WHERE id=:id');
                $update->execute(['email' => $email ?: null, 'id' => $personId]);
                audit($pdo, 'person', $personId, 'person.email_changed', 'Updated email for ' . $person['name'], ['before' => ['email' => $person['email']], 'after' => ['email' => $email ?: null], 'changed_by' => current_user()['id']]);
                $pdo->commit();
                flash('success', 'Person email updated.');
            }
            redirect('index.php?page=people');
        }

        if ($action === 'set_department_retirement_eligibility') {
            require_privilege('settings.manage');
            $departmentId = (int) ($_POST['department_id'] ?? 0);
            $eligible = (string) ($_POST['eligible'] ?? '');
            if ($departmentId < 1 || !in_array($eligible, ['0', '1'], true)) {
                throw new InvalidArgumentException('Choose an active department and a valid eligibility setting.');
            }
            $departmentStmt = $pdo->prepare('SELECT id, name, is_active, can_receive_retirement_requests FROM departments WHERE id=:id');
            $departmentStmt->execute(['id' => $departmentId]);
            $department = $departmentStmt->fetch();
            if (!$department || ((int) $department['is_active'] !== 1 && $eligible === '1')) {
                throw new InvalidArgumentException('Only active departments can receive asset transfers.');
            }
            $update = $pdo->prepare('UPDATE departments SET can_receive_retirement_requests=:eligible WHERE id=:id');
            $update->execute(['eligible' => (int) $eligible, 'id' => $departmentId]);
            audit($pdo, 'department', $departmentId, 'department.asset_receiving_eligibility_changed', 'Updated asset receiving eligibility for ' . $department['name'], ['before' => (int) $department['can_receive_retirement_requests'], 'after' => (int) $eligible, 'changed_by' => current_user()['id']]);
            flash('success', $department['name'] . ($eligible === '1' ? ' can now receive department asset transfers.' : ' will no longer receive department asset transfers.'));
            redirect('index.php?page=settings');
        }

        if ($action === 'save_session_timeout') {
            require_privilege('settings.manage');
            $timeoutMinutes = (string) ($_POST['session_timeout_minutes'] ?? '');
            $timeoutOptions = session_timeout_options();
            if (!ctype_digit($timeoutMinutes) || !array_key_exists((int) $timeoutMinutes, $timeoutOptions)) {
                throw new InvalidArgumentException('Choose a valid session duration.');
            }
            $oldTimeout = app_setting('session_timeout_minutes', '480');
            $save = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES ("session_timeout_minutes", :setting_value, :updated_by) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)');
            $save->execute(['setting_value' => $timeoutMinutes, 'updated_by' => current_user()['id']]);
            audit($pdo, 'setting', 0, 'setting.session_timeout_changed', 'Changed session inactivity timeout to ' . $timeoutOptions[(int) $timeoutMinutes], ['before_minutes' => (int) $oldTimeout, 'after_minutes' => (int) $timeoutMinutes, 'changed_by' => current_user()['id']]);
            flash('success', 'Session duration updated. Users will be signed out after ' . $timeoutOptions[(int) $timeoutMinutes] . ' of inactivity.');
            redirect('index.php?page=settings');
        }

        if ($action === 'update_app_setting') {
            require_privilege('settings.manage');
            $key = (string) ($_POST['setting_key'] ?? '');
            $value = (string) ($_POST['setting_value'] ?? '');
            $allowedSettings = ['people_email_edit_enabled', 'people_email_edit_requires_approval'];
            if (!in_array($key, $allowedSettings, true) || !in_array($value, ['0', '1'], true)) {
                throw new InvalidArgumentException('Choose a valid application setting.');
            }
            $oldValue = app_setting($key, '1');
            $stmt = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (:setting_key, :setting_value, :updated_by) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)');
            $stmt->execute(['setting_key' => $key, 'setting_value' => $value, 'updated_by' => current_user()['id']]);
            audit($pdo, 'setting', 0, 'setting.updated', 'Updated setting: ' . $key, ['before' => $oldValue, 'after' => $value, 'changed_by' => current_user()['id']]);
            flash('success', 'Setting updated.');
            redirect('index.php?page=settings');
        }

        if ($action === 'save_google_auth_settings') {
            require_privilege('settings.manage');
            $enabled = (string) ($_POST['google_auth_enabled'] ?? '0');
            $domainOnly = (string) ($_POST['workspace_domain_only'] ?? '0');
            $domain = strtolower(ltrim(trim((string) ($_POST['workspace_domain'] ?? '')), '@'));
            $clientId = trim((string) ($_POST['client_id'] ?? ''));
            $clientSecret = trim((string) ($_POST['client_secret'] ?? ''));
            $redirectUri = trim((string) ($_POST['redirect_uri'] ?? ''));
            $parts = parse_url($redirectUri);
            $validRedirect = is_array($parts) && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['https', 'http'], true)
                && isset($parts['host']) && isset($parts['path']) && str_ends_with($parts['path'], '/google_auth.php')
                && (($parts['query'] ?? '') === 'action=callback') && !isset($parts['user']) && !isset($parts['pass'])
                && (strtolower($parts['scheme']) === 'https' || in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '[::1]', '::1'], true));
            if (!in_array($enabled, ['0', '1'], true) || !in_array($domainOnly, ['0', '1'], true)) {
                throw new InvalidArgumentException('Choose valid Google sign-in settings.');
            }
            if ($clientId !== '' && (strlen($clientId) > 255 || !str_ends_with($clientId, '.apps.googleusercontent.com'))) {
                throw new InvalidArgumentException('Enter a valid Google OAuth web client ID.');
            }
            if ($clientSecret !== '' && strlen($clientSecret) > 255) {
                throw new InvalidArgumentException('The Google OAuth client secret is too long.');
            }
            if ($enabled === '1' && ($clientId === '' || (!$clientSecret && app_setting('google_auth_client_secret') === '') || !$validRedirect)) {
                throw new InvalidArgumentException('To enable Google sign-in, configure a client ID, client secret, and valid callback URL first.');
            }
            if ($domainOnly === '1' && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,}$/', $domain)) {
                throw new InvalidArgumentException('Enter a valid workspace domain, such as harvest.org.');
            }
            $secretToSave = $clientSecret !== '' ? $clientSecret : app_setting('google_auth_client_secret');
            $values = [
                'google_auth_enabled' => $enabled,
                'google_workspace_domain_only' => $domainOnly,
                'google_workspace_domain' => $domain,
                'google_auth_client_id' => $clientId,
                'google_auth_client_secret' => $secretToSave,
                'google_auth_redirect_uri' => $redirectUri,
                'google_auth_configured' => ($clientId !== '' && $secretToSave !== '' && $validRedirect) ? '1' : '0',
            ];
            $save = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (:setting_key, :setting_value, :updated_by) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)');
            foreach ($values as $key => $value) $save->execute(['setting_key' => $key, 'setting_value' => $value, 'updated_by' => current_user()['id']]);
            audit($pdo, 'setting', 0, 'setting.google_auth_updated', 'Updated Google sign-in settings', ['enabled' => $enabled, 'workspace_domain_only' => $domainOnly, 'workspace_domain' => $domain, 'client_id_configured' => $clientId !== '', 'redirect_uri' => $redirectUri, 'changed_by' => current_user()['id']]);
            flash('success', 'Google sign-in settings saved.');
            redirect('index.php?page=settings');
        }

        if ($action === 'save_asset_field_requirements') {
            require_privilege('settings.manage');
            $selectedFields = $_POST['required_fields'] ?? [];
            if (!is_array($selectedFields)) {
                throw new InvalidArgumentException('Choose valid asset field requirements.');
            }
            $validFields = array_keys(asset_optional_field_labels());
            foreach ($selectedFields as $fieldKey) {
                if (!is_string($fieldKey) || !in_array($fieldKey, $validFields, true)) {
                    throw new InvalidArgumentException('One or more asset field requirements are invalid.');
                }
            }
            $selectedFields = array_values(array_unique($selectedFields));
            $oldFields = asset_required_field_keys();
            $encodedFields = json_encode($selectedFields, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $stmt = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (:setting_key, :setting_value, :updated_by) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)');
            $stmt->execute(['setting_key' => 'asset_required_fields', 'setting_value' => $encodedFields, 'updated_by' => current_user()['id']]);
            audit($pdo, 'setting', 0, 'setting.asset_required_fields_updated', 'Updated required asset fields', ['before' => $oldFields, 'after' => $selectedFields, 'changed_by' => current_user()['id']]);
            flash('success', 'Required asset fields updated. The rules apply to new assets.');
            redirect('index.php?page=settings');
        }

        if ($action === 'review_person_email') {
            require_privilege('people.approve');
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['decision_note'] ?? ''));
            if (!in_array($decision, ['Approved', 'Rejected'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose a valid decision and keep the note within 1000 characters.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT r.*, p.name FROM people_change_requests r JOIN people p ON p.id=r.person_id WHERE r.id=:id FOR UPDATE');
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request || $request['status'] !== 'Pending' || ((int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests())) {
                throw new InvalidArgumentException('This request is not reviewable by your account.');
            }
            if ($decision === 'Approved') {
                $updatePerson = $pdo->prepare('UPDATE people SET email=:email WHERE id=:id');
                $updatePerson->execute(['email' => $request['new_value'], 'id' => $request['person_id']]);
                audit($pdo, 'person', (int) $request['person_id'], 'person.email_change_approved', 'Approved email change for ' . $request['name'], ['before' => ['email' => $request['old_value']], 'after' => ['email' => $request['new_value']], 'request_id' => $requestId, 'reviewer_id' => current_user()['id']]);
            }
            $update = $pdo->prepare('UPDATE people_change_requests SET status=:status, reviewed_by=:reviewed_by, decision_note=:decision_note, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id');
            $update->execute(['status' => $decision, 'reviewed_by' => current_user()['id'], 'decision_note' => $note ?: null, 'id' => $requestId]);
            audit($pdo, 'people_change_request', $requestId, 'person.email_change_' . strtolower($decision), $decision . ' email change for ' . $request['name'], ['person_id' => $request['person_id'], 'old_email' => $request['old_value'], 'new_email' => $request['new_value'], 'decision_note' => $note, 'reviewer_id' => current_user()['id']]);
            $pdo->commit();
            flash('success', 'Email change request ' . strtolower($decision) . '.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'approve_google_signup') {
            require_privilege('users.manage');
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $roleId = (int) ($_POST['role_id'] ?? 0);
            $decisionNote = trim((string) ($_POST['decision_note'] ?? ''));
            if ($requestId < 1 || $roleId < 1) {
                throw new InvalidArgumentException('Choose a role for this sign-up.');
            }
            $pdo->beginTransaction();
            $requestStmt = $pdo->prepare('SELECT * FROM google_signup_requests WHERE id=:id FOR UPDATE');
            $requestStmt->execute(['id' => $requestId]);
            $signupRequest = $requestStmt->fetch();
            if (!$signupRequest || $signupRequest['status'] !== 'Pending') {
                throw new InvalidArgumentException('This Google sign-up is no longer awaiting review.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM users WHERE LOWER(email)=:email LIMIT 1');
            $duplicate->execute(['email' => strtolower($signupRequest['email'])]);
            if ($duplicate->fetchColumn()) {
                throw new InvalidArgumentException('A user account with this email already exists. Refresh the page and review the sign-up status.');
            }
            $roleStmt = $pdo->prepare('SELECT id, name FROM roles WHERE id=:id');
            $roleStmt->execute(['id' => $roleId]);
            $role = $roleStmt->fetch();
            if (!$role) throw new InvalidArgumentException('Choose a valid role.');
            if (app_setting('google_workspace_domain_only', '0') === '1') {
                $allowedDomain = strtolower(ltrim(app_setting('google_workspace_domain'), '@'));
                $emailDomain = strtolower(substr(strrchr($signupRequest['email'], '@') ?: '', 1));
                if ($allowedDomain === '' || $emailDomain !== $allowedDomain) {
                    throw new InvalidArgumentException('This sign-up email is outside the allowed workspace domain.');
                }
            }
            $create = $pdo->prepare('INSERT INTO users (name, email, password_hash, role_id) VALUES (:name, :email, :password_hash, :role_id)');
            $create->execute([
                'name' => $signupRequest['name'],
                'email' => $signupRequest['email'],
                'password_hash' => password_hash(bin2hex(random_bytes(48)), PASSWORD_DEFAULT),
                'role_id' => $roleId,
            ]);
            $userId = (int) $pdo->lastInsertId();
            $review = $pdo->prepare("UPDATE google_signup_requests SET status='Approved', user_id=:user_id, reviewed_by=:reviewed_by, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id");
            $review->execute(['user_id' => $userId, 'reviewed_by' => current_user()['id'], 'id' => $requestId]);
            audit($pdo, 'user', $userId, 'user.created', 'Approved Google sign-up and created account for ' . $signupRequest['email'], ['role' => $role['name'], 'signup_request_id' => $requestId, 'created_by' => current_user()['id']]);
            audit($pdo, 'google_signup_request', $requestId, 'google_signup.approved', 'Approved Google sign-up for ' . $signupRequest['email'], ['user_id' => $userId, 'role' => $role['name'], 'reviewed_by' => current_user()['id'], 'decision_note' => $decisionNote]);
            $pdo->commit();
            flash('success', 'Google sign-up approved. The user can now sign in with Google.');
            redirect('index.php?page=users');
        }

        if ($action === 'add_user') {
            require_privilege('users.manage');
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $roleId = (int) ($_POST['role_id'] ?? 0);
            if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId < 1) {
                throw new InvalidArgumentException('Enter a name, valid email, and choose a role.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM users WHERE LOWER(email)=:email LIMIT 1');
            $duplicate->execute(['email' => $email]);
            if ($duplicate->fetchColumn()) throw new InvalidArgumentException('A user account with this email already exists.');
            if (app_setting('google_workspace_domain_only', '0') === '1') {
                $allowedDomain = strtolower(ltrim(app_setting('google_workspace_domain'), '@'));
                if ($allowedDomain === '' || substr($email, -strlen('@' . $allowedDomain)) !== '@' . $allowedDomain) {
                    throw new InvalidArgumentException('This account must use an email address from the allowed workspace domain.');
                }
            }
            $roleStmt = $pdo->prepare('SELECT id, name FROM roles WHERE id=:id');
            $roleStmt->execute(['id' => $roleId]);
            $role = $roleStmt->fetch();
            if (!$role) throw new InvalidArgumentException('Choose a valid role.');
            if (app_setting('google_auth_enabled', '0') !== '1') throw new InvalidArgumentException('Configure and enable Google sign-in in Settings before creating users.');
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role_id) VALUES (:name, :email, :password_hash, :role_id)'
            );
            $stmt->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash(bin2hex(random_bytes(48)), PASSWORD_DEFAULT),
                'role_id' => $role['id'],
            ]);
            $id = (int) $pdo->lastInsertId();
            audit($pdo, 'user', $id, 'user.created', 'Created Google sign-in account for ' . $email, ['role' => $role['name'], 'created_by' => current_user()['id']]);
            $pdo->commit();
            flash('success', 'User account created.');
            redirect('index.php?page=users');
        }

        if ($action === 'assign_role') {
            require_privilege('users.manage');
            $userId = (int) ($_POST['user_id'] ?? 0);
            $roleId = (int) ($_POST['role_id'] ?? 0);
            if ($userId < 1 || $userId === (int) current_user()['id']) {
                throw new InvalidArgumentException('Choose another user. You cannot change your own role.');
            }
            $find = $pdo->prepare(
                'SELECT u.name, u.role_id, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=:id'
            );
            $find->execute(['id' => $userId]);
            $targetUser = $find->fetch();
            $roleStmt = $pdo->prepare('SELECT id, name FROM roles WHERE id=:id');
            $roleStmt->execute(['id' => $roleId]);
            $newRole = $roleStmt->fetch();
            if (!$targetUser || !$newRole) {
                throw new InvalidArgumentException('Choose a valid user and role.');
            }
            if ((int) $targetUser['role_id'] !== $roleId) {
                $pdo->beginTransaction();
                $update = $pdo->prepare('UPDATE users SET role_id=:role_id WHERE id=:id');
                $update->execute(['role_id' => $roleId, 'id' => $userId]);
                audit(
                    $pdo,
                    'user',
                    $userId,
                    'user.role_changed',
                    'Changed ' . $targetUser['name'] . ' role from ' . $targetUser['role_name'] . ' to ' . $newRole['name']
                );
                $pdo->commit();
            }
            flash('success', 'User role updated.');
            redirect('index.php?page=users');
        }

        if ($action === 'create_role' || $action === 'save_role') {
            require_privilege('roles.manage');
            $roleId = (int) ($_POST['role_id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            if ($name === '' || strlen($name) > 80) {
                throw new InvalidArgumentException('Enter a role name of up to 80 characters.');
            }
            $beforeRole = null;
            $rolePermissionsBefore = [];
            if ($action === 'save_role') {
                $findRole = $pdo->prepare('SELECT id, name, description, is_system FROM roles WHERE id=:id');
                $findRole->execute(['id' => $roleId]);
                $beforeRole = $findRole->fetch();
                if (!$beforeRole) {
                    throw new InvalidArgumentException('The role no longer exists. Refresh the page and try again.');
                }
                if ((int) $beforeRole['is_system'] === 1) {
                    throw new InvalidArgumentException('Built-in roles cannot be edited. Create a custom role with the required access instead.');
                }
                $beforePrivileges = $pdo->prepare('SELECT p.privilege_key FROM role_privileges rp JOIN privileges p ON p.id=rp.privilege_id WHERE rp.role_id=:role_id ORDER BY p.privilege_key');
                $beforePrivileges->execute(['role_id' => $roleId]);
                $rolePermissionsBefore = $beforePrivileges->fetchAll(PDO::FETCH_COLUMN);
            }
            $duplicateRole = $pdo->prepare('SELECT id FROM roles WHERE LOWER(name)=LOWER(:name) AND id<>:id LIMIT 1');
            $duplicateRole->execute(['name' => $name, 'id' => $action === 'save_role' ? $roleId : 0]);
            if ($duplicateRole->fetchColumn()) {
                throw new InvalidArgumentException('A role with that name already exists. Choose a different name.');
            }
            $selected = $_POST['privileges'] ?? [];
            if (!is_array($selected)) {
                throw new InvalidArgumentException('Select valid privileges.');
            }
            $available = $pdo->query('SELECT privilege_key FROM privileges')->fetchAll(PDO::FETCH_COLUMN);
            $validSelected = [];
            foreach ($selected as $privilege) {
                if (!is_string($privilege) || !in_array($privilege, $available, true)) {
                    throw new InvalidArgumentException('One or more selected privileges are invalid.');
                }
                $validSelected[] = $privilege;
            }
            $selected = array_values(array_unique($validSelected));

            $pdo->beginTransaction();
            if ($action === 'create_role') {
                $insert = $pdo->prepare('INSERT INTO roles (name, description) VALUES (:name, :description)');
                $insert->execute(['name' => $name, 'description' => $description !== '' ? $description : null]);
                $roleId = (int) $pdo->lastInsertId();
                $summary = 'Created role: ' . $name;
                $event = 'role.created';
                $successMessage = 'Role created.';
            } else {
                $update = $pdo->prepare('UPDATE roles SET name=:name, description=:description WHERE id=:id AND is_system=0');
                $update->execute(['name' => $name, 'description' => $description !== '' ? $description : null, 'id' => $roleId]);
                $clear = $pdo->prepare('DELETE FROM role_privileges WHERE role_id=:role_id');
                $clear->execute(['role_id' => $roleId]);
                $summary = 'Updated role: ' . $beforeRole['name'];
                $event = 'role.updated';
                $successMessage = 'Role updated. Changes now apply to users assigned this role.';
            }
            $grant = $pdo->prepare(
                'INSERT INTO role_privileges (role_id, privilege_id)
                 SELECT :role_id, id FROM privileges WHERE privilege_key=:privilege_key'
            );
            foreach ($selected as $privilege) {
                $grant->execute(['role_id' => $roleId, 'privilege_key' => $privilege]);
            }
            audit($pdo, 'role', $roleId, $event, $summary, [
                'before' => $beforeRole ? ['name' => $beforeRole['name'], 'description' => $beforeRole['description'], 'privileges' => $rolePermissionsBefore ?? []] : null,
                'after' => ['name' => $name, 'description' => $description !== '' ? $description : null, 'privileges' => $selected],
                'changed_by' => current_user()['id'],
            ]);
            $pdo->commit();
            flash('success', $successMessage);
            redirect('index.php?page=roles');
        }

        if ($action === 'cancel_stocktake') {
            require_privilege('assets.stocktake');
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            $find = $pdo->prepare('SELECT id, name, status FROM stocktake_sessions WHERE id=:id FOR UPDATE');
            $find->execute(['id' => $sessionId]);
            $session = $find->fetch();
            if (!$session || $session['status'] !== 'Open') {
                throw new InvalidArgumentException('Only an open stocktake can be cancelled.');
            }
            $pdo->beginTransaction();
            $cancel = $pdo->prepare('UPDATE stocktake_sessions SET status="Cancelled", reviewed_by=:reviewed_by, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id AND status="Open"');
            $cancel->execute(['reviewed_by' => current_user()['id'], 'id' => $sessionId]);
            if ($cancel->rowCount() !== 1) {
                throw new InvalidArgumentException('This stocktake was already updated. Refresh and try again.');
            }
            audit($pdo, 'stocktake', $sessionId, 'stocktake.cancelled', 'Cancelled test or abandoned stocktake: ' . $session['name'], ['previous_status' => 'Open', 'status' => 'Cancelled', 'cancelled_by' => current_user()['id']]);
            $pdo->commit();
            flash('success', 'Stocktake cancelled. Its snapshot is retained for audit history.');
            redirect('index.php?page=stocktakes');
        }

        if ($action === 'add_asset_category') {
            require_privilege('settings.manage');
            $categoryName = trim((string) ($_POST['name'] ?? ''));
            if ($categoryName === '' || preg_match_all('/./us', $categoryName) > 100) {
                throw new InvalidArgumentException('Enter a category name of 1 to 100 characters.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM asset_categories WHERE name=:name LIMIT 1');
            $duplicate->execute(['name' => $categoryName]);
            if ($duplicate->fetchColumn()) {
                throw new InvalidArgumentException('That asset category already exists.');
            }
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO asset_categories (name, created_by) VALUES (:name, :created_by)');
            $insert->execute(['name' => $categoryName, 'created_by' => current_user()['id']]);
            $categoryId = (int) $pdo->lastInsertId();
            audit($pdo, 'asset_category', $categoryId, 'asset_category.created', 'Created asset category: ' . $categoryName);
            $pdo->commit();
            flash('success', 'Asset category added.');
            redirect('index.php?page=categories');
        }

        if ($action === 'toggle_asset_category') {
            require_privilege('settings.manage');
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT id, name, is_active FROM asset_categories WHERE id=:id FOR UPDATE');
            $find->execute(['id' => $categoryId]);
            $category = $find->fetch();
            if (!$category) {
                throw new InvalidArgumentException('Asset category not found.');
            }
            $newActive = (int) !$category['is_active'];
            if (!$newActive && (int) $pdo->query('SELECT COUNT(*) FROM asset_categories WHERE is_active=1')->fetchColumn() <= 1) {
                throw new InvalidArgumentException('At least one asset category must remain active.');
            }
            $update = $pdo->prepare('UPDATE asset_categories SET is_active=:active WHERE id=:id');
            $update->execute(['active' => $newActive, 'id' => $categoryId]);
            audit($pdo, 'asset_category', $categoryId, 'asset_category.status_changed', ($newActive ? 'Activated ' : 'Deactivated ') . 'asset category: ' . $category['name']);
            $pdo->commit();
            flash('success', 'Asset category ' . ($newActive ? 'activated.' : 'deactivated.'));
            redirect('index.php?page=categories');
        }

        if ($action === 'add_prefix') {
            require_privilege('settings.manage');
            $name = trim((string) ($_POST['name'] ?? ''));
            $prefix = strtoupper(trim((string) ($_POST['prefix'] ?? '')));
            $nextNumber = (int) ($_POST['next_number'] ?? 1);
            $padding = (int) ($_POST['number_padding'] ?? 4);
            if ($name === '' || !preg_match('/^[A-Z0-9_-]{1,20}$/', $prefix)) {
                throw new InvalidArgumentException('Enter a name and a prefix using only letters, numbers, hyphens, or underscores.');
            }
            if ($nextNumber < 1 || $padding < 1 || $padding > 8) {
                throw new InvalidArgumentException('The starting number must be positive and padding must be between 1 and 8.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO asset_tag_prefixes (name, prefix, next_number, number_padding)
                 VALUES (:name, :prefix, :next_number, :number_padding)'
            );
            $stmt->execute([
                'name' => $name,
                'prefix' => $prefix,
                'next_number' => $nextNumber,
                'number_padding' => $padding,
            ]);
            $id = (int) $pdo->lastInsertId();
            audit($pdo, 'tag_prefix', $id, 'tag_prefix.created', 'Created asset tag prefix: ' . $prefix);
            $pdo->commit();
            flash('success', 'Asset tag prefix added.');
            redirect('index.php?page=settings');
        }

        if ($action === 'toggle_prefix') {
            require_privilege('settings.manage');
            $prefixId = (int) ($_POST['prefix_id'] ?? 0);
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT id, name, prefix, is_active FROM asset_tag_prefixes WHERE id=:id FOR UPDATE');
            $find->execute(['id' => $prefixId]);
            $prefix = $find->fetch();
            if (!$prefix) {
                throw new InvalidArgumentException('Asset tag prefix not found.');
            }
            $newActive = (int) !$prefix['is_active'];
            if (!$newActive && (int) $pdo->query('SELECT COUNT(*) FROM asset_tag_prefixes WHERE is_active=1')->fetchColumn() <= 1) {
                throw new InvalidArgumentException('At least one asset tag prefix must remain active.');
            }
            $update = $pdo->prepare('UPDATE asset_tag_prefixes SET is_active=:active WHERE id=:id');
            $update->execute(['active' => $newActive, 'id' => $prefixId]);
            audit(
                $pdo,
                'tag_prefix',
                $prefixId,
                'tag_prefix.status_changed',
                ($newActive ? 'Activated ' : 'Deactivated ') . 'asset tag prefix: ' . $prefix['prefix']
            );
            $pdo->commit();
            flash('success', 'Asset tag prefix ' . ($newActive ? 'activated.' : 'deactivated.'));
            redirect('index.php?page=settings');
        }

        if ($action === 'request_bad_asset') {
            require_privilege('assets.bad_request');
            $assetId = (int) ($_POST['asset_id'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if ($assetId < 1 || $reason === '' || strlen($reason) > 1000) {
                throw new InvalidArgumentException('Provide a reason of 1 to 1000 characters.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT id, asset_tag, status FROM assets WHERE id=:id FOR UPDATE');
            $find->execute(['id' => $assetId]);
            $asset = $find->fetch();
            if (!$asset || in_array($asset['status'], ['Bad', 'Retired'], true)) {
                throw new InvalidArgumentException('This asset cannot be submitted for bad-condition review.');
            }
            $pending = $pdo->prepare('SELECT id FROM bad_asset_requests WHERE asset_id=:id AND status="Pending" LIMIT 1 FOR UPDATE');
            $pending->execute(['id' => $assetId]);
            if ($pending->fetch()) {
                throw new InvalidArgumentException('This asset already has a pending review request.');
            }
            $insert = $pdo->prepare(
                'INSERT INTO bad_asset_requests (asset_id, requested_by, reason)
                 VALUES (:asset_id, :requested_by, :reason)'
            );
            $insert->execute([
                'asset_id' => $assetId,
                'requested_by' => current_user()['id'],
                'reason' => $reason,
            ]);
            $requestId = (int) $pdo->lastInsertId();
            audit($pdo, 'bad_request', $requestId, 'bad_request.created', 'Requested bad-condition review for ' . $asset['asset_tag'], ['reason' => $reason]);
            $pdo->commit();
            flash('success', 'Bad-condition approval request submitted.');
            redirect('index.php?page=asset_condition_review&id=' . $assetId);
        }

        if ($action === 'review_bad_request') {
            require_privilege('assets.bad_approve');
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['decision_note'] ?? ''));
            if ($requestId < 1 || !in_array($decision, ['Approved', 'Rejected'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose an approval decision and use no more than 1000 characters for the note.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT * FROM bad_asset_requests WHERE id=:id');
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request || $request['status'] !== 'Pending') {
                throw new InvalidArgumentException('This request has already been reviewed or no longer exists.');
            }
            if ((int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()) {
                throw new InvalidArgumentException('You cannot approve or reject a request you initiated.');
            }
            $assetStmt = $pdo->prepare('SELECT id, asset_tag, status FROM assets WHERE id=:id FOR UPDATE');
            $assetStmt->execute(['id' => $request['asset_id']]);
            $asset = $assetStmt->fetch();
            if (!$asset || in_array($asset['status'], ['Bad', 'Retired'], true)) {
                throw new InvalidArgumentException('This asset can no longer be reviewed.');
            }
            $lockRequest = $pdo->prepare('SELECT status, requested_by FROM bad_asset_requests WHERE id=:id FOR UPDATE');
            $lockRequest->execute(['id' => $requestId]);
            $lockedRequest = $lockRequest->fetch();
            if (!$lockedRequest || $lockedRequest['status'] !== 'Pending') {
                throw new InvalidArgumentException('This request has already been reviewed.');
            }
            if ((int) $lockedRequest['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()) {
                throw new InvalidArgumentException('You cannot approve or reject a request you initiated.');
            }
            $update = $pdo->prepare(
                'UPDATE bad_asset_requests SET status=:status, reviewed_by=:reviewed_by,
                 decision_note=:decision_note, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id'
            );
            $update->execute([
                'status' => $decision,
                'reviewed_by' => current_user()['id'],
                'decision_note' => $note !== '' ? $note : null,
                'id' => $requestId,
            ]);
            if ($decision === 'Approved') {
                $markBad = $pdo->prepare('UPDATE assets SET status="Bad", person_id=NULL WHERE id=:id');
                $markBad->execute(['id' => $asset['id']]);
                audit(
                    $pdo,
                    'asset',
                    (int) $asset['id'],
                    'asset.marked_bad',
                    'Approved bad condition for ' . $asset['asset_tag'],
                    ['before' => ['status' => $asset['status']], 'after' => ['status' => 'Bad', 'person_id' => null]]
                );
            }
            audit(
                $pdo,
                'bad_request',
                $requestId,
                'bad_request.' . strtolower($decision),
                $decision . ' bad-condition request for ' . $asset['asset_tag'],
                ['decision_note' => $note]
            );
            $pdo->commit();
            flash('success', 'Request ' . strtolower($decision) . '.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'review_department_request') {
            require_privilege('departments.approve');
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['decision_note'] ?? ''));
            if ($requestId < 1 || !in_array($decision, ['Approved', 'Rejected'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose a decision and keep the note within 1000 characters.');
            }
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT r.*, from_location.name AS from_location_name, to_location.name AS to_location_name FROM department_change_requests r LEFT JOIN locations from_location ON from_location.id=r.from_location_id JOIN locations to_location ON to_location.id=r.to_location_id WHERE r.id=:id FOR UPDATE');
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request || $request['status'] !== 'Pending') {
                throw new InvalidArgumentException('This department request is no longer pending.');
            }
            if ((int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()) {
                throw new InvalidArgumentException('You cannot review a department request you submitted.');
            }
            if ($decision === 'Approved') {
                if (!(int) $pdo->query('SELECT is_active FROM locations WHERE id=' . (int) $request['to_location_id'] . ' FOR UPDATE')->fetchColumn()) {
                    throw new InvalidArgumentException('The requested location is inactive. Reject this request and choose an active location.');
                }
                $departmentIdToExclude = (int) ($request['department_id'] ?? 0);
                if ($departmentIdToExclude > 0) {
                    $duplicate = $pdo->prepare('SELECT id FROM departments WHERE location_id=:location_id AND LOWER(name)=LOWER(:name) AND id<>:department_id LIMIT 1');
                    $duplicate->execute(['location_id' => $request['to_location_id'], 'name' => $request['name'], 'department_id' => $departmentIdToExclude]);
                } else {
                    $duplicate = $pdo->prepare('SELECT id FROM departments WHERE location_id=:location_id AND LOWER(name)=LOWER(:name) LIMIT 1');
                    $duplicate->execute(['location_id' => $request['to_location_id'], 'name' => $request['name']]);
                }
                if ($duplicate->fetch()) {
                    throw new InvalidArgumentException('A department with this name already exists at the requested location. Reject this request.');
                }
                if ($request['request_type'] === 'Create') {
                    $create = $pdo->prepare('INSERT INTO departments (location_id, name, created_by, approved_by, approved_at, created_at) VALUES (:location_id, :name, :created_by, :approved_by, CURRENT_TIMESTAMP, :created_at)');
                    $create->execute(['location_id' => $request['to_location_id'], 'name' => $request['name'], 'created_by' => $request['requested_by'], 'approved_by' => current_user()['id'], 'created_at' => $request['created_at']]);
                    $departmentId = (int) $pdo->lastInsertId();
                    audit($pdo, 'department', $departmentId, 'department.created', 'Approved and created department: ' . $request['name'], ['request_id' => $requestId, 'created_by' => $request['requested_by'], 'approved_by' => current_user()['id'], 'created_at' => $request['created_at'], 'approved_at' => date(DATE_ATOM), 'location' => $request['to_location_name'], 'reason' => $request['reason']]);
                } else {
                    $departmentStmt = $pdo->prepare('SELECT id, name, location_id FROM departments WHERE id=:id FOR UPDATE');
                    $departmentStmt->execute(['id' => $request['department_id']]);
                    $department = $departmentStmt->fetch();
                    if (!$department || (int) $department['location_id'] !== (int) $request['from_location_id']) {
                        throw new InvalidArgumentException('The department location has changed since this request. Reject this outdated request.');
                    }
                    $move = $pdo->prepare('UPDATE departments SET location_id=:location_id WHERE id=:id');
                    $move->execute(['location_id' => $request['to_location_id'], 'id' => $department['id']]);
                    $departmentId = (int) $department['id'];
                    audit($pdo, 'department', $departmentId, 'department.location_changed', 'Approved location move for department: ' . $department['name'], ['request_id' => $requestId, 'before' => ['location_id' => $request['from_location_id'], 'location' => $request['from_location_name']], 'after' => ['location_id' => $request['to_location_id'], 'location' => $request['to_location_name']], 'requested_by' => $request['requested_by'], 'approved_by' => current_user()['id'], 'reason' => $request['reason']]);
                }
            }
            $update = $pdo->prepare('UPDATE department_change_requests SET status=:status, reviewed_by=:reviewed_by, decision_note=:decision_note, reviewed_at=CURRENT_TIMESTAMP WHERE id=:id');
            $update->execute(['status' => $decision, 'reviewed_by' => current_user()['id'], 'decision_note' => $note ?: null, 'id' => $requestId]);
            audit($pdo, 'department_request', $requestId, 'department_request.' . strtolower($decision), $decision . ' department ' . strtolower($request['request_type']) . ' request: ' . $request['name'], ['department_id' => $request['department_id'], 'name' => $request['name'], 'from_location' => $request['from_location_name'], 'to_location' => $request['to_location_name'], 'requested_by' => $request['requested_by'], 'reviewed_by' => current_user()['id'], 'reason' => $request['reason'], 'decision_note' => $note]);
            $pdo->commit();
            flash('success', 'Department request ' . strtolower($decision) . '.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'review_location_request') {
            require_privilege('locations.approve');
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $note = trim((string) ($_POST['decision_note'] ?? ''));
            if ($requestId < 1 || !in_array($decision, ['Approved', 'Rejected'], true) || strlen($note) > 1000) {
                throw new InvalidArgumentException('Choose a decision and use no more than 1000 characters for the note.');
            }

            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT * FROM location_change_requests WHERE id=:id FOR UPDATE');
            $find->execute(['id' => $requestId]);
            $request = $find->fetch();
            if (!$request || $request['status'] !== 'Pending') {
                throw new InvalidArgumentException('This location request has already been reviewed or no longer exists.');
            }
            if ((int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()) {
                throw new InvalidArgumentException('You cannot review a location request you initiated.');
            }

            $locationId = (int) ($request['location_id'] ?? 0);
            if ($decision === 'Approved' && $request['request_type'] === 'Create') {
                $existing = $pdo->prepare('SELECT id FROM locations WHERE name=:name LIMIT 1 FOR UPDATE');
                $existing->execute(['name' => $request['name']]);
                if ($existing->fetch()) {
                    throw new InvalidArgumentException('A location with this name already exists. Reject this request or ask for a different name.');
                }
                $insert = $pdo->prepare('INSERT INTO locations (name, details) VALUES (:name, :details)');
                $insert->execute(['name' => $request['name'], 'details' => $request['details']]);
                $locationId = (int) $pdo->lastInsertId();
                audit(
                    $pdo,
                    'location',
                    $locationId,
                    'location.created',
                    'Approved and created location: ' . $request['name'],
                    ['request_id' => $requestId, 'details' => $request['details']]
                );
            } elseif ($decision === 'Approved') {
                $locationStmt = $pdo->prepare('SELECT id, name, is_active FROM locations WHERE id=:id FOR UPDATE');
                $locationStmt->execute(['id' => $locationId]);
                $location = $locationStmt->fetch();
                if (!$location) {
                    throw new InvalidArgumentException('The location in this request no longer exists.');
                }
                $targetActive = $request['request_type'] === 'Activate' ? 1 : 0;
                if ((int) $location['is_active'] === $targetActive) {
                    throw new InvalidArgumentException('The location already has the requested status. Reject this stale request.');
                }
                $updateLocation = $pdo->prepare('UPDATE locations SET is_active=:is_active WHERE id=:id');
                $updateLocation->execute(['is_active' => $targetActive, 'id' => $locationId]);
                audit(
                    $pdo,
                    'location',
                    $locationId,
                    'location.status_changed',
                    'Approved ' . strtolower($request['request_type']) . ' for location: ' . $location['name'],
                    [
                        'before' => ['is_active' => (int) $location['is_active']],
                        'after' => ['is_active' => $targetActive],
                        'request_id' => $requestId,
                    ]
                );
            }

            $updateRequest = $pdo->prepare(
                'UPDATE location_change_requests SET location_id=:location_id, status=:status,
                 reviewed_by=:reviewed_by, decision_note=:decision_note, reviewed_at=CURRENT_TIMESTAMP
                 WHERE id=:id'
            );
            $updateRequest->execute([
                'location_id' => $locationId > 0 ? $locationId : null,
                'status' => $decision,
                'reviewed_by' => current_user()['id'],
                'decision_note' => $note !== '' ? $note : null,
                'id' => $requestId,
            ]);
            audit(
                $pdo,
                'location_request',
                $requestId,
                'location_request.' . strtolower($decision),
                $decision . ' location request: ' . $request['name'],
                ['request_type' => $request['request_type'], 'decision_note' => $note]
            );
            $pdo->commit();
            flash('success', 'Location request ' . strtolower($decision) . '.');
            redirect('index.php?page=approvals');
        }

        if ($action === 'toggle_active') {
            $type = (string) ($_POST['type'] ?? '');
            $id = (int) ($_POST['id'] ?? 0);
            $tables = [
                'location' => ['locations', 'Location', 'locations.manage'],
                'department' => ['departments', 'Department', 'locations.manage'],
                'person' => ['people', 'Person', 'people.manage'],
                'user' => ['users', 'User', 'users.manage'],
            ];
            if (!isset($tables[$type]) || $id < 1) {
                throw new InvalidArgumentException('Choose a valid record.');
            }
            if ($type === 'user' && $id === (int) current_user()['id']) {
                throw new InvalidArgumentException('You cannot deactivate your own account.');
            }
            [$table, $label, $permission] = $tables[$type];
            require_privilege($permission);
            $find = $pdo->prepare("SELECT id, name, is_active FROM {$table} WHERE id = :id");
            $find->execute(['id' => $id]);
            $record = $find->fetch();
            if (!$record) {
                throw new InvalidArgumentException($label . ' not found.');
            }
            $pdo->beginTransaction();
            $newActive = (int) !$record['is_active'];
            if ($type === 'location') {
                $requestType = $newActive ? 'Activate' : 'Deactivate';
                $pending = $pdo->prepare(
                    'SELECT id FROM location_change_requests
                     WHERE location_id=:location_id AND status="Pending"
                     LIMIT 1 FOR UPDATE'
                );
                $pending->execute(['location_id' => $id]);
                if ($pending->fetch()) {
                    throw new InvalidArgumentException('A matching location change is already awaiting approval.');
                }
                $request = $pdo->prepare(
                    'INSERT INTO location_change_requests (request_type, location_id, name, details, requested_by)
                     SELECT :request_type, id, name, details, :requested_by FROM locations WHERE id=:location_id'
                );
                $request->execute([
                    'request_type' => $requestType,
                    'requested_by' => current_user()['id'],
                    'location_id' => $id,
                ]);
                $requestId = (int) $pdo->lastInsertId();
                audit(
                    $pdo,
                    'location_request',
                    $requestId,
                    'location.requested_' . strtolower($requestType),
                    'Requested ' . strtolower($requestType) . ' location: ' . $record['name']
                );
                $pdo->commit();
                flash('success', 'Location ' . strtolower($requestType) . ' request sent for approval.');
                redirect('index.php?page=locations');
            }
            $update = $pdo->prepare("UPDATE {$table} SET is_active = :active WHERE id = :id");
            $update->execute(['active' => $newActive, 'id' => $id]);
            audit($pdo, $type, $id, $type . '.status_changed', ($newActive ? 'Activated ' : 'Deactivated ') . $label . ': ' . $record['name']);
            $pdo->commit();
            flash('success', $label . ($newActive ? ' activated.' : ' deactivated.'));
            redirect('index.php?page=' . ['location' => 'locations', 'department' => 'locations', 'person' => 'people', 'user' => 'users'][$type]);
        }

        throw new InvalidArgumentException('Unknown action.');
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', $exception->getMessage());
        $fallback = (string) ($_POST['return_page'] ?? (!empty($_POST['asset_id']) ? 'asset' : (!empty($_POST['session_id']) ? 'stocktakes' : 'assets')));
        $allowed = ['dashboard', 'assets', 'asset', 'asset_assignment', 'asset_maintenance_request', 'asset_purchase_request', 'asset_disposal', 'asset_maintenance_history', 'asset_request_history', 'asset_condition_review', 'asset_category_request', 'asset_form', 'locations', 'people', 'users', 'roles', 'settings', 'categories', 'approvals', 'stocktakes'];
        $target = 'index.php?page=' . (in_array($fallback, $allowed, true) ? $fallback : 'assets');
        if ($fallback === 'asset_form' && (int) ($_POST['id'] ?? 0) > 0) {
            $target .= '&id=' . (int) $_POST['id'];
        } elseif (($fallback === 'asset' || str_starts_with($fallback, 'asset_')) && (int) ($_POST['asset_id'] ?? 0) > 0) {
            $target .= '&id=' . (int) $_POST['asset_id'];
        } elseif ($fallback === 'stocktakes' && (int) ($_POST['session_id'] ?? 0) > 0) {
            $target .= '&id=' . (int) $_POST['session_id'];
        }
        redirect($target);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($exception->getMessage());
        $driverErrorCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($driverErrorCode === 1062) {
            flash('error', 'A record with those details already exists. Check the department name and location.');
        } elseif ((string) $exception->getCode() === '23000') {
            flash('error', 'The change conflicts with existing linked data. Review the department and location details and try again.');
        } else {
            flash('error', 'The change could not be saved because of a database error. Please try again.');
        }
        $fallback = (string) ($_POST['return_page'] ?? (!empty($_POST['asset_id']) ? 'asset' : (!empty($_POST['session_id']) ? 'stocktakes' : 'assets')));
        $allowed = ['dashboard', 'assets', 'asset', 'asset_assignment', 'asset_maintenance_request', 'asset_purchase_request', 'asset_disposal', 'asset_maintenance_history', 'asset_request_history', 'asset_condition_review', 'asset_category_request', 'asset_form', 'locations', 'people', 'users', 'roles', 'settings', 'categories', 'approvals', 'stocktakes'];
        $target = 'index.php?page=' . (in_array($fallback, $allowed, true) ? $fallback : 'assets');
        if ($fallback === 'asset_form' && (int) ($_POST['id'] ?? 0) > 0) {
            $target .= '&id=' . (int) $_POST['id'];
        } elseif (($fallback === 'asset' || str_starts_with($fallback, 'asset_')) && (int) ($_POST['asset_id'] ?? 0) > 0) {
            $target .= '&id=' . (int) $_POST['asset_id'];
        } elseif ($fallback === 'stocktakes' && (int) ($_POST['session_id'] ?? 0) > 0) {
            $target .= '&id=' . (int) $_POST['session_id'];
        }
        redirect($target);
    }
}

if (in_array($page, ['reports', 'report'], true) && ($_GET['export'] ?? '') === 'csv') {
    $report = (string) ($_GET['report'] ?? 'assets');
    if (!isset($reportCatalog[$report])) {
        http_response_code(400);
        exit('Unknown report.');
    }
    require_privilege($reportCatalog[$report]['privilege']);
    $definitions = [
        'assets' => ['Asset register', 'SELECT a.asset_tag AS `Asset tag`, a.name AS `Name`, a.category AS `Category`, a.serial_number AS `Serial number`, l.name AS `Location`, p.name AS `Assigned person`, d.name AS `Department`, a.status AS `Status`, a.purchase_date AS `Purchase date`, a.supplier_name AS `Supplier`, a.purchase_order AS `Purchase order`, a.purchase_cost AS `Purchase cost`, a.warranty_expiry AS `Warranty expiry`, a.useful_life_months AS `Useful life months`, a.created_at AS `Created at`, a.updated_at AS `Updated at` FROM assets a JOIN locations l ON l.id=a.location_id LEFT JOIN people p ON p.id=a.person_id LEFT JOIN departments d ON d.id=p.department_id'],
        'warranties' => ['Warranty register', 'SELECT a.asset_tag AS `Asset tag`, a.name AS `Asset`, a.category AS `Category`, l.name AS `Location`, p.name AS `Assigned person`, a.supplier_name AS `Supplier`, a.purchase_order AS `Purchase order`, a.warranty_expiry AS `Warranty expiry`, DATEDIFF(a.warranty_expiry, CURDATE()) AS `Days remaining` FROM assets a JOIN locations l ON l.id=a.location_id LEFT JOIN people p ON p.id=a.person_id'],
        'maintenance' => ['Maintenance history', 'SELECT a.asset_tag AS `Asset tag`, a.name AS `Asset`, m.issue_description AS `Issue`, m.vendor_name AS `Vendor`, m.status AS `Status`, m.opened_at AS `Opened at`, m.completed_at AS `Completed at`, m.cost AS `Cost`, u.name AS `Reported by`, m.notes AS `Notes` FROM maintenance_records m JOIN assets a ON a.id=m.asset_id LEFT JOIN users u ON u.id=m.reported_by'],
        'assignments' => ['Assignment history', 'SELECT a.asset_tag AS `Asset tag`, a.name AS `Asset`, oldp.name AS `Previous person`, newp.name AS `New person`, oldl.name AS `Previous location`, newl.name AS `New location`, u.name AS `Changed by`, h.notes AS `Notes`, h.created_at AS `Changed at` FROM asset_assignment_history h JOIN assets a ON a.id=h.asset_id LEFT JOIN people oldp ON oldp.id=h.old_person_id LEFT JOIN people newp ON newp.id=h.new_person_id LEFT JOIN locations oldl ON oldl.id=h.old_location_id LEFT JOIN locations newl ON newl.id=h.new_location_id LEFT JOIN users u ON u.id=h.changed_by'],
        'stocktakes' => ['Stocktake results', 'SELECT s.name AS `Stocktake`, s.status AS `Session status`, a.asset_tag AS `Asset tag`, a.name AS `Asset`, expected.name AS `Expected location`, observed.name AS `Observed location`, i.verified AS `Verified`, checker.name AS `Checked by`, i.checked_at AS `Checked at`, i.notes AS `Notes` FROM stocktake_items i JOIN stocktake_sessions s ON s.id=i.session_id JOIN assets a ON a.id=i.asset_id LEFT JOIN locations expected ON expected.id=i.expected_location_id LEFT JOIN locations observed ON observed.id=i.observed_location_id LEFT JOIN users checker ON checker.id=i.checked_by'],
        'department_transfers' => ['Department asset transfers', 'SELECT CONCAT("TRF-", YEAR(t.initiated_at), "-", LPAD(t.id, 6, "0")) AS `Transfer note`, a.asset_tag AS `Asset tag`, a.name AS `Asset`, t.reason AS `Reason for sending`, sender.name AS `Sent by`, initiator.name AS `Initiated by account`, source.name AS `Source location`, d.name AS `Destination department`, destination.name AS `Destination location`, t.initiated_at AS `Date initiated`, CASE WHEN t.status="Accepted" THEN receiver.name ELSE NULL END AS `Received by`, t.received_at AS `Time received`, decision_user.name AS `Decision by`, t.responded_at AS `Decision time`, t.status AS `Transfer status`, t.asset_status_at_initiation AS `Asset status at initiation`, a.status AS `Current asset status`, t.response_note AS `Response / cancellation note` FROM department_asset_transfers t JOIN assets a ON a.id=t.asset_id JOIN people sender ON sender.id=t.from_person_id JOIN users initiator ON initiator.id=t.requested_by LEFT JOIN locations source ON source.id=t.source_location_id JOIN departments d ON d.id=t.destination_department_id LEFT JOIN locations destination ON destination.id=d.location_id LEFT JOIN users receiver ON receiver.id=t.responded_by LEFT JOIN users decision_user ON decision_user.id=t.responded_by'],
    ];
    if (!isset($definitions[$report])) {
        http_response_code(400);
        exit('Unknown report.');
    }
    [$reportName, $sql] = $definitions[$report];
    $conditions = [];
    $params = [];
    if (in_array($report, ['assets', 'warranties'], true)) {
        $statusFilter = (string) ($_GET['status'] ?? '');
        if (in_array($statusFilter, ['In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad'], true)) {
            $conditions[] = 'a.status=:status';
            $params['status'] = $statusFilter;
        }
        $locationFilter = (int) ($_GET['location_id'] ?? 0);
        if ($locationFilter > 0) {
            $conditions[] = 'a.location_id=:location_id';
            $params['location_id'] = $locationFilter;
        }
        if ($report === 'warranties' && ($_GET['warranty_state'] ?? '') === 'expired') {
            $conditions[] = 'a.warranty_expiry<CURDATE()';
        } elseif ($report === 'warranties' && ($_GET['warranty_state'] ?? '') === 'upcoming') {
            $conditions[] = 'a.warranty_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)';
        }
        if ($report === 'warranties') {
            $conditions[] = 'a.warranty_expiry IS NOT NULL';
        }
    }
    if ($report === 'department_transfers') {
        $transferStatus = (string) ($_GET['status'] ?? '');
        if (in_array($transferStatus, ['Pending', 'Accepted', 'Declined', 'Cancelled'], true)) { $conditions[] = 't.status=:transfer_status'; $params['transfer_status'] = $transferStatus; }
        $destinationId = (int) ($_GET['department_id'] ?? 0);
        if ($destinationId > 0) { $conditions[] = 't.destination_department_id=:destination_department'; $params['destination_department'] = $destinationId; }
        $searchText = trim((string) ($_GET['q'] ?? ''));
        if ($searchText !== '') { $conditions[] = '(CONCAT("TRF-", YEAR(t.initiated_at), "-", LPAD(t.id, 6, "0")) LIKE :transfer_note OR a.asset_tag LIKE :transfer_tag OR a.name LIKE :transfer_asset OR sender.name LIKE :transfer_sender OR d.name LIKE :transfer_destination OR t.reason LIKE :transfer_reason)'; foreach (['transfer_note','transfer_tag','transfer_asset','transfer_sender','transfer_destination','transfer_reason'] as $key) { $params[$key] = '%' . $searchText . '%'; } }
    }
    $reportDateColumns = ['assets' => 'a.created_at', 'warranties' => 'a.warranty_expiry', 'maintenance' => 'm.opened_at', 'assignments' => 'h.created_at', 'stocktakes' => 's.created_at', 'department_transfers' => 't.initiated_at'];
    $reportUsesDailyHistory = in_array($report, ['maintenance', 'assignments', 'stocktakes', 'department_transfers'], true);
    $defaultReportDate = $reportUsesDailyHistory ? date('Y-m-d') : '';
    $fromDate = (string) ($_GET['from'] ?? $defaultReportDate);
    $toDate = (string) ($_GET['to'] ?? $defaultReportDate);
    $dateColumn = $reportDateColumns[$report];
    if ($fromDate !== '' && DateTime::createFromFormat('!Y-m-d', $fromDate)) {
        $conditions[] = $dateColumn . '>=:date_from';
        $params['date_from'] = $fromDate . ' 00:00:00';
    }
    if ($toDate !== '' && DateTime::createFromFormat('!Y-m-d', $toDate)) {
        $conditions[] = $dateColumn . '<:date_to';
        $params['date_to'] = date('Y-m-d H:i:s', strtotime($toDate . ' +1 day'));
    }
    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY ' . match ($report) { 'assets', 'warranties' => 'a.asset_tag', 'maintenance' => 'm.opened_at DESC', 'assignments' => 'h.created_at DESC', 'stocktakes' => 's.created_at DESC', 'department_transfers' => 't.initiated_at DESC' };
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $filename = 'assettrack-' . $report . '-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'wb');
    fwrite($output, "\xEF\xBB\xBF");
    $firstReportRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($firstReportRow !== false) {
        fputcsv($output, array_keys($firstReportRow));
        do {
            $row = $firstReportRow;
            $safeRow = array_map(static function ($value) {
                $value = (string) ($value ?? '');
                return preg_match('/^[=+@\-]/', $value) ? "'" . $value : $value;
            }, array_values($row));
            fputcsv($output, $safeRow);
            $firstReportRow = $stmt->fetch(PDO::FETCH_ASSOC);
        } while ($firstReportRow !== false);
    } else {
        fputcsv($output, ['No matching records']);
    }
    fclose($output);
    exit;
}

$title = $titles[$page] ?? 'Not found';
page_header($title);

if (!isset($titles[$page])) {
    http_response_code(404);
    echo '<section class="panel panel-body"><h1>Page not found</h1><p><a href="index.php">Return to dashboard</a></p></section>';
} elseif ($page === 'welcome') {
    ?><section class="panel welcome-panel"><div class="panel-body"><span class="eyebrow">SIGN-IN COMPLETE</span><span class="welcome-mark" aria-hidden="true">✓</span><h1>Welcome, <?= e(current_user()['name']) ?></h1><p class="subtitle">Your Google account is connected to AssetTrack and your account is active.</p><div class="welcome-role-note"><strong>Your assigned role</strong><span><?= e(current_user()['role']) ?></span><small>Your menu and workspace access follow the permissions assigned to this role.</small></div><a class="button" href="index.php">Continue to your workspace <span aria-hidden="true">→</span></a></div></section><?php
} elseif ($page === 'standby') {
    ?><section class="panel welcome-panel standby-panel"><div class="panel-body"><span class="eyebrow">WORKSPACE ACCESS</span><span class="welcome-mark standby-mark" aria-hidden="true">…</span><h1>Your workspace is being set up</h1><p class="subtitle">Your account is signed in, but it does not have dashboard access yet.</p><div class="welcome-role-note"><strong>Current role</strong><span><?= e(current_user()['role']) ?></span><small>Ask an administrator to assign the workspace permissions you need. Your role controls which pages appear in your menu.</small></div><a class="button secondary" href="logout.php">Sign out</a></div></section><?php
} elseif ($page === 'dashboard' && !has_privilege('assets.view') && $dashboardPersonId > 0) {
    render_custodian_dashboard($pdo, $dashboardPersonId);
} elseif ($page === 'dashboard') {
    $statusCounts = array_fill_keys(['In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad'], 0);
    foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM assets GROUP BY status')->fetchAll() as $row) {
        $statusCounts[$row['status']] = (int) $row['total'];
    }
    $activeAssetTotal = array_sum($statusCounts) - $statusCounts['Retired'];
    $stats = [
        ['All assets', $activeAssetTotal, 'index.php?page=assets', '◫', 'assets'],
        ['Assigned', $statusCounts['Assigned'], 'index.php?page=assets&status=Assigned', '↗', 'assigned'],
        ['In repair', $statusCounts['In Repair'], 'index.php?page=assets&status=In+Repair', '⚒', 'repair'],
        ['Bad condition', $statusCounts['Bad'], 'index.php?page=assets&status=Bad', '!', 'bad'],
        ['Locations', (int) $pdo->query('SELECT COUNT(*) FROM locations WHERE is_active = 1')->fetchColumn(), 'index.php?page=locations', '⌖', 'locations'],
    ];
    $recentAssetTotal = (int) $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
    $recentAssetPage = pagination_state($recentAssetTotal, 'dashboard_assets', 7);
    $recentAssetsStmt = $pdo->prepare(
        'SELECT a.id, a.asset_tag, a.name, a.status, l.name AS location_name, p.name AS person_name
         FROM assets a JOIN locations l ON l.id=a.location_id LEFT JOIN people p ON p.id=a.person_id
         ORDER BY a.updated_at DESC LIMIT ' . $recentAssetPage['per_page'] . ' OFFSET ' . $recentAssetPage['offset']
    );
    $recentAssetsStmt->execute();
    $recentAssets = $recentAssetsStmt->fetchAll();
    $recentActivity = has_privilege('audit.view') ? $pdo->query(
        'SELECT al.*, u.name AS actor_name FROM audit_log al LEFT JOIN users u ON u.id=al.actor_id ORDER BY al.created_at DESC LIMIT 6'
    )->fetchAll() : [];
    $pendingApprovals = has_privilege('assets.bad_approve')
        ? (int) $pdo->query('SELECT COUNT(*) FROM bad_asset_requests WHERE status="Pending"')->fetchColumn()
        : 0;
    $pendingLocationApprovals = has_privilege('locations.approve')
        ? (int) $pdo->query('SELECT COUNT(*) FROM location_change_requests WHERE status="Pending"')->fetchColumn()
        : 0;
    $reminderCounts = $pdo->query('SELECT SUM(CASE WHEN warranty_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS warranty_soon, SUM(CASE WHEN warranty_expiry<CURDATE() THEN 1 ELSE 0 END) AS warranty_expired FROM assets WHERE status<>"Retired"')->fetch() ?: ['warranty_soon' => 0, 'warranty_expired' => 0];
    $staleMaintenance = (int) $pdo->query('SELECT COUNT(*) FROM maintenance_records WHERE status IN ("Open", "In Progress") AND opened_at < DATE_SUB(NOW(), INTERVAL 14 DAY)')->fetchColumn();
    ?>
    <section class="dashboard-hero"><div class="hero-copy"><span class="eyebrow">ASSETTRACK · WORKSPACE</span><h1>Your equipment,<br><span>all in one place.</span></h1><p>See what’s in use, where it lives, and what needs attention.</p><form class="dashboard-search" method="get" action="index.php"><input type="hidden" name="page" value="assets"><input name="q" aria-label="Search assets" placeholder="Search by tag, name, serial, or assignee"><button type="submit">Search assets <span aria-hidden="true">→</span></button></form></div><div class="hero-art" aria-hidden="true"><svg viewBox="0 0 340 250" role="presentation"><circle cx="180" cy="125" r="105" fill="#e5f5e8"/><circle cx="180" cy="125" r="77" fill="#c9ebd0"/><rect x="93" y="83" width="139" height="96" rx="13" fill="#fff"/><rect x="106" y="97" width="112" height="55" rx="7" fill="#eaf5ed"/><path d="M130 132v-15h14v15m8 0v-25h14v25m8 0v-18h14v18" fill="none" stroke="#16803c" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/><path d="M83 179h159l-13 14H96z" fill="#16803c"/><circle cx="255" cy="78" r="26" fill="#fff"/><path d="m246 78 6 6 12-14" fill="none" stroke="#16803c" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><rect x="66" y="59" width="36" height="36" rx="11" fill="#fff"/><path d="M78 77h12m-6-6v12" stroke="#16803c" stroke-width="3" stroke-linecap="round"/></svg><span class="hero-art-caption">A clearer view of your inventory</span></div></section>
    <?php if ($dashboardPersonId): ?><?php render_custodian_dashboard($pdo, $dashboardPersonId, false); ?><?php endif; ?>
    <?php if (has_privilege('assets.bad_approve') || has_privilege('locations.approve')): ?><a class="approval-summary" href="index.php?page=approvals"><span class="approval-summary-icon" aria-hidden="true">✓</span><span class="approval-summary-copy"><strong>Review requests</strong><small><?= e($pendingApprovals) ?> bad-condition · <?= e($pendingLocationApprovals) ?> location</small></span><span class="approval-summary-action">Open approvals <b aria-hidden="true">→</b></span></a><?php endif; ?>
    <?php if ((int) $reminderCounts['warranty_soon'] + (int) $reminderCounts['warranty_expired'] + $staleMaintenance > 0): ?><section class="reminder-strip"><span class="reminder-icon" aria-hidden="true">◷</span><div><strong>Needs attention</strong><small><?= e($reminderCounts['warranty_soon']) ?> warranties expiring within 30 days · <?= e($reminderCounts['warranty_expired']) ?> expired · <?= e($staleMaintenance) ?> maintenance cases open over 14 days</small></div><a href="index.php?page=reports">Review reports →</a></section><?php endif; ?>
    <section class="stats">
        <?php foreach ($stats as [$label, $value, $href, $icon, $tone]): ?><a class="stat stat-link stat-<?= e($tone) ?>" href="<?= e($href) ?>"><span class="stat-icon" aria-hidden="true"><?= e($icon) ?></span><div class="stat-label"><?= e($label) ?></div><div class="stat-number"><?= e($value) ?></div><span class="stat-hint">View records <b aria-hidden="true">→</b></span></a><?php endforeach; ?>
    </section>
    <section class="panel analysis-panel"><div class="panel-head"><div><span class="eyebrow">INVENTORY HEALTH</span><h2>Asset status</h2></div><a href="index.php?page=assets">Explore register <span aria-hidden="true">→</span></a></div><div class="analysis-body"><div class="status-stack" role="img" aria-label="Asset status distribution: <?= e($statusCounts['In Stock']) ?> in stock, <?= e($statusCounts['Assigned']) ?> assigned, <?= e($statusCounts['In Repair']) ?> in repair, <?= e($statusCounts['Bad']) ?> bad condition, <?= e($statusCounts['Retired']) ?> retired."><?php $statusTotal = max(1, array_sum($statusCounts)); foreach (['In Stock' => 'stock', 'Assigned' => 'assigned', 'In Repair' => 'repair', 'Bad' => 'bad', 'Retired' => 'retired'] as $statusLabel => $statusClass): ?><span class="status-segment <?= e($statusClass) ?>" style="width:<?= e(($statusCounts[$statusLabel] / $statusTotal) * 100) ?>%"></span><?php endforeach; ?></div><div class="analysis-legend"><?php foreach (['In Stock' => 'stock', 'Assigned' => 'assigned', 'In Repair' => 'repair', 'Bad' => 'bad', 'Retired' => 'retired'] as $statusLabel => $statusClass): ?><div class="legend-item"><i class="legend-dot <?= e($statusClass) ?>"></i><span><?= e($statusLabel) ?></span><strong><?= e($statusCounts[$statusLabel]) ?></strong></div><?php endforeach; ?></div><div class="analysis-note"><span class="analysis-note-mark" aria-hidden="true">↗</span><span><strong><?= e($statusCounts['Assigned']) ?> assets currently assigned</strong><small><?= e($statusCounts['In Repair'] + $statusCounts['Bad']) ?> need attention · <?= e($statusCounts['In Stock']) ?> ready to assign</small></span></div></div></section>
    <div class="grid-two">
        <section class="panel">
            <div class="panel-head"><h2>Recently updated assets</h2><a href="index.php?page=assets">View all</a></div>
            <?php if (!$recentAssets): ?><div class="empty">No assets yet. Add your first asset to get started.</div><?php else: ?>
                <div class="table-wrap"><table><thead><tr><th>Asset</th><th>Location</th><th>Assigned to</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($recentAssets as $asset): ?><tr>
                    <td><a href="index.php?page=asset&id=<?= e($asset['id']) ?>"><strong><?= e($asset['asset_tag']) ?></strong></a><br><span class="muted"><?= e($asset['name']) ?></span></td>
                    <td><?= e($asset['location_name']) ?></td><td><?= e($asset['person_name'] ?: '—') ?></td>
                    <td><span class="badge <?= e(strtolower(str_replace(' ', '-', $asset['status']))) ?>"><?= e($asset['status']) ?></span></td>
                </tr><?php endforeach; ?>
                </tbody></table></div>
                <?php pagination_controls($recentAssetPage, 'dashboard_assets', 'assets'); ?>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?php if (has_privilege('audit.view')): ?><div class="panel-head"><h2>Recent activity</h2><a href="index.php?page=audit">Full log</a></div><?php endif; ?>
            <?php if (!has_privilege('audit.view') || !$recentActivity): ?><div class="empty">Activity will appear here as you manage assets.</div><?php else: ?>
                <div class="panel-body activity">
                    <?php foreach ($recentActivity as $event): ?><div class="activity-item"><strong><?= e($event['summary']) ?></strong><div class="activity-time"><?= e($event['actor_name'] ?: 'System') ?> · <?= e($event['created_at']) ?></div></div><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <?php
} elseif ($page === 'assets') {
    $search = trim((string) ($_GET['q'] ?? ''));
    $status = (string) ($_GET['status'] ?? '');
    $departmentId = (int) ($_GET['department_id'] ?? 0);
    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = '(a.asset_tag LIKE :q_tag OR a.name LIKE :q_name OR a.serial_number LIKE :q_serial OR p.name LIKE :q_person OR d.name LIKE :q_department)';
        $params['q_tag'] = '%' . $search . '%';
        $params['q_name'] = '%' . $search . '%';
        $params['q_serial'] = '%' . $search . '%';
        $params['q_person'] = '%' . $search . '%';
        $params['q_department'] = '%' . $search . '%';
    }
    if (in_array($status, ['In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad'], true)) {
        $where[] = 'a.status = :status';
        $params['status'] = $status;
    }
    if ($departmentId > 0) {
        $where[] = 'p.department_id = :department_id';
        $params['department_id'] = $departmentId;
    }
    $fromSql = ' FROM assets a
            JOIN locations l ON l.id=a.location_id
            LEFT JOIN people p ON p.id=a.person_id
            LEFT JOIN departments d ON d.id=p.department_id
            LEFT JOIN locations dl ON dl.id=d.location_id';
    $countSql = 'SELECT COUNT(*)' . $fromSql;
    if ($where) {
        $countSql .= ' WHERE ' . implode(' AND ', $where);
    }
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $assetPage = pagination_state((int) $countStmt->fetchColumn(), 'assets_page');
    $sql = 'SELECT a.*, l.name AS location_name, p.name AS person_name, d.name AS department_name,
                   dl.name AS department_location
            ' . $fromSql;
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY a.updated_at DESC LIMIT ' . $assetPage['per_page'] . ' OFFSET ' . $assetPage['offset'];
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $assets = $stmt->fetchAll();
    $departmentsStmt = $pdo->prepare(
        'SELECT d.id, d.name, d.is_active, l.name AS location_name
         FROM departments d LEFT JOIN locations l ON l.id=d.location_id
         WHERE d.is_active=1 OR d.id=:department_id
         ORDER BY l.name, d.name'
    );
    $departmentsStmt->execute(['department_id' => $departmentId]);
    $departments = $departmentsStmt->fetchAll();
    ?>
    <div class="page-heading"><div><h1>Assets</h1><p class="subtitle">Search equipment or filter by status and the assigned person's department.</p></div><?php if (has_privilege('assets.manage')): ?><a class="button" href="index.php?page=asset_form">+ Add asset</a><?php endif; ?></div>
    <form class="toolbar" method="get" data-auto-submit>
        <input type="hidden" name="page" value="assets">
        <input name="q" placeholder="Search tag, name, serial, person, department" value="<?= e($search) ?>">
        <select name="status"><option value="">All statuses</option><?php foreach (['In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad'] as $option): ?><option <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select>
        <select name="department_id"><option value="0">All departments</option><?php foreach ($departments as $department): ?><option value="<?= e($department['id']) ?>" <?= $departmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e(($department['location_name'] ?: 'Location not set') . ' — ' . $department['name'] . (!(int) $department['is_active'] ? ' (inactive)' : '')) ?></option><?php endforeach; ?></select>
        <a class="button secondary" href="index.php?page=assets">Clear</a><span class="auto-filter-hint" aria-live="polite">Results update automatically</span>
    </form>
    <section class="panel"><div class="table-wrap"><table data-no-table-tools><thead><tr><th>Asset tag</th><th>Asset</th><th>Location</th><th>Assigned to</th><th>Department</th><th>Status</th></tr></thead><tbody>
        <?php if (!$assets): ?><tr><td colspan="6" class="empty">No matching assets found.</td></tr><?php endif; ?>
        <?php foreach ($assets as $asset): ?><tr>
            <td><a href="index.php?page=asset&id=<?= e($asset['id']) ?>"><strong><?= e($asset['asset_tag']) ?></strong></a></td><td><?= e($asset['name']) ?><br><span class="muted"><?= e($asset['category']) ?></span></td>
            <td><?= e($asset['location_name']) ?></td><td><?= e($asset['person_name'] ?: '—') ?></td><td><?= e($asset['department_name'] ? ($asset['department_location'] ?: 'Location not set') . ' · ' . $asset['department_name'] : '—') ?></td><td><span class="badge <?= e(strtolower(str_replace(' ', '-', $asset['status']))) ?>"><?= e($asset['status']) ?></span></td>
        </tr><?php endforeach; ?>
    </tbody></table></div><?php pagination_controls($assetPage, 'assets_page', 'assets'); ?></section>
    <?php
} elseif ($page === 'asset_form') {
    $id = (int) ($_GET['id'] ?? 0);
    $asset = null;
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM assets WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $asset = $stmt->fetch();
        if (!$asset) {
            echo '<section class="panel panel-body"><h1>Asset not found</h1><a href="index.php?page=assets">Back to assets</a></section>';
            page_footer();
            exit;
        }
    }
    $locationsStmt = $pdo->prepare('SELECT id, name, is_active FROM locations WHERE is_active = 1 OR id = :location_id ORDER BY name');
    $locationsStmt->execute(['location_id' => (int) ($asset['location_id'] ?? 0)]);
    $locations = $locationsStmt->fetchAll();
    $peopleStmt = $pdo->prepare(
        'SELECT p.id, p.name, p.is_active, d.name AS department_name, l.name AS department_location
         FROM people p LEFT JOIN departments d ON d.id=p.department_id
         LEFT JOIN locations l ON l.id=d.location_id
         WHERE p.is_active=1 OR p.id=:person_id ORDER BY l.name, d.name, p.name'
    );
    $peopleStmt->execute(['person_id' => (int) ($asset['person_id'] ?? 0)]);
    $people = $peopleStmt->fetchAll();
    $categoriesStmt = $pdo->prepare('SELECT id, name, is_active FROM asset_categories WHERE is_active=1 OR name=:current_category ORDER BY is_active DESC, name');
    $categoriesStmt->execute(['current_category' => (string) ($asset['category'] ?? '')]);
    $categories = $categoriesStmt->fetchAll();
    $prefixes = $id === 0
        ? $pdo->query('SELECT id, name, prefix, next_number, number_padding FROM asset_tag_prefixes WHERE is_active=1 ORDER BY name')->fetchAll()
        : [];
    $requiredAssetFields = $asset ? [] : asset_required_field_keys();
    $fieldRequired = static fn(string $field): bool => in_array($field, $requiredAssetFields, true);
    ?>
    <div class="page-heading"><div><span class="eyebrow">INVENTORY · ASSET REGISTER</span><h1><?= $asset ? 'Edit asset' : 'Add asset' ?></h1><p class="subtitle">Record the asset identity, ownership, location, and lifecycle details.</p></div><a class="button secondary" href="<?= $asset ? 'index.php?page=asset&id=' . e($id) : 'index.php?page=assets' ?>"><span aria-hidden="true">←</span> <?= $asset ? 'Back to asset' : 'Back to assets' ?></a></div>
    <?php if ($asset && $asset['status'] === 'Bad'): ?><section class="panel panel-body"><h2>Approved bad-condition asset</h2><p>This record is locked after approval. Contact an administrator if it needs correction.</p></section>
    <?php elseif (!$locations): ?><section class="panel panel-body"><p>Add an active location before recording an asset.</p><?php if (has_privilege('locations.manage')): ?><a class="button" href="index.php?page=locations">Add a location</a><?php endif; ?></section>
    <?php elseif (!$asset && !$prefixes): ?><section class="panel panel-body"><p>Add an asset tag prefix in Settings before creating assets.</p><?php if (has_privilege('settings.manage')): ?><a class="button" href="index.php?page=settings">Configure prefixes</a><?php endif; ?></section>
    <?php else: ?>
    <section class="panel panel-body">
        <form method="post" data-track-completion>
            <?= csrf_field() ?><input type="hidden" name="action" value="save_asset"><input type="hidden" name="id" value="<?= e($asset['id'] ?? 0) ?>"><input type="hidden" name="return_page" value="asset_form">
            <div class="form-progress" data-form-progress aria-live="polite">
                <div class="form-progress-copy"><strong>Record completeness</strong><span data-form-progress-message>Complete the required details to finish this record.</span></div>
                <div class="form-progress-meta"><span class="form-progress-track" role="progressbar" aria-label="Required asset details completed" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></span><small data-form-progress-count>0 required details</small></div>
            </div>
            <div class="form-grid">
                <?php if ($asset): ?><div class="field"><label for="asset_tag">Asset tag</label><input id="asset_tag" name="asset_tag" readonly value="<?= e($asset['asset_tag']) ?>"></div>
                <?php else: ?><div class="field"><label for="prefix_id">Asset tag prefix *</label><select id="prefix_id" name="prefix_id" required data-search-placeholder="Choose a prefix"><option value="">Choose prefix</option><?php foreach ($prefixes as $prefix): ?><option value="<?= e($prefix['id']) ?>" data-prefix="<?= e($prefix['prefix']) ?>" data-next="<?= e($prefix['next_number']) ?>" data-padding="<?= e($prefix['number_padding']) ?>"><?= e($prefix['name']) ?> (<?= e($prefix['prefix']) ?>)</option><?php endforeach; ?></select><span class="muted">The final tag is assigned automatically when the asset is saved.</span></div><div class="field"><span class="field-label">Asset tag preview <span class="badge">Automatic</span></span><output id="asset_tag_preview" class="asset-tag-preview" aria-label="Generated asset tag preview" aria-live="polite">Choose a valid prefix to preview the next tag</output><small class="muted">This is a preview; the system reserves the tag when you save.</small></div><?php endif; ?>
                <div class="field"><label for="name">Name *</label><input id="name" name="name" required maxlength="160" value="<?= e($asset['name'] ?? '') ?>" placeholder="e.g. Dell Latitude 5440"></div>
                <div class="field"><label for="category_id">Category *</label><select id="category_id" name="category_id" required data-searchable-select data-search-placeholder="Choose a category"><option value="">Choose a category</option><?php foreach ($categories as $categoryOption): ?><option value="<?= e($categoryOption['id']) ?>" <?= ($asset['category'] ?? '') === $categoryOption['name'] ? 'selected' : '' ?>><?= e($categoryOption['name'] . (!(int) $categoryOption['is_active'] ? ' (inactive · existing asset)' : '')) ?></option><?php endforeach; ?></select><small class="muted"><?php if (has_privilege('settings.manage')): ?><a href="index.php?page=categories">Create or manage categories</a> from the Asset categories page.<?php else: ?>Ask a settings manager to add or activate a category.<?php endif; ?></small></div>
                <div class="field"><label for="serial_number">Serial number<?= $fieldRequired('serial_number') ? ' *' : '' ?></label><input id="serial_number" name="serial_number" maxlength="120" value="<?= e($asset['serial_number'] ?? '') ?>" <?= $fieldRequired('serial_number') ? 'required' : '' ?>></div>
                <div class="field"><label for="location_id">Location *</label><select id="location_id" name="location_id" required data-searchable-select><option value="">Choose location</option><?php foreach ($locations as $location): ?><option value="<?= e($location['id']) ?>" <?= (int) ($asset['location_id'] ?? 0) === (int) $location['id'] ? 'selected' : '' ?>><?= e($location['name']) ?><?= !(int) $location['is_active'] ? ' (inactive)' : '' ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="person_id">Assigned to<?= $fieldRequired('person_id') ? ' *' : '' ?></label><select id="person_id" name="person_id" <?= $fieldRequired('person_id') ? 'required' : '' ?>><?php if ($fieldRequired('person_id')): ?><option value="">Choose a person</option><?php else: ?><option value="0">Not assigned</option><?php endif; ?><?php foreach ($people as $person): ?><option value="<?= e($person['id']) ?>" <?= (int) ($asset['person_id'] ?? 0) === (int) $person['id'] ? 'selected' : '' ?>><?= e($person['name'] . ($person['department_name'] ? ' — ' . ($person['department_location'] ?: 'Location not set') . ' · ' . $person['department_name'] : '')) ?><?= !(int) $person['is_active'] ? ' (inactive)' : '' ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="status">Status</label><select id="status" name="status"><?php foreach (['In Stock', 'Assigned', 'In Repair', 'Retired'] as $option): ?><option <?= ($asset['status'] ?? 'In Stock') === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="purchase_date">Purchase date<?= $fieldRequired('purchase_date') ? ' *' : '' ?></label><input id="purchase_date" name="purchase_date" type="date" value="<?= e($asset['purchase_date'] ?? '') ?>" <?= $fieldRequired('purchase_date') ? 'required' : '' ?>></div>
                <div class="field"><label for="supplier_name">Supplier<?= $fieldRequired('supplier_name') ? ' *' : '' ?></label><input id="supplier_name" name="supplier_name" maxlength="160" value="<?= e($asset['supplier_name'] ?? '') ?>" <?= $asset ? 'readonly' : '' ?> <?= $fieldRequired('supplier_name') ? 'required' : '' ?>></div>
                <div class="field"><label for="purchase_order">Purchase order / invoice reference<?= $fieldRequired('purchase_order') ? ' *' : '' ?></label><input id="purchase_order" name="purchase_order" maxlength="120" value="<?= e($asset['purchase_order'] ?? '') ?>" <?= $asset ? 'readonly' : '' ?> <?= $fieldRequired('purchase_order') ? 'required' : '' ?>></div>
                <div class="field"><label for="purchase_cost">Purchase cost<?= $fieldRequired('purchase_cost') ? ' *' : '' ?></label><input id="purchase_cost" name="purchase_cost" type="number" min="0" step="0.01" value="<?= e($asset['purchase_cost'] ?? '') ?>" <?= $asset ? 'readonly' : '' ?> <?= $fieldRequired('purchase_cost') ? 'required' : '' ?>></div>
                <div class="field"><label for="warranty_expiry">Warranty expiry<?= $fieldRequired('warranty_expiry') ? ' *' : '' ?></label><input id="warranty_expiry" name="warranty_expiry" type="date" value="<?= e($asset['warranty_expiry'] ?? '') ?>" <?= $fieldRequired('warranty_expiry') ? 'required' : '' ?>></div>
                <div class="field"><label for="useful_life_months">Useful life (months)<?= $fieldRequired('useful_life_months') ? ' *' : '' ?></label><input id="useful_life_months" name="useful_life_months" type="number" min="1" max="65535" value="<?= e($asset['useful_life_months'] ?? '') ?>" <?= $asset ? 'readonly' : '' ?> <?= $fieldRequired('useful_life_months') ? 'required' : '' ?>></div>
                <div class="field full"><label for="notes">Notes<?= $fieldRequired('notes') ? ' *' : '' ?></label><textarea id="notes" name="notes" maxlength="5000" <?= $fieldRequired('notes') ? 'required' : '' ?>><?= e($asset['notes'] ?? '') ?></textarea></div>
            </div>
            <div class="form-actions"><button type="submit"><?= $asset ? 'Save changes' : 'Add asset' ?></button></div>
        </form>
    </section>
    <?php endif; ?>
    <?php
} elseif (in_array($page, ['asset', 'asset_assignment', 'asset_maintenance_request', 'asset_purchase_request', 'asset_disposal', 'asset_maintenance_history', 'asset_request_history', 'asset_condition_review', 'asset_category_request'], true)) {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare(
        'SELECT a.*, l.name AS location_name, p.name AS person_name, p.email AS person_email,
                d.name AS department_name, dl.name AS department_location
         FROM assets a JOIN locations l ON l.id=a.location_id LEFT JOIN people p ON p.id=a.person_id
         LEFT JOIN departments d ON d.id=p.department_id
         LEFT JOIN locations dl ON dl.id=d.location_id WHERE a.id=:id'
    );
    $stmt->execute(['id' => $id]);
    $asset = $stmt->fetch();
    if (!$asset) {
        echo '<section class="panel panel-body"><h1>Asset not found</h1><a href="index.php?page=assets">Back to assets</a></section>';
    } else {
        $history = $pdo->prepare(
            "SELECT al.*, u.name AS actor_name FROM audit_log al LEFT JOIN users u ON u.id=al.actor_id
             WHERE al.entity_type='asset' AND al.entity_id=:id ORDER BY al.created_at DESC LIMIT 50"
        );
        $history->execute(['id' => $id]);
        $events = $history->fetchAll();
        $historyPeopleById = [];
        foreach ($pdo->query('SELECT id, name FROM people')->fetchAll() as $historyPerson) $historyPeopleById[(int) $historyPerson['id']] = $historyPerson['name'];
        $historyLocationsById = [];
        foreach ($pdo->query('SELECT id, name FROM locations')->fetchAll() as $historyLocation) $historyLocationsById[(int) $historyLocation['id']] = $historyLocation['name'];
        $activeLocationsForRequest = $pdo->query('SELECT id, name FROM locations WHERE is_active=1 ORDER BY name')->fetchAll();
        $activePeopleForRequest = $pdo->query('SELECT id, name FROM people WHERE is_active=1 ORDER BY name')->fetchAll();
        $activeCategoriesForRequest = $pdo->query('SELECT id, name FROM asset_categories WHERE is_active=1 ORDER BY name')->fetchAll();
        $categoryRequestStmt = $pdo->prepare('SELECT r.*, requester.name AS requester_name, reviewer.name AS reviewer_name FROM asset_category_change_requests r JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE r.asset_id=:id ORDER BY r.created_at DESC LIMIT 20');
        $categoryRequestStmt->execute(['id' => $id]);
        $categoryRequests = $categoryRequestStmt->fetchAll();
        $maintenanceStmt = $pdo->prepare('SELECT m.*, u.name AS reporter_name FROM maintenance_records m LEFT JOIN users u ON u.id=m.reported_by WHERE m.asset_id=:id ORDER BY m.opened_at DESC');
        $maintenanceStmt->execute(['id' => $id]);
        $maintenanceRecords = $maintenanceStmt->fetchAll();
        $lifecycleStmt = $pdo->prepare('SELECT lr.*, requester.name AS requester_name, reviewer.name AS reviewer_name, recaller.name AS recaller_name FROM asset_lifecycle_requests lr JOIN users requester ON requester.id=lr.requested_by LEFT JOIN users reviewer ON reviewer.id=lr.reviewed_by LEFT JOIN users recaller ON recaller.id=lr.recalled_by WHERE lr.asset_id=:id AND lr.request_type<>"Disposal" ORDER BY lr.created_at DESC LIMIT 20');
        $lifecycleStmt->execute(['id' => $id]);
        $lifecycleRequests = $lifecycleStmt->fetchAll();
        $pendingDepartmentTransferStmt = $pdo->prepare('SELECT t.*, d.name AS destination_name FROM department_asset_transfers t JOIN departments d ON d.id=t.destination_department_id WHERE t.asset_id=:asset_id AND t.status="Pending" ORDER BY t.initiated_at DESC LIMIT 1');
        $pendingDepartmentTransferStmt->execute(['asset_id' => $id]);
        $pendingDepartmentTransfer = $pendingDepartmentTransferStmt->fetch() ?: null;
        $receivingDepartments = $pdo->query('SELECT d.id, d.name, l.name AS location_name FROM departments d LEFT JOIN locations l ON l.id=d.location_id WHERE d.is_active=1 AND d.can_receive_retirement_requests=1 ORDER BY l.name, d.name')->fetchAll();
        ?>
        <?php $assetPageHeadings = ['asset' => 'Asset overview', 'asset_assignment' => 'Assignment request', 'asset_maintenance_request' => 'Maintenance request', 'asset_purchase_request' => 'Purchase and warranty request', 'asset_disposal' => 'Send to department for assessment', 'asset_maintenance_history' => 'Maintenance history', 'asset_request_history' => 'Request history', 'asset_condition_review' => 'Condition review', 'asset_category_request' => 'Correct asset category']; ?>
        <div class="page-heading"><div><span class="eyebrow">ASSET RECORD · <?= e($asset['asset_tag']) ?></span><h1><?= e($assetPageHeadings[$page] ?? 'Asset details') ?></h1><p class="subtitle"><?= e($asset['name']) ?> · <?= e($asset['category']) ?></p></div><div class="form-actions"><?php if ($page !== 'asset' && has_privilege('assets.view')): ?><a class="button secondary" href="index.php?page=asset&id=<?= e($id) ?>">Asset overview</a><?php elseif (has_privilege('assets.view')): ?><a class="button secondary" href="index.php?page=assets">All assets</a><?php endif; ?><?php if ($page === 'asset' && has_privilege('assets.manage') && $asset['status'] !== 'Bad'): ?><a class="button" href="index.php?page=asset_form&id=<?= e($id) ?>">Edit asset</a><?php endif; ?></div></div>
        <nav class="asset-subnav" aria-label="Asset pages">
            <?php if (has_privilege('assets.view')): ?><a href="index.php?page=asset&id=<?= e($id) ?>" <?= $page === 'asset' ? 'aria-current="page"' : '' ?>>Overview</a><?php endif; ?>
            <?php if (has_privilege('assets.assignment_request')): ?><a href="index.php?page=asset_assignment&id=<?= e($id) ?>" <?= $page === 'asset_assignment' ? 'aria-current="page"' : '' ?>>Assignment</a><?php endif; ?>
            <?php if (has_privilege('assets.maintenance_request')): ?><a href="index.php?page=asset_maintenance_request&id=<?= e($id) ?>" <?= $page === 'asset_maintenance_request' ? 'aria-current="page"' : '' ?>>Maintenance request</a><?php endif; ?>
            <?php if (has_privilege('assets.purchase_request')): ?><a href="index.php?page=asset_purchase_request&id=<?= e($id) ?>" <?= $page === 'asset_purchase_request' ? 'aria-current="page"' : '' ?>>Purchase / warranty</a><?php endif; ?>
            <?php if (has_privilege('assets.custodian')): ?><a href="index.php?page=asset_disposal&id=<?= e($id) ?>" <?= $page === 'asset_disposal' ? 'aria-current="page"' : '' ?>>Send to department</a><?php endif; ?>
            <?php if (has_privilege('assets.maintenance_view')): ?><a href="index.php?page=asset_maintenance_history&id=<?= e($id) ?>" <?= $page === 'asset_maintenance_history' ? 'aria-current="page"' : '' ?>>Maintenance history</a><?php endif; ?>
            <?php if (has_privilege('assets.request_history')): ?><a href="index.php?page=asset_request_history&id=<?= e($id) ?>" <?= $page === 'asset_request_history' ? 'aria-current="page"' : '' ?>>Request history</a><?php endif; ?>
            <?php if (has_privilege('assets.bad_request')): ?><a href="index.php?page=asset_condition_review&id=<?= e($id) ?>" <?= $page === 'asset_condition_review' ? 'aria-current="page"' : '' ?>>Condition review</a><?php endif; ?>
            <?php if (has_privilege('assets.category_request')): ?><a href="index.php?page=asset_category_request&id=<?= e($id) ?>" <?= $page === 'asset_category_request' ? 'aria-current="page"' : '' ?>>Correct category</a><?php endif; ?>
        </nav>
        <?php if ($page === 'asset'): ?>
        <div class="asset-detail-layout">
            <section class="panel asset-information-panel"><div class="panel-head"><div><h2>Asset information</h2><span class="panel-caption">Identity, custody, and ownership details</span></div><span class="badge <?= e(strtolower(str_replace(' ', '-', $asset['status']))) ?>"><?= e($asset['status']) ?></span></div><div class="panel-body">
                <div class="asset-info-group"><h3>Identification</h3><div class="asset-info-grid">
                    <div class="asset-info-item"><span>Asset tag</span><strong><?= e($asset['asset_tag']) ?></strong></div>
                    <div class="asset-info-item"><span>Category</span><strong><?= e($asset['category']) ?></strong></div>
                    <div class="asset-info-item"><span>Serial number</span><strong><?= e($asset['serial_number'] ?: '—') ?></strong></div>
                </div></div>
                <div class="asset-info-group"><h3>Location and assignment</h3><div class="asset-info-grid">
                    <div class="asset-info-item"><span>Current location</span><strong><?= e($asset['location_name']) ?></strong></div>
                    <div class="asset-info-item"><span>Assigned to</span><strong><?= e($asset['person_name'] ?: 'Not assigned') ?></strong><?php if ($asset['person_email']): ?><small><?= e($asset['person_email']) ?></small><?php endif; ?></div>
                    <div class="asset-info-item"><span>Department</span><strong><?= e($asset['department_name'] ? ($asset['department_location'] ?: 'Location not set') . ' · ' . $asset['department_name'] : '—') ?></strong></div>
                </div></div>
                <div class="asset-info-group"><h3>Purchase and lifecycle</h3><div class="asset-info-grid">
                    <div class="asset-info-item"><span>Purchase date</span><strong><?= e($asset['purchase_date'] ?: '—') ?></strong></div>
                    <div class="asset-info-item"><span>Supplier</span><strong><?= e($asset['supplier_name'] ?: '—') ?></strong></div>
                    <div class="asset-info-item"><span>Order reference</span><strong><?= e($asset['purchase_order'] ?: '—') ?></strong></div>
                    <div class="asset-info-item"><span>Purchase cost</span><strong><?= $asset['purchase_cost'] !== null ? e(number_format((float) $asset['purchase_cost'], 2)) : '—' ?></strong></div>
                    <div class="asset-info-item"><span>Warranty expiry</span><strong><?= e($asset['warranty_expiry'] ?: '—') ?></strong></div>
                    <div class="asset-info-item"><span>Useful life</span><strong><?= $asset['useful_life_months'] ? e($asset['useful_life_months'] . ' months') : '—' ?></strong></div>
                </div></div>
                <div class="asset-info-footer"><span>Last updated</span><time datetime="<?= e(date(DATE_ATOM, strtotime((string) $asset['updated_at']))) ?>"><?= e($asset['updated_at']) ?></time></div>
                <div class="asset-notes"><span>Notes</span><p><?= e($asset['notes'] ?: 'No notes added.') ?></p></div>
            </div></section>
            <section class="panel"><div class="panel-head"><h2>Asset history</h2></div>
                <?php if (!$events): ?><div class="empty">No history available.</div><?php else: ?><div class="panel-body activity"><?php foreach ($events as $event): ?><div class="activity-item"><strong><?= e($event['summary']) ?></strong><div class="activity-time"><?= e($event['actor_name'] ?: 'System') ?> · <?= e($event['created_at']) ?></div><?php if ($event['details_json']): ?><details class="audit-details asset-history-details"><summary>View what changed</summary><div class="asset-history-details-body"><?= asset_history_details($event['details_json'], $historyPeopleById, $historyLocationsById) ?></div></details><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
            </section>
        </div>
        <?php elseif ($page === 'asset_category_request'): ?>
        <?php $pendingCategoryRequest = false; foreach ($categoryRequests as $categoryRequest): if ($categoryRequest['status'] === 'Pending') { $pendingCategoryRequest = true; break; } endforeach; ?>
        <section class="panel request-panel"><div class="panel-head"><div><h2>Correct asset category</h2><span class="panel-caption">Submit the correct category for an independent reviewer. The register changes only after approval.</span></div></div>
            <div class="panel-body"><div class="required-field-note"><strong>Current category</strong><span><?= e($asset['category']) ?></span></div>
                <?php if ($pendingCategoryRequest): ?><div class="inline-notice">A category correction is already awaiting approval for this asset.</div>
                <?php else: ?><form method="post" class="lifecycle-request-card"><?= csrf_field() ?><input type="hidden" name="action" value="request_category_change"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="return_page" value="asset_category_request"><label>Correct category<select name="category_id" required data-searchable-select><option value="">Choose a category</option><?php foreach ($activeCategoriesForRequest as $categoryOption): ?><option value="<?= e($categoryOption['id']) ?>"><?= e($categoryOption['name']) ?></option><?php endforeach; ?></select></label><label>Reason<textarea name="reason" required maxlength="1000" placeholder="Explain why the current category is incorrect."></textarea></label><button type="submit">Submit for approval</button></form><?php endif; ?>
            </div>
        </section>
        <section class="panel request-panel"><div class="panel-head"><div><h2>Category correction history</h2><span class="panel-caption">Previous requests and reviewer decisions for this asset.</span></div></div>
            <?php if (!$categoryRequests): ?><div class="empty">No category corrections recorded.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Requested change</th><th>Requested by</th><th>Status</th><th>Reviewed by</th><th>Reason / decision</th></tr></thead><tbody><?php foreach ($categoryRequests as $categoryRequest): ?><tr><td><?= e($categoryRequest['old_category']) ?> → <strong><?= e($categoryRequest['new_category']) ?></strong><br><span class="muted"><?= e($categoryRequest['created_at']) ?></span></td><td><?= e($categoryRequest['requester_name']) ?></td><td><span class="badge <?= e(strtolower($categoryRequest['status'])) ?>"><?= e($categoryRequest['status']) ?></span></td><td><?= e($categoryRequest['reviewer_name'] ?: '—') ?></td><td><?= e($categoryRequest['reason']) ?><?= $categoryRequest['decision_note'] ? '<br><span class="muted">Decision: ' . e($categoryRequest['decision_note']) . '</span>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
        <?php elseif ($page === 'asset_assignment'): ?>
        <?php if ($asset['status'] === 'Bad' || $asset['status'] === 'Retired'): ?><section class="panel empty">Assignment requests are unavailable for this asset status.</section><?php else: ?><section class="panel request-panel"><div class="panel-head"><div><h2>Assignment or move</h2><span class="panel-caption">Choose the requested location and custodian. A reviewer must approve the change.</span></div></div><div class="panel-body"><form method="post" class="lifecycle-request-card"><?= csrf_field() ?><input type="hidden" name="action" value="request_lifecycle"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="request_type" value="Assignment"><input type="hidden" name="return_page" value="asset_assignment"><label>New location<select name="location_id" required data-searchable-select><?php foreach ($activeLocationsForRequest as $location): ?><option value="<?= e($location['id']) ?>" <?= (int) $asset['location_id'] === (int) $location['id'] ? 'selected' : '' ?>><?= e($location['name']) ?></option><?php endforeach; ?></select></label><label>Assign to<select name="person_id"><option value="0">Unassigned</option><?php foreach ($activePeopleForRequest as $person): ?><option value="<?= e($person['id']) ?>" <?= (int) ($asset['person_id'] ?? 0) === (int) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option><?php endforeach; ?></select></label><label>Reason<textarea name="reason" required maxlength="2000" placeholder="Why should this asset move or change custodian?"></textarea></label><button type="submit">Submit for approval</button></form></div></section><?php endif; ?>
        <?php elseif ($page === 'asset_maintenance_request'): ?>
        <section class="panel request-panel"><div class="panel-head"><div><h2>Maintenance request</h2><span class="panel-caption">Report the issue and ask for independent approval.</span></div></div><div class="panel-body"><form method="post" class="lifecycle-request-card"><?= csrf_field() ?><input type="hidden" name="action" value="request_lifecycle"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="request_type" value="Maintenance"><input type="hidden" name="return_page" value="asset_maintenance_request"><label>Issue description<textarea name="issue" required maxlength="2000"></textarea></label><label>Service provider<input name="vendor" maxlength="160"></label><label>Reason<textarea name="reason" required maxlength="2000" placeholder="Request context"></textarea></label><button type="submit">Request maintenance</button></form></div></section>
        <?php elseif ($page === 'asset_purchase_request'): ?>
        <section class="panel request-panel"><div class="panel-head"><div><h2>Purchase and warranty details</h2><span class="panel-caption">Request updates to purchase records for independent approval.</span></div></div><div class="panel-body"><form method="post" class="lifecycle-request-card"><?= csrf_field() ?><input type="hidden" name="action" value="request_lifecycle"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="request_type" value="Purchase"><input type="hidden" name="return_page" value="asset_purchase_request"><label>Supplier<input name="supplier_name" maxlength="160"></label><label>Purchase order / invoice<input name="purchase_order" maxlength="120"></label><label>Purchase cost<input name="purchase_cost" type="number" min="0" step="0.01"></label><label>Purchase date<input name="purchase_date" type="date"></label><label>Warranty expiry<input name="warranty_expiry" type="date"></label><label>Useful life (months)<input name="useful_life_months" type="number" min="1" max="65535"></label><label>Reason<textarea name="reason" required maxlength="2000"></textarea></label><button type="submit">Request purchase update</button></form></div></section>
        <?php elseif ($page === 'asset_disposal'): ?>
        <section class="panel request-panel department-transfer-request-panel"><div class="panel-head"><div><h2>Send asset to a department</h2><span class="panel-caption">Use this when an assigned item is faulty, damaged, or needs assessment. The receiving department confirms when it arrives.</span></div></div><div class="panel-body">
            <?php if ($pendingDepartmentTransfer): ?><div class="pending-retirement-card"><div class="pending-retirement-heading"><strong>Transfer note TRF-<?= e(date('Y', strtotime($pendingDepartmentTransfer['initiated_at']))) ?>-<?= e(str_pad((string) $pendingDepartmentTransfer['id'], 6, '0', STR_PAD_LEFT)) ?></strong><span class="badge pending">Awaiting receipt</span></div><p><?= e($pendingDepartmentTransfer['reason']) ?></p><small class="muted">Destination: <?= e($pendingDepartmentTransfer['destination_name']) ?> · initiated <?= e($pendingDepartmentTransfer['initiated_at']) ?></small><?php if ((int) $pendingDepartmentTransfer['requested_by'] === (int) current_user()['id'] && (int) ($asset['person_id'] ?? 0) === $dashboardPersonId): ?><button type="button" class="button secondary" data-open-recall-dialog="asset-department-transfer-recall-dialog" data-transfer-id="<?= e($pendingDepartmentTransfer['id']) ?>" data-asset-id="<?= e($id) ?>">Recall transfer</button><dialog class="recall-dialog" id="asset-department-transfer-recall-dialog" aria-labelledby="asset-department-transfer-recall-title"><form method="post" class="recall-dialog-form"><?= csrf_field() ?><input type="hidden" name="action" value="recall_department_asset_transfer"><input type="hidden" name="return_page" value="asset_disposal"><input type="hidden" name="asset_id"><input type="hidden" name="transfer_id"><div class="recall-dialog-mark" aria-hidden="true">↩</div><span class="eyebrow">PENDING DEPARTMENT TRANSFER</span><h2 id="asset-department-transfer-recall-title">Recall this transfer?</h2><p>You can recall it only while the receiving department has not accepted or declined. The asset will stay assigned to you.</p><label>Reason for recall <span aria-hidden="true">*</span><textarea name="recall_note" required minlength="3" maxlength="1000" placeholder="Explain why you are recalling the transfer."></textarea></label><div class="recall-dialog-actions"><button type="button" class="button secondary" data-close-recall-dialog>Keep transfer</button><button type="submit" class="button danger">Recall transfer</button></div></form></dialog><?php endif; ?></div>
            <?php elseif (in_array($asset['status'], ['Bad', 'Retired'], true)): ?><p class="muted">This asset is <?= e(strtolower($asset['status'])) ?> and cannot be sent through the department intake workflow.</p>
            <?php elseif ((int) ($asset['person_id'] ?? 0) !== $dashboardPersonId): ?><p class="muted">Only the person currently linked to this asset can initiate the department transfer.</p>
            <?php elseif (!$receivingDepartments): ?><p class="muted">No active departments are enabled to receive assets. Contact an administrator.</p>
            <?php else: ?><form method="post" class="lifecycle-request-card department-transfer-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_department_asset_transfer"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="return_page" value="asset_disposal"><label>Department receiving this asset<select name="department_id" required data-searchable-select data-search-placeholder="Search departments"><option value="">Choose a department</option><?php foreach ($receivingDepartments as $destination): ?><option value="<?= e($destination['id']) ?>"><?= e($destination['name'] . ($destination['location_name'] ? ' · ' . $destination['location_name'] : '')) ?></option><?php endforeach; ?></select></label><label>Reason for sending<textarea name="reason" required maxlength="2000" placeholder="Describe the fault, damage, or why this item needs assessment"></textarea></label><button type="submit">Create transfer note</button><small class="muted">The item stays assigned to you until an authorized person in the receiving department confirms receipt.</small></form><?php endif; ?>
        </div></section>
        <?php elseif ($page === 'asset_maintenance_history'): ?>
        <section class="panel request-panel"><div class="panel-head"><div><h2>Maintenance history</h2><span class="panel-caption">Service activity recorded against this asset.</span></div></div><?php if (!$maintenanceRecords): ?><div class="empty">No maintenance records yet.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Opened</th><th>Issue</th><th>Vendor</th><th>Status</th><th>Reported by</th><th>Cost</th><?php if (has_privilege('assets.maintenance_request')): ?><th>Close request</th><?php endif; ?></tr></thead><tbody><?php foreach ($maintenanceRecords as $maintenance): ?><tr><td><?= e($maintenance['opened_at']) ?></td><td><?= e($maintenance['issue_description']) ?></td><td><?= e($maintenance['vendor_name'] ?: '—') ?></td><td><?= e($maintenance['status']) ?></td><td><?= e($maintenance['reporter_name'] ?: '—') ?></td><td><?= $maintenance['cost'] !== null ? e(number_format((float) $maintenance['cost'], 2)) : '—' ?></td><?php if (has_privilege('assets.maintenance_request')): ?><td><?php if (in_array($maintenance['status'], ['Open', 'In Progress'], true)): ?><form method="post" class="maintenance-close-form"><?= csrf_field() ?><input type="hidden" name="action" value="request_lifecycle"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="request_type" value="MaintenanceComplete"><input type="hidden" name="return_page" value="asset_maintenance_history"><input type="hidden" name="maintenance_id" value="<?= e($maintenance['id']) ?>"><input type="number" name="maintenance_cost" min="0" step="0.01" placeholder="Final cost"><input name="completion_notes" maxlength="1000" placeholder="Work completed"><input name="reason" required maxlength="2000" placeholder="Reason for completion review"><button class="button secondary" type="submit">Request close</button></form><?php else: ?><?= e($maintenance['completed_at'] ?: '—') ?><?php endif; ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php elseif ($page === 'asset_request_history'): ?>
        <section class="panel request-panel"><div class="panel-head"><div><h2>Lifecycle request history</h2><span class="panel-caption">Requests, recalls, and reviewer decisions for this asset.</span></div></div><?php if (!$lifecycleRequests): ?><div class="empty">No lifecycle requests recorded.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Request</th><th>Requested by</th><th>Status</th><th>Reviewed / recalled by</th><th>Reason / decision</th></tr></thead><tbody><?php foreach ($lifecycleRequests as $lifecycle): ?><tr><td><?= e($lifecycle['status'] === 'Superseded' ? 'Department transfer' : ($lifecycle['request_type'] === 'Disposal' ? 'Retirement' : $lifecycle['request_type'])) ?><br><span class="muted"><?= e($lifecycle['created_at']) ?></span></td><td><?= e($lifecycle['requester_name']) ?></td><td><span class="badge <?= e(strtolower($lifecycle['status'])) ?>"><?= e($lifecycle['status']) ?></span></td><td><?= e($lifecycle['reviewer_name'] ?: ($lifecycle['recaller_name'] ?: '—')) ?><?php if ($lifecycle['recalled_at']): ?><br><span class="muted"><?= e($lifecycle['recalled_at']) ?></span><?php endif; ?></td><td><?= e($lifecycle['reason']) ?><?php if ($lifecycle['status'] === 'Recalled' && $lifecycle['recall_note']): ?><br><span class="muted">Recall reason: <?= e($lifecycle['recall_note']) ?></span><?php elseif ($lifecycle['decision_note']): ?><br><span class="muted">Decision: <?= e($lifecycle['decision_note']) ?></span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
        <?php elseif ($page === 'asset_condition_review'): ?>
        <?php
        $assetRequestCountStmt = $pdo->prepare('SELECT COUNT(*) FROM bad_asset_requests WHERE asset_id=:asset_id');
        $assetRequestCountStmt->execute(['asset_id' => $id]);
        $assetRequestPage = pagination_state((int) $assetRequestCountStmt->fetchColumn(), 'asset_requests_page');
        $badRequestsStmt = $pdo->prepare(
            'SELECT br.*, requester.name AS requester_name, reviewer.name AS reviewer_name
             FROM bad_asset_requests br JOIN users requester ON requester.id=br.requested_by
             LEFT JOIN users reviewer ON reviewer.id=br.reviewed_by
             WHERE br.asset_id=:asset_id ORDER BY br.created_at DESC
             LIMIT ' . $assetRequestPage['per_page'] . ' OFFSET ' . $assetRequestPage['offset']
        );
        $badRequestsStmt->execute(['asset_id' => $id]);
        $assetRequests = $badRequestsStmt->fetchAll();
        ?>
        <section class="panel request-panel">
            <div class="panel-head"><div><h2>Bad-condition review</h2><span class="panel-caption">Requests and decisions for unusable assets.</span></div>
                <?php if (has_privilege('assets.bad_request') && !in_array($asset['status'], ['Bad', 'Retired'], true)): ?><span class="muted">Submit this asset to an independent reviewer.</span><?php endif; ?>
            </div>
            <?php if (has_privilege('assets.bad_request') && !in_array($asset['status'], ['Bad', 'Retired'], true)): ?>
                <?php $hasPendingRequest = false; foreach ($assetRequests as $request): if ($request['status'] === 'Pending') { $hasPendingRequest = true; break; } endforeach; ?>
                <?php if (!$hasPendingRequest): ?><div class="panel-body"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="request_bad_asset"><input type="hidden" name="asset_id" value="<?= e($id) ?>"><input type="hidden" name="return_page" value="asset_condition_review"><div class="field"><label for="bad_reason">Why is this asset considered unusable? *</label><textarea id="bad_reason" name="reason" required maxlength="1000"></textarea></div><button type="submit">Request bad-condition review</button></form></div><?php endif; ?>
            <?php endif; ?>
            <?php if (!$assetRequests): ?><div class="empty">No bad-condition requests for this asset.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Requested by</th><th>Reason</th><th>Status</th><th>Reviewed by</th><th>Decision note</th></tr></thead><tbody>
                <?php foreach ($assetRequests as $request): ?><tr><td><?= e($request['requester_name']) ?><br><span class="muted"><?= e($request['created_at']) ?></span></td><td><?= e($request['reason']) ?></td><td><span class="badge <?= e(strtolower($request['status'])) ?>"><?= e($request['status']) ?></span></td><td><?= e($request['reviewer_name'] ?: '—') ?></td><td><?= e($request['decision_note'] ?: '—') ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php pagination_controls($assetRequestPage, 'asset_requests_page', 'requests'); ?><?php endif; ?>
        </section>
        <?php endif; ?>
        <?php
    }
} elseif ($page === 'locations') {
    $locationSearch = trim((string) ($_GET['location_search'] ?? ''));
    if (strlen($locationSearch) > 120) {
        $locationSearch = substr($locationSearch, 0, 120);
    }
    $locationGrandTotal = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
    if ($locationSearch !== '') {
        $locationCountStmt = $pdo->prepare('SELECT COUNT(*) FROM locations WHERE name LIKE :search_name OR details LIKE :search_details');
        $locationCountStmt->execute(['search_name' => '%' . $locationSearch . '%', 'search_details' => '%' . $locationSearch . '%']);
        $locationTotal = (int) $locationCountStmt->fetchColumn();
    } else {
        $locationTotal = $locationGrandTotal;
    }
    $locationPage = pagination_state($locationTotal, 'locations_page', 6);
    $locationSql = 'SELECT l.*,
                (SELECT COUNT(*) FROM assets a WHERE a.location_id=l.id) AS asset_count,
                (SELECT COUNT(*) FROM departments d WHERE d.location_id=l.id) AS department_count
         FROM locations l';
    if ($locationSearch !== '') {
        $locationSql .= ' WHERE l.name LIKE :search_name OR l.details LIKE :search_details';
    }
    $locationSql .= ' ORDER BY l.name LIMIT ' . $locationPage['per_page'] . ' OFFSET ' . $locationPage['offset'];
    $locationStmt = $pdo->prepare($locationSql);
    if ($locationSearch !== '') {
        $locationStmt->execute(['search_name' => '%' . $locationSearch . '%', 'search_details' => '%' . $locationSearch . '%']);
    } else {
        $locationStmt->execute();
    }
    $locations = $locationStmt->fetchAll();
    $activeLocations = $pdo->query('SELECT id, name FROM locations WHERE is_active=1 ORDER BY name')->fetchAll();
    $departmentTotal = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
    $departmentPage = pagination_state($departmentTotal, 'departments_page', 8);
    $departments = $pdo->query(
        'SELECT d.*, l.name AS location_name, creator.name AS creator_name, approver.name AS approver_name FROM departments d
         LEFT JOIN locations l ON l.id=d.location_id LEFT JOIN users creator ON creator.id=d.created_by
         LEFT JOIN users approver ON approver.id=d.approved_by ORDER BY l.name, d.name
         LIMIT ' . $departmentPage['per_page'] . ' OFFSET ' . $departmentPage['offset']
    )->fetchAll();
    $allLocations = $pdo->query('SELECT id, name, is_active FROM locations ORDER BY name')->fetchAll();
    $pendingLocationRequests = $pdo->query(
        'SELECT location_id, request_type FROM location_change_requests
         WHERE status="Pending" AND location_id IS NOT NULL ORDER BY created_at DESC'
    )->fetchAll();
    $pendingLocationMap = [];
    foreach ($pendingLocationRequests as $pendingRequest) {
        $pendingLocationMap[(int) $pendingRequest['location_id']] = $pendingRequest['request_type'];
    }
    $pendingDepartmentRequests = $pdo->query('SELECT department_id, request_type FROM department_change_requests WHERE status="Pending" AND department_id IS NOT NULL ORDER BY created_at DESC')->fetchAll();
    $pendingDepartmentMap = [];
    foreach ($pendingDepartmentRequests as $pendingDepartmentRequest) {
        $pendingDepartmentMap[(int) $pendingDepartmentRequest['department_id']] = $pendingDepartmentRequest['request_type'];
    }
    ?>
    <div class="page-heading"><div><h1>Locations &amp; departments</h1><p class="subtitle">Location creation and activation changes require approval.</p></div></div>
    <?php if (has_privilege('locations.manage')): ?><div class="grid-two location-layout"><section class="panel"><div class="panel-head"><h2>Request a location</h2></div><div class="panel-body"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_location"><input type="hidden" name="return_page" value="locations"><div class="field"><label for="name">Location name *</label><input id="name" name="name" required maxlength="120" placeholder="e.g. Head Office"></div><div class="field"><label for="details">Details</label><input id="details" name="details" maxlength="255" placeholder="City, floor, or room"></div><button type="submit">Submit for approval</button></form></div></section>
    <?php else: ?><div class="grid-two people-layout"><div></div><?php endif; ?>
        <section class="panel location-list-panel"><div class="panel-head"><div><h2>All locations</h2><span class="panel-caption"><?= $locationSearch !== '' ? e($locationTotal . ' matching locations · ' . $locationGrandTotal . ' registered') : e($locationTotal . ' registered locations') ?></span></div></div>
            <form method="get" class="toolbar location-search-form" data-auto-submit><input type="hidden" name="page" value="locations"><label class="sr-only" for="location-search">Search locations</label><input id="location-search" name="location_search" value="<?= e($locationSearch) ?>" maxlength="120" placeholder="Search locations or details" autocomplete="off"><?php if ($locationSearch !== ''): ?><a class="button secondary" href="index.php?page=locations">Clear</a><?php endif; ?><span class="auto-filter-hint" aria-live="polite">Results update automatically</span></form>
            <div class="table-wrap"><table><thead><tr><th>Location</th><th>Departments</th><th>Assets</th><th>Status</th><th>Approval</th><?php if (has_privilege('locations.manage')): ?><th></th><?php endif; ?></tr></thead><tbody>
            <?php if (!$locations): ?><tr><td colspan="<?= has_privilege('locations.manage') ? '6' : '5' ?>" class="empty"><?= $locationSearch !== '' ? 'No locations match your search.' : 'No locations added yet.' ?></td></tr><?php endif; ?>
            <?php foreach ($locations as $location): $pendingType = $pendingLocationMap[(int) $location['id']] ?? null; $locationAction = (int) $location['is_active'] ? 'Deactivate' : 'Activate'; ?><tr><td><strong><?= e($location['name']) ?></strong><br><span class="muted"><?= e($location['details'] ?: '') ?></span></td><td><?= e($location['department_count']) ?></td><td><?= e($location['asset_count']) ?></td><td><span class="badge"><?= (int) $location['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                <td><?= $pendingType ? e($pendingType . ' pending') : '<span class="muted">—</span>' ?></td>
                <?php if (has_privilege('locations.manage')): ?><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="type" value="location"><input type="hidden" name="id" value="<?= e($location['id']) ?>"><input type="hidden" name="return_page" value="locations"><button class="button secondary" type="submit" aria-label="<?= e('Request to ' . strtolower($locationAction) . ' ' . $location['name']) ?>" title="This status change requires approval." <?= $pendingType ? 'disabled' : '' ?>><?= e($locationAction) ?></button></form></td><?php endif; ?>
            </tr><?php endforeach; ?>
        </tbody></table></div><?php pagination_controls($locationPage, 'locations_page', 'locations'); ?></section>
    </div>
    <section class="panel department-list-panel" style="margin-top:20px">
        <div class="panel-head"><div><h2>Departments and outlets</h2><span class="panel-caption">Names stay fixed after approval. Creation and location moves are reviewed by another user.</span></div></div>
        <?php if (has_privilege('departments.request')): ?>
            <?php if (!$activeLocations): ?><div class="panel-body"><p class="muted">Add an active location before creating a department.</p></div>
            <?php else: ?><div class="panel-body"><form method="post" class="toolbar department-create-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_department"><input type="hidden" name="return_page" value="locations">
                <input name="name" required maxlength="120" placeholder="Department or outlet name" aria-label="Department or outlet name">
                <select name="location_id" required aria-label="Location" data-searchable-select data-search-placeholder="Type to find a location"><option value="">Choose location</option><?php foreach ($activeLocations as $location): ?><option value="<?= e($location['id']) ?>"><?= e($location['name']) ?></option><?php endforeach; ?></select>
                <input name="reason" required maxlength="1000" placeholder="Reason for adding this department" aria-label="Reason for adding this department">
                <button type="submit">Request department</button>
            </form></div><?php endif; ?>
        <?php endif; ?>
        <div class="table-wrap"><table><thead><tr><th>Department / outlet</th><th>Location</th><th>Created by</th><th>Approved by</th><th>Status</th><?php if (has_privilege('departments.request') || has_privilege('locations.manage')): ?><th>Manage</th><?php endif; ?></tr></thead><tbody>
            <?php if (!$departments): ?><tr><td colspan="<?= (has_privilege('departments.request') || has_privilege('locations.manage')) ? '6' : '5' ?>" class="empty">No approved departments or outlets yet.</td></tr><?php endif; ?>
            <?php foreach ($departments as $department): ?><tr>
                <td><strong><?= e($department['name']) ?></strong><br><span class="muted">Created <?= e($department['created_at']) ?></span></td>
                <td><?= e($department['location_name'] ?: 'Location not set') ?></td>
                <td><?= e($department['creator_name'] ?: 'Not recorded') ?></td>
                <td><?= e($department['approver_name'] ?: 'Not recorded') ?><?php if ($department['approved_at']): ?><br><span class="muted"><?= e($department['approved_at']) ?></span><?php endif; ?></td>
                <td><span class="badge"><?= (int) $department['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                <?php if (has_privilege('departments.request') || has_privilege('locations.manage')): ?><td><div class="department-actions">
                    <?php if (has_privilege('departments.request')): ?><?php $pendingDepartmentType = $pendingDepartmentMap[(int) $department['id']] ?? null; ?><?php if ($pendingDepartmentType): ?><span class="badge pending">Move pending</span><?php else: ?><button type="button" class="button secondary" data-open-department-move data-department-id="<?= e($department['id']) ?>" data-department-name="<?= e($department['name']) ?>" data-current-location="<?= e($department['location_name'] ?: 'Location not set') ?>">Move location</button><?php endif; ?><?php endif; ?>
                    <?php if (has_privilege('locations.manage')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="type" value="department"><input type="hidden" name="id" value="<?= e($department['id']) ?>"><input type="hidden" name="return_page" value="locations"><button class="button secondary" type="submit"><?= (int) $department['is_active'] ? 'Deactivate' : 'Activate' ?></button></form><?php endif; ?>
                </div></td>
                <?php endif; ?>
            </tr><?php endforeach; ?>
        </tbody></table></div><?php pagination_controls($departmentPage, 'departments_page', 'departments'); ?>
    </section>
    <?php if (has_privilege('departments.request')): ?><dialog class="department-move-dialog" id="department-move-dialog" aria-labelledby="department-move-title"><form method="post" class="department-move-form"><?= csrf_field() ?><input type="hidden" name="action" value="request_department_move"><input type="hidden" name="return_page" value="locations"><input type="hidden" name="department_id" id="department-move-id"><div class="department-move-heading"><span class="eyebrow">DEPARTMENT / OUTLET</span><button type="button" class="button secondary" data-close-department-move aria-label="Close dialog">×</button></div><h2 id="department-move-title">Move to another location</h2><p class="muted">The department name stays the same. A different reviewer must approve this move.</p><div class="required-field-note"><strong id="department-move-name">Department</strong><span id="department-current-location"></span></div><label>New location<select name="location_id" required data-searchable-select data-search-placeholder="Find a location"><option value="">Choose an active location</option><?php foreach ($activeLocations as $location): ?><option value="<?= e($location['id']) ?>"><?= e($location['name']) ?></option><?php endforeach; ?></select></label><label>Reason<textarea name="reason" required maxlength="1000" placeholder="Why does this department need to move?"></textarea></label><div class="department-move-actions"><button type="button" class="button secondary" data-close-department-move>Cancel</button><button type="submit">Send for approval</button></div></form></dialog>
    <?php endif; ?>
    <?php
} elseif ($page === 'people') {
    $emailEditingEnabled = app_setting('people_email_edit_enabled', '1') === '1';
    $emailEditNeedsApproval = app_setting('people_email_edit_requires_approval', '1') === '1';
    $peopleSearch = substr(trim((string) ($_GET['people_q'] ?? '')), 0, 120);
    $peopleDepartmentId = (int) ($_GET['people_department_id'] ?? 0);
    $peopleStatus = (string) ($_GET['people_status'] ?? '');
    $peopleWhere = [];
    $peopleParams = [];
    if ($peopleSearch !== '') {
        $peopleWhere[] = '(p.name LIKE :person_name OR p.email LIKE :person_email OR d.name LIKE :department_name OR l.name LIKE :location_name)';
        $term = '%' . $peopleSearch . '%';
        $peopleParams += ['person_name' => $term, 'person_email' => $term, 'department_name' => $term, 'location_name' => $term];
    }
    if ($peopleDepartmentId > 0) { $peopleWhere[] = 'p.department_id=:people_department_id'; $peopleParams['people_department_id'] = $peopleDepartmentId; }
    if (in_array($peopleStatus, ['active', 'inactive'], true)) { $peopleWhere[] = 'p.is_active=:people_is_active'; $peopleParams['people_is_active'] = $peopleStatus === 'active' ? 1 : 0; }
    $peopleWhereSql = $peopleWhere ? ' WHERE ' . implode(' AND ', $peopleWhere) : '';
    $peopleCountStmt = $pdo->prepare('SELECT COUNT(*) FROM people p LEFT JOIN departments d ON d.id=p.department_id LEFT JOIN locations l ON l.id=d.location_id' . $peopleWhereSql);
    $peopleCountStmt->execute($peopleParams);
    $peopleTotal = (int) $peopleCountStmt->fetchColumn();
    $peopleGrandTotal = (int) $pdo->query('SELECT COUNT(*) FROM people')->fetchColumn();
    $peoplePage = pagination_state($peopleTotal, 'people_page');
    $peopleStmt = $pdo->prepare(
        'SELECT p.id, p.name, p.email, p.department_id, p.is_active, d.name AS department_name,
                l.name AS department_location,
                (SELECT COUNT(*) FROM assets a WHERE a.person_id=p.id) AS asset_count,
                (SELECT pcr.id FROM people_change_requests pcr WHERE pcr.person_id=p.id AND pcr.field_name="email" AND pcr.status="Pending" ORDER BY pcr.created_at DESC LIMIT 1) AS email_change_pending_id,
                (SELECT pcr.new_value FROM people_change_requests pcr WHERE pcr.person_id=p.id AND pcr.field_name="email" AND pcr.status="Pending" ORDER BY pcr.created_at DESC LIMIT 1) AS pending_email_change
         FROM people p LEFT JOIN departments d ON d.id=p.department_id
         LEFT JOIN locations l ON l.id=d.location_id' . $peopleWhereSql . ' ORDER BY p.name
         LIMIT ' . $peoplePage['per_page'] . ' OFFSET ' . $peoplePage['offset']
    );
    $peopleStmt->execute($peopleParams);
    $people = $peopleStmt->fetchAll();
    $departments = $pdo->query(
        'SELECT d.id, d.name, d.is_active, l.name AS location_name FROM departments d
         LEFT JOIN locations l ON l.id=d.location_id ORDER BY l.name, d.name'
    )->fetchAll();
    ?>
    <div class="page-heading"><div><span class="eyebrow">ORGANIZATION</span><h1>People</h1><p class="subtitle">Manage assignees and their department location.</p></div><div class="people-heading-actions"><div class="settings-count"><strong><?= e($peopleTotal) ?></strong><span><?= $peopleSearch !== '' || $peopleDepartmentId || $peopleStatus !== '' ? 'matching people' : 'people registered' ?></span></div><?php if (has_privilege('people.manage')): ?><button type="button" data-open-person-dialog>+ Add person</button><?php endif; ?></div></div>
    <?php if (has_privilege('people.manage')): ?><dialog class="person-create-dialog" id="person-create-dialog" aria-labelledby="person-create-title"><form method="post" class="person-create-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_person"><input type="hidden" name="return_page" value="people"><div class="person-dialog-top"><span class="eyebrow">PEOPLE DIRECTORY</span><button class="button secondary" type="button" data-close-person-dialog aria-label="Close dialog">×</button></div><h2 id="person-create-title">Add a person</h2><p class="muted">Create an employee or equipment custodian record.</p><div class="field"><label for="new-person-name">Full name *</label><input id="new-person-name" name="name" required maxlength="120" placeholder="e.g. Jordan Lee"></div><div class="field"><label for="new-person-email">Email</label><input id="new-person-email" name="email" type="email" maxlength="190" placeholder="name@company.com"></div><div class="field"><label for="new-person-department">Department</label><select id="new-person-department" name="department_id"><option value="0">No department</option><?php foreach ($departments as $department): if ((int) $department['is_active']): ?><option value="<?= e($department['id']) ?>"><?= e(($department['location_name'] ?: 'Location not set') . ' — ' . $department['name']) ?></option><?php endif; endforeach; ?></select></div><div class="person-dialog-actions"><button type="button" class="button secondary" data-close-person-dialog>Cancel</button><button type="submit">Add person</button></div></form></dialog><?php endif; ?>
        <section class="panel people-list-panel"><div class="panel-head"><div><h2>People directory</h2><span class="panel-caption">Manage employee records, department assignments, and status.</span></div><span class="people-list-count"><strong><?= e($peopleTotal) ?></strong><span><?= $peopleSearch !== '' || $peopleDepartmentId || $peopleStatus !== '' ? 'matching people' : 'people registered' ?></span></span></div><form method="get" class="people-filter-bar" data-auto-submit><input type="hidden" name="page" value="people"><label class="people-search-field"><span class="sr-only">Search people</span><input type="search" name="people_q" value="<?= e($peopleSearch) ?>" maxlength="120" placeholder="Search name, email, department, or location" autocomplete="off"></label><label><span class="sr-only">Filter by department</span><select name="people_department_id"><option value="0">All departments</option><?php foreach ($departments as $department): ?><option value="<?= e($department['id']) ?>" <?= $peopleDepartmentId === (int) $department['id'] ? 'selected' : '' ?>><?= e(($department['location_name'] ?: 'Location not set') . ' — ' . $department['name']) ?></option><?php endforeach; ?></select></label><label><span class="sr-only">Filter by status</span><select name="people_status"><option value="">All statuses</option><option value="active" <?= $peopleStatus === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $peopleStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></label><?php if ($peopleSearch !== '' || $peopleDepartmentId || $peopleStatus !== ''): ?><a class="button secondary" href="index.php?page=people">Clear filters</a><?php endif; ?><span class="people-filter-hint" aria-live="polite">Results update automatically</span></form><div class="table-wrap"><table data-no-table-tools><thead><tr><th>S/N</th><th>Name</th><th>Email</th><th>Department / location</th><th>Assets</th><th>Status</th><?php if (has_privilege('people.manage')): ?><th>Actions</th><?php endif; ?></tr></thead><tbody>
            <?php if (!$people): ?><tr><td colspan="<?= has_privilege('people.manage') ? '7' : '6' ?>" class="empty"><?= $peopleSearch !== '' || $peopleDepartmentId || $peopleStatus !== '' ? 'No people match these filters.' : 'No people added yet.' ?></td></tr><?php endif; ?>
            <?php foreach ($people as $personIndex => $person): ?><tr><td><span class="people-row-number" aria-label="Serial number <?= e($peoplePage['offset'] + $personIndex + 1) ?>"><?= e($peoplePage['offset'] + $personIndex + 1) ?></span></td><td><strong><?= e($person['name']) ?></strong></td><td><?php if (has_privilege('people.manage') && $emailEditingEnabled): ?><form method="post" class="person-email-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_person_email"><input type="hidden" name="person_id" value="<?= e($person['id']) ?>"><input type="hidden" name="return_page" value="people"><input type="email" name="email" maxlength="190" value="<?= e($person['email_change_pending_id'] ? ($person['pending_email_change'] ?? '') : ($person['email'] ?? '')) ?>" placeholder="No email" aria-label="Email for <?= e($person['name']) ?>" <?= $person['email_change_pending_id'] ? 'disabled' : '' ?>><button class="button secondary" type="submit" <?= $person['email_change_pending_id'] ? 'disabled' : '' ?>><?= $person['email_change_pending_id'] ? 'Pending' : ($emailEditNeedsApproval ? 'Request' : 'Save') ?></button><?php if ($emailEditNeedsApproval && !$person['email_change_pending_id']): ?><input class="email-change-reason" name="reason" maxlength="1000" placeholder="Reason for change" required aria-label="Reason for email change for <?= e($person['name']) ?>"><?php elseif ($person['email_change_pending_id']): ?><small class="pending-email-note"><span class="badge pending">Pending approval</span>The proposed email is locked until review is complete.</small><?php endif; ?></form><?php else: ?><?= e($person['email'] ?: '—') ?><?php if (has_privilege('people.manage') && !$emailEditingEnabled): ?><br><span class="badge">Editing disabled</span><?php endif; ?><?php endif; ?></td><td>
                <?php if (has_privilege('people.manage')): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_person_department"><input type="hidden" name="person_id" value="<?= e($person['id']) ?>"><input type="hidden" name="return_page" value="people"><select name="department_id" aria-label="Department for <?= e($person['name']) ?>"><option value="0">No department</option><?php foreach ($departments as $department): if ((int) $department['is_active'] || (int) ($person['department_id'] ?? 0) === (int) $department['id']): ?><option value="<?= e($department['id']) ?>" <?= (int) ($person['department_id'] ?? 0) === (int) $department['id'] ? 'selected' : '' ?>><?= e(($department['location_name'] ?: 'Location not set') . ' — ' . $department['name'] . (!(int) $department['is_active'] ? ' (inactive)' : '')) ?></option><?php endif; endforeach; ?></select><button class="button secondary" type="submit">Save</button></form>
                <?php else: ?><?= e($person['department_name'] ? ($person['department_location'] ?: 'Location not set') . ' · ' . $person['department_name'] : '—') ?><?php endif; ?>
            </td><td><?= e($person['asset_count']) ?></td><td><span class="badge"><?= (int) $person['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                <?php if (has_privilege('people.manage')): ?><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="type" value="person"><input type="hidden" name="id" value="<?= e($person['id']) ?>"><input type="hidden" name="return_page" value="people"><button class="button secondary" type="submit"><?= (int) $person['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></td><?php endif; ?>
            </tr><?php endforeach; ?>
        </tbody></table></div><?php pagination_controls($peoplePage, 'people_page', 'people'); ?></section>
    <?php
} elseif ($page === 'users') {
    $userTotal = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $userPage = pagination_state($userTotal, 'users_page');
    $users = $pdo->query(
        'SELECT u.id, u.name, u.email, u.role_id, u.is_active, r.name AS role_name, p.name AS person_name
         FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN people p ON p.user_id=u.id ORDER BY u.name
         LIMIT ' . $userPage['per_page'] . ' OFFSET ' . $userPage['offset']
    )->fetchAll();
    $roles = $pdo->query('SELECT id, name FROM roles ORDER BY name')->fetchAll();
    $pendingSignupRequests = $pdo->query("SELECT id, name, email, created_at, last_seen_at FROM google_signup_requests WHERE status='Pending' ORDER BY created_at DESC")->fetchAll();
    $assignableUsersStmt = $pdo->prepare('SELECT id, name, email, role_id FROM users WHERE id<>:current_user ORDER BY name');
    $assignableUsersStmt->execute(['current_user' => current_user()['id']]);
    $assignableUsers = $assignableUsersStmt->fetchAll();
    ?>
    <div class="page-heading"><div><h1>User accounts</h1><p class="subtitle">Manage who can access the asset register.</p></div></div>
    <div class="grid-two users-layout"><section class="panel users-create-panel"><div class="panel-head"><div><h2>Add user</h2><span class="panel-caption">Create a Google sign-in account with a name, email, and role.</span></div></div><div class="panel-body"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_user"><input type="hidden" name="return_page" value="users">
        <div class="field"><label for="user_name">Full name *</label><input id="user_name" name="name" required maxlength="120"></div><div class="field"><label for="user_email">Email *</label><input id="user_email" name="email" type="email" required maxlength="190"></div>
        <div class="field"><label for="new_user_role_id">Role *</label><select id="new_user_role_id" name="role_id" required><option value="">Choose a role</option><?php foreach ($roles as $role): ?><option value="<?= e($role['id']) ?>"><?= e($role['name']) ?></option><?php endforeach; ?></select></div><p class="muted">Link this account to a person record later from Settings. The linked person determines which assets appear on the user's dashboard.</p><button type="submit" <?= app_setting('google_auth_enabled', '0') !== '1' ? 'disabled' : '' ?>>Create user</button><?php if (app_setting('google_auth_enabled', '0') !== '1'): ?><p class="muted">Enable Google sign-in in Settings before creating accounts.</p><?php endif; ?>
    </form></div></section>
    <section class="panel users-list-panel"><div class="panel-head"><div><h2>Current users</h2><span class="panel-caption"><?= e($userTotal) ?> account<?= $userTotal === 1 ? '' : 's' ?> in this workspace.</span></div></div><div class="table-wrap"><table><thead><tr><th>User</th><th>Linked person</th><th>Role</th><th>Status</th><th>Account</th></tr></thead><tbody>
        <?php foreach ($users as $user): ?><tr><td><strong><?= e($user['name']) ?></strong><br><span class="muted"><?= e($user['email']) ?></span></td><td><?= e($user['person_name'] ?: 'Not linked') ?></td><td>
            <?php if ((int) $user['id'] !== (int) current_user()['id']): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="assign_role"><input type="hidden" name="user_id" value="<?= e($user['id']) ?>"><input type="hidden" name="return_page" value="users"><select name="role_id" aria-label="Role for <?= e($user['name']) ?>"><?php foreach ($roles as $role): ?><option value="<?= e($role['id']) ?>" <?= (int) $user['role_id'] === (int) $role['id'] ? 'selected' : '' ?>><?= e($role['name']) ?></option><?php endforeach; ?></select><button class="button secondary" type="submit">Save role</button></form>
            <?php else: ?><strong><?= e($user['role_name']) ?></strong> <span class="muted">(you)</span><?php endif; ?>
        </td><td><span class="badge"><?= (int) $user['is_active'] ? 'Active' : 'Inactive' ?></span></td><td>
            <?php if ((int) $user['id'] !== (int) current_user()['id']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="type" value="user"><input type="hidden" name="id" value="<?= e($user['id']) ?>"><input type="hidden" name="return_page" value="users"><button class="button secondary" type="submit"><?= (int) $user['is_active'] ? 'Deactivate' : 'Activate' ?></button></form><?php else: ?><span class="muted">You</span><?php endif; ?>
        </td></tr><?php endforeach; ?>
    </tbody></table></div><?php pagination_controls($userPage, 'users_page', 'users'); ?></section></div>
    <?php if (has_privilege('users.manage')): ?><section class="panel google-signup-requests-panel"><div class="panel-head"><div><h2>Pending Google sign-ups</h2><span class="panel-caption">Assign a role to create the account. Link it to a person from Settings when that record exists.</span></div><span class="badge<?= $pendingSignupRequests ? ' pending' : '' ?>"><?= e(count($pendingSignupRequests)) ?> pending</span></div><?php if ($pendingSignupRequests): ?><div class="table-wrap"><table><thead><tr><th>Person</th><th>First seen</th><th>Last sign-in</th><th>Role</th><th>Action</th></tr></thead><tbody><?php foreach ($pendingSignupRequests as $signup): ?><tr><td><strong><?= e($signup['name']) ?></strong><br><span class="muted"><?= e($signup['email']) ?></span></td><td><?= e($signup['created_at']) ?></td><td><?= e($signup['last_seen_at']) ?></td><td><form method="post" id="signup-review-<?= e($signup['id']) ?>" class="inline-form signup-review-form"><?= csrf_field() ?><input type="hidden" name="action" value="approve_google_signup"><input type="hidden" name="return_page" value="users"><input type="hidden" name="request_id" value="<?= e($signup['id']) ?>"><label class="sr-only" for="signup-role-<?= e($signup['id']) ?>">Role for <?= e($signup['name']) ?></label><select id="signup-role-<?= e($signup['id']) ?>" name="role_id" required><option value="">Choose role</option><?php foreach ($roles as $role): ?><option value="<?= e($role['id']) ?>"><?= e($role['name']) ?></option><?php endforeach; ?></select><input name="decision_note" maxlength="1000" required placeholder="Required approval note" aria-label="Required approval note"></form></td><td><button type="submit" form="signup-review-<?= e($signup['id']) ?>">Approve &amp; create</button></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="panel-body"><p class="muted">No Google sign-ups are waiting for review.</p></div><?php endif; ?></section><?php endif; ?>
    <section class="panel role-assignment-panel"><div class="panel-head"><div><h2>Assign a role</h2><span class="panel-caption">Update access for another account. The role selector starts with that user’s current role.</span></div></div><?php if (!$assignableUsers): ?><div class="panel-body"><p class="muted">There are no other accounts to update yet. Create another user above, then assign their role here or in the user list.</p></div><?php else: ?><div class="panel-body"><form method="post" class="role-assignment-form"><?= csrf_field() ?><input type="hidden" name="action" value="assign_role"><input type="hidden" name="return_page" value="users"><label>User account<select id="assign_role_user_id" name="user_id" data-sync-role-target="assign_role_role_id" required><?php foreach ($assignableUsers as $assignable): ?><option value="<?= e($assignable['id']) ?>" data-role-id="<?= e($assignable['role_id']) ?>"><?= e($assignable['name'] . ' · ' . $assignable['email']) ?></option><?php endforeach; ?></select></label><label>New role<select id="assign_role_role_id" name="role_id" required><?php foreach ($roles as $role): ?><option value="<?= e($role['id']) ?>" <?= (int) ($assignableUsers[0]['role_id'] ?? 0) === (int) $role['id'] ? 'selected' : '' ?>><?= e($role['name']) ?></option><?php endforeach; ?></select></label><button type="submit">Save role assignment</button></form></div><?php endif; ?></section>
    <?php
} elseif ($page === 'roles') {
    $privileges = $pdo->query('SELECT privilege_key, label, description FROM privileges ORDER BY label')->fetchAll();
    $roles = $pdo->query('SELECT id, name, description, is_system FROM roles ORDER BY is_system DESC, name')->fetchAll();
    $rolePermissionMap = [];
    $rolePermissions = $pdo->query(
        'SELECT rp.role_id, p.privilege_key FROM role_privileges rp JOIN privileges p ON p.id=rp.privilege_id'
    )->fetchAll();
    foreach ($rolePermissions as $item) {
        $rolePermissionMap[(int) $item['role_id']][] = $item['privilege_key'];
    }
    ?>
    <div class="page-heading"><div><h1>Roles and privileges</h1><p class="subtitle">Create reusable permission sets, review access, and update custom roles assigned to users.</p></div></div>
    <section class="panel role-panel"><div class="panel-head"><h2>Create a role</h2></div><div class="panel-body">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create_role"><input type="hidden" name="return_page" value="roles">
            <div class="form-grid"><div class="field"><label for="new_role_name">Role name *</label><input id="new_role_name" name="name" required maxlength="80"></div><div class="field"><label for="new_role_description">Description</label><input id="new_role_description" name="description" maxlength="255"></div></div>
            <div class="privilege-manager" data-privilege-manager><div class="privilege-tools"><label class="privilege-search">Search privileges<input type="search" data-privilege-search placeholder="Type a privilege name" autocomplete="off"></label><div class="privilege-bulk-actions"><span data-privilege-count aria-live="polite">0 selected</span><button type="button" class="button secondary" data-select-all-privileges>Select all</button><button type="button" class="button secondary" data-clear-all-privileges>Clear all</button></div></div><div class="privilege-grid" data-privilege-list><?php foreach ($privileges as $privilege): ?><label class="privilege-option"><input type="checkbox" name="privileges[]" value="<?= e($privilege['privilege_key']) ?>"><span><strong><?= e($privilege['label']) ?></strong><small><?= e($privilege['description']) ?></small></span></label><?php endforeach; ?></div></div>
            <button type="submit">Create role</button>
        </form>
    </div></section>
    <div class="role-list">
        <?php foreach ($roles as $role): ?>
            <section class="panel role-panel"><div class="panel-head"><div><h2><?= e($role['name']) ?></h2><p class="subtitle"><?= e($role['description'] ?: 'No description') ?></p></div><div class="role-card-actions"><?php if ((int) $role['is_system']): ?><span class="badge">Built-in</span><?php else: ?><button type="button" class="button secondary" data-open-role-editor data-role-id="<?= e($role['id']) ?>" data-role-name="<?= e($role['name']) ?>" data-role-description="<?= e($role['description'] ?? '') ?>" data-role-privileges="<?= e(json_encode($rolePermissionMap[(int) $role['id']] ?? [])) ?>">Edit role</button><?php endif; ?></div></div>
                <div class="panel-body role-readonly-body"><div class="role-readonly-meta"><div><span class="eyebrow">ROLE NAME</span><strong><?= e($role['name']) ?></strong></div><div><span class="eyebrow">DESCRIPTION</span><span><?= e($role['description'] ?: 'No description') ?></span></div></div><div class="role-readonly-privileges"><strong>Granted privileges</strong><?php $grantedLabels = []; foreach ($privileges as $privilege) { if (in_array($privilege['privilege_key'], $rolePermissionMap[(int) $role['id']] ?? [], true)) { $grantedLabels[] = $privilege['label']; } } ?><p class="privilege-list"><?= $grantedLabels ? e(implode(' · ', $grantedLabels)) : 'No privileges granted' ?></p><span class="muted"><?= (int) $role['is_system'] ? 'Built-in roles are protected.' : 'Role changes apply to all user accounts assigned this role.' ?></span></div></div>
            </section>
        <?php endforeach; ?>
    </div>
    <dialog class="role-editor-dialog" id="role-editor-dialog" aria-labelledby="role-editor-title"><form method="post" class="role-editor-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_role"><input type="hidden" name="return_page" value="roles"><input type="hidden" name="role_id" id="edit-role-id"><div class="role-editor-top"><span class="eyebrow">ROLE ACCESS</span><button type="button" class="button secondary" data-close-role-editor aria-label="Close role editor">×</button></div><h2 id="role-editor-title">Edit role</h2><p class="muted">Adjust the role details and privileges. Changes take effect for all assigned users.</p><div class="form-grid"><div class="field"><label for="edit-role-name">Role name *</label><input id="edit-role-name" name="name" required maxlength="80"></div><div class="field"><label for="edit-role-description">Description</label><input id="edit-role-description" name="description" maxlength="255"></div></div><div class="privilege-manager" data-privilege-manager><div class="privilege-tools"><label class="privilege-search">Search privileges<input type="search" data-privilege-search placeholder="Type a privilege name" autocomplete="off"></label><div class="privilege-bulk-actions"><span data-privilege-count aria-live="polite">0 selected</span><button type="button" class="button secondary" data-select-all-privileges>Select all</button><button type="button" class="button secondary" data-clear-all-privileges>Clear all</button></div></div><div class="privilege-grid" data-privilege-list><?php foreach ($privileges as $privilege): ?><label class="privilege-option"><input type="checkbox" name="privileges[]" value="<?= e($privilege['privilege_key']) ?>"><span><strong><?= e($privilege['label']) ?></strong><small><?= e($privilege['description']) ?></small></span></label><?php endforeach; ?></div></div><div class="role-editor-actions"><button type="button" class="button secondary" data-close-role-editor>Cancel</button><button type="submit">Save role changes</button></div></form></dialog>
    <?php
} elseif ($page === 'categories') {
    $categoryTotal = (int) $pdo->query('SELECT COUNT(*) FROM asset_categories')->fetchColumn();
    $activeCategoryTotal = (int) $pdo->query('SELECT COUNT(*) FROM asset_categories WHERE is_active=1')->fetchColumn();
    $inactiveCategoryTotal = $categoryTotal - $activeCategoryTotal;
    $categories = $pdo->query(
        'SELECT c.*, u.name AS creator_name,
                (SELECT COUNT(*) FROM assets a WHERE a.category=c.name) AS asset_count
         FROM asset_categories c LEFT JOIN users u ON u.id=c.created_by
         ORDER BY c.is_active DESC, c.name'
    )->fetchAll();
    ?>
    <div class="page-heading"><div><span class="eyebrow">INVENTORY CONFIGURATION</span><h1>Asset categories</h1><p class="subtitle">Create and manage the categories available when recording equipment.</p></div><div class="settings-count"><strong><?= e($activeCategoryTotal) ?></strong><span>active categories</span></div></div>
    <div class="grid-two category-layout">
        <section class="panel"><div class="panel-head"><div><h2>Add category</h2><span class="panel-caption">Categories become searchable choices on the asset form.</span></div></div><div class="panel-body">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_asset_category"><input type="hidden" name="return_page" value="categories">
                <div class="field"><label for="asset_category_name">Category name *</label><input id="asset_category_name" name="name" required maxlength="100" placeholder="e.g. Network equipment"><small class="muted">Use a clear name staff can recognize.</small></div>
                <button type="submit">Create category</button>
            </form>
        </div></section>
        <section class="panel category-list-panel"><div class="panel-head"><div><h2>Available categories</h2><span class="panel-caption"><?= e($categoryTotal) ?> total · <?= e($activeCategoryTotal) ?> active · <?= e($inactiveCategoryTotal) ?> inactive</span><small class="muted">Inactive categories remain on existing asset records.</small></div></div><div class="table-wrap"><table><thead><tr><th>Category</th><th>Assets</th><th>Status</th><th></th></tr></thead><tbody>
            <?php foreach ($categories as $category): ?><tr><td><strong><?= e($category['name']) ?></strong><?php if ($category['creator_name']): ?><br><span class="muted">Added by <?= e($category['creator_name']) ?></span><?php endif; ?></td><td><?= e($category['asset_count']) ?></td><td><span class="badge <?= (int) $category['is_active'] ? 'approved' : '' ?>"><?= (int) $category['is_active'] ? 'Active' : 'Inactive' ?></span></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_asset_category"><input type="hidden" name="category_id" value="<?= e($category['id']) ?>"><input type="hidden" name="return_page" value="categories"><button class="button secondary" type="submit"><?= (int) $category['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></td></tr><?php endforeach; ?>
            <?php if (!$categories): ?><tr><td colspan="4" class="empty">No categories yet. Create the first category to use it on asset records.</td></tr><?php endif; ?>
        </tbody></table></div></section>
    </div>
    <?php
} elseif ($page === 'settings') {
    $prefixTotal = (int) $pdo->query('SELECT COUNT(*) FROM asset_tag_prefixes')->fetchColumn();
    $prefixPage = pagination_state($prefixTotal, 'prefixes_page');
    $prefixes = $pdo->query(
        'SELECT * FROM asset_tag_prefixes ORDER BY name
         LIMIT ' . $prefixPage['per_page'] . ' OFFSET ' . $prefixPage['offset']
    )->fetchAll();
    $linkedPeople = $pdo->query('SELECT p.id, p.name, p.email, p.user_id, u.name AS account_name, u.email AS account_email FROM people p LEFT JOIN users u ON u.id=p.user_id ORDER BY p.name')->fetchAll();
    $linkableAccounts = $pdo->query('SELECT id, name, email FROM users WHERE is_active=1 ORDER BY name')->fetchAll();
    $retirementDepartmentSettings = $pdo->query('SELECT d.id, d.name, d.can_receive_retirement_requests, l.name AS location_name FROM departments d LEFT JOIN locations l ON l.id=d.location_id WHERE d.is_active=1 ORDER BY l.name, d.name')->fetchAll();
    $eligibleRetirementDepartmentCount = count(array_filter($retirementDepartmentSettings, static fn($department) => (int) $department['can_receive_retirement_requests'] === 1));
    ?>
    <div class="page-heading settings-heading"><div><span class="eyebrow">CONFIGURATION</span><h1>Settings</h1><p class="subtitle">Manage asset-tag sequences for new records.</p></div><div class="settings-count"><strong><?= e($prefixTotal) ?></strong><span>prefix<?= $prefixTotal === 1 ? '' : 'es' ?> configured</span></div></div>
    <?php $emailEditingEnabledSetting = app_setting('people_email_edit_enabled', '1'); $emailApprovalSetting = app_setting('people_email_edit_requires_approval', '1'); $googleAuthEnabled = app_setting('google_auth_enabled', '0'); $googleClientId = app_setting('google_auth_client_id'); $googleRedirectUri = google_auth_callback_uri(); $googleDomainOnly = app_setting('google_workspace_domain_only', '0'); $googleWorkspaceDomain = app_setting('google_workspace_domain'); $sessionTimeoutMinutes = (int) app_setting('session_timeout_minutes', '480'); $sessionTimeoutOptions = session_timeout_options(); if (!array_key_exists($sessionTimeoutMinutes, $sessionTimeoutOptions)) $sessionTimeoutMinutes = 480; ?>
    <section class="panel people-account-links-panel"><div class="panel-head"><div><h2>Link people to user accounts</h2><span class="panel-caption">A linked person sees their assigned assets and receives handover requests on their dashboard. Each user account can link to one person.</span></div></div><?php if (!$linkedPeople): ?><div class="panel-body"><p class="muted">Add people on the People page before linking user accounts.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Person</th><th>Linked user account</th><th>Action</th></tr></thead><tbody><?php foreach ($linkedPeople as $linkPerson): ?><tr><td><strong><?= e($linkPerson['name']) ?></strong><br><span class="muted"><?= e($linkPerson['email'] ?: 'No email on record') ?></span></td><td><?= e($linkPerson['account_name'] ? $linkPerson['account_name'] . ' · ' . $linkPerson['account_email'] : 'Not linked') ?></td><td><form method="post" class="inline-form account-link-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_person_user_link"><input type="hidden" name="return_page" value="settings"><input type="hidden" name="person_id" value="<?= e($linkPerson['id']) ?>"><label class="sr-only" for="account-link-<?= e($linkPerson['id']) ?>">User account for <?= e($linkPerson['name']) ?></label><select id="account-link-<?= e($linkPerson['id']) ?>" name="user_id" data-searchable-select data-search-placeholder="Search accounts"><option value="0">Not linked</option><?php foreach ($linkableAccounts as $linkableAccount): $linkedToOther = false; foreach ($linkedPeople as $otherPerson) { if ((int) $otherPerson['id'] !== (int) $linkPerson['id'] && (int) ($otherPerson['user_id'] ?? 0) === (int) $linkableAccount['id']) { $linkedToOther = true; break; } } if (!$linkedToOther || (int) $linkPerson['user_id'] === (int) $linkableAccount['id']): ?><option value="<?= e($linkableAccount['id']) ?>" <?= (int) ($linkPerson['user_id'] ?? 0) === (int) $linkableAccount['id'] ? 'selected' : '' ?>><?= e($linkableAccount['name'] . ' · ' . $linkableAccount['email']) ?></option><?php endif; endforeach; ?></select><button class="button secondary" type="submit">Save link</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <section class="panel retirement-department-settings-panel"><div class="panel-head"><div><h2>Department asset receiving</h2><span class="panel-caption"><?= e($eligibleRetirementDepartmentCount) ?> of <?= e(count($retirementDepartmentSettings)) ?> active departments can receive asset transfers. Senders choose an eligible destination, and only linked users in that department can confirm receipt or decline.</span></div></div><?php if (!$retirementDepartmentSettings): ?><div class="panel-body"><p class="muted">Create and activate departments on the Locations page before enabling asset receiving.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Department</th><th>Location</th><th>Eligibility</th><th>Save</th></tr></thead><tbody><?php foreach ($retirementDepartmentSettings as $departmentSetting): ?><tr><td><strong><?= e($departmentSetting['name']) ?></strong></td><td><?= e($departmentSetting['location_name'] ?: 'Shared department') ?></td><td><span class="badge <?= (int) $departmentSetting['can_receive_retirement_requests'] ? 'approved' : '' ?>"><?= (int) $departmentSetting['can_receive_retirement_requests'] ? 'Eligible' : 'Not eligible' ?></span></td><td><form method="post" class="inline-form retirement-eligibility-form"><?= csrf_field() ?><input type="hidden" name="action" value="set_department_retirement_eligibility"><input type="hidden" name="return_page" value="settings"><input type="hidden" name="department_id" value="<?= e($departmentSetting['id']) ?>"><label class="sr-only" for="retirement-eligibility-<?= e($departmentSetting['id']) ?>">Asset receiving eligibility for <?= e($departmentSetting['name']) ?></label><select id="retirement-eligibility-<?= e($departmentSetting['id']) ?>" name="eligible"><option value="0" <?= (int) $departmentSetting['can_receive_retirement_requests'] !== 1 ? 'selected' : '' ?>>Off</option><option value="1" <?= (int) $departmentSetting['can_receive_retirement_requests'] === 1 ? 'selected' : '' ?>>On</option></select><button class="button secondary" type="submit">Save</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <div class="grid-two settings-layout"><section class="panel settings-form-panel"><div class="panel-head"><div><h2>Add tag prefix</h2><span class="panel-caption">Create a clear numbering scheme for an asset group.</span></div></div><div class="panel-body">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_prefix"><input type="hidden" name="return_page" value="settings">
            <div class="field"><label for="prefix_name">Name *</label><input id="prefix_name" name="name" required maxlength="80" placeholder="Laptops"></div>
            <div class="field"><label for="prefix">Prefix *</label><input id="prefix" name="prefix" required maxlength="20" pattern="[A-Za-z0-9_-]{1,20}" placeholder="LAP-"><small class="muted">Letters, numbers, hyphens, and underscores only.</small></div>
            <div class="field"><label for="next_number">Next number</label><input id="next_number" name="next_number" type="number" min="1" value="1" required></div>
            <div class="field"><label for="number_padding">Number width (zero padding)</label><input id="number_padding" name="number_padding" type="number" min="1" max="8" value="4" required></div>
            <button type="submit">Add prefix</button>
        </form>
    </div></section>
    <section class="panel settings-prefix-panel"><div class="panel-head"><div><h2>Tag prefixes</h2><span class="panel-caption">Next available tag is reserved when an asset is created.</span></div></div><div class="table-wrap"><table><thead><tr><th>Name</th><th>Next tag</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($prefixes as $prefix): ?><tr><td><strong><?= e($prefix['name']) ?></strong><br><span class="muted"><?= e($prefix['prefix']) ?></span></td><td><?= e($prefix['prefix'] . str_pad((string) $prefix['next_number'], (int) $prefix['number_padding'], '0', STR_PAD_LEFT)) ?></td><td><span class="badge"><?= (int) $prefix['is_active'] ? 'Active' : 'Inactive' ?></span></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_prefix"><input type="hidden" name="prefix_id" value="<?= e($prefix['id']) ?>"><input type="hidden" name="return_page" value="settings"><button class="button secondary" type="submit"><?= (int) $prefix['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></td></tr><?php endforeach; ?>
    </tbody></table></div><?php pagination_controls($prefixPage, 'prefixes_page', 'prefixes'); ?></section></div>
    <?php $assetFieldLabels = asset_optional_field_labels(); $requiredAssetFields = asset_required_field_keys(); ?>
    <section class="panel asset-required-panel"><div class="panel-head"><div><h2>Required asset fields</h2><span class="panel-caption">Choose which additional details must be entered when a new asset is created.</span></div></div><div class="panel-body">
        <div class="required-field-note"><strong>Always required</strong><span>Name · Category · Location · Asset tag prefix</span></div>
        <form method="post" class="required-fields-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_asset_field_requirements"><input type="hidden" name="return_page" value="settings">
            <div class="required-field-list">
                <?php foreach ($assetFieldLabels as $fieldKey => $fieldLabel): ?><label class="required-field-option"><span><strong><?= e($fieldLabel) ?></strong><small>Require this when adding a new asset.</small></span><input type="checkbox" name="required_fields[]" value="<?= e($fieldKey) ?>" <?= in_array($fieldKey, $requiredAssetFields, true) ? 'checked' : '' ?> aria-label="Require <?= e($fieldLabel) ?>"></label><?php endforeach; ?>
            </div>
            <div class="required-fields-footer"><small class="muted">These rules apply to new assets. They won’t block edits to existing records.</small><button type="submit">Save requirements</button></div>
        </form>
    </div></section>
    <section class="panel session-settings-panel"><div class="panel-head"><div><h2>Session security</h2><span class="panel-caption">Choose how long a signed-in account can remain idle before it must sign in again.</span></div></div><div class="panel-body"><form method="post" class="session-timeout-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_session_timeout"><input type="hidden" name="return_page" value="settings"><label for="session-timeout">Sign out after inactivity</label><select id="session-timeout" name="session_timeout_minutes"><?php foreach ($sessionTimeoutOptions as $minutes => $durationLabel): ?><option value="<?= e($minutes) ?>" <?= $sessionTimeoutMinutes === $minutes ? 'selected' : '' ?>><?= e($durationLabel) ?></option><?php endforeach; ?></select><small class="muted">Using AssetTrack refreshes the timer. After the selected idle period, the user must sign in with Google again.</small><button type="submit">Save session duration</button></form></div></section>
    <section class="panel people-settings-panel"><div class="panel-head"><div><h2>People email controls</h2><span class="panel-caption">Choose who may change people email addresses and whether review is required.</span></div></div><div class="panel-body email-settings-grid">
        <form method="post" class="email-setting-card"><?= csrf_field() ?><input type="hidden" name="action" value="update_app_setting"><input type="hidden" name="return_page" value="settings"><input type="hidden" name="setting_key" value="people_email_edit_enabled"><div><strong>Email editing</strong><small>Allow people managers to update email addresses.</small></div><select name="setting_value" aria-label="Enable people email editing"><option value="1" <?= $emailEditingEnabledSetting === '1' ? 'selected' : '' ?>>On</option><option value="0" <?= $emailEditingEnabledSetting !== '1' ? 'selected' : '' ?>>Off</option></select><button class="button secondary" type="submit">Save</button></form>
        <form method="post" class="email-setting-card"><?= csrf_field() ?><input type="hidden" name="action" value="update_app_setting"><input type="hidden" name="return_page" value="settings"><input type="hidden" name="setting_key" value="people_email_edit_requires_approval"><div><strong>Email approval</strong><small>Require another user with approval access to review changes.</small></div><select name="setting_value" aria-label="Require approval for people email changes"><option value="1" <?= $emailApprovalSetting === '1' ? 'selected' : '' ?>>On</option><option value="0" <?= $emailApprovalSetting !== '1' ? 'selected' : '' ?>>Off</option></select><button class="button secondary" type="submit">Save</button></form>
    </div></section>
    <section class="panel google-auth-settings-panel"><div class="panel-head"><div><h2>Google sign-in</h2><span class="panel-caption">Users must already have an active account. Google login matches their verified email.</span></div><span class="badge <?= $googleAuthEnabled === '1' ? 'approved' : '' ?>"><?= $googleAuthEnabled === '1' ? 'Enabled' : 'Disabled' ?></span></div><div class="panel-body"><form method="post" class="google-auth-settings-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_google_auth_settings"><input type="hidden" name="return_page" value="settings"><div class="form-grid"><div class="field"><label for="google-client-id">OAuth web client ID</label><input id="google-client-id" name="client_id" value="<?= e($googleClientId) ?>" maxlength="255" placeholder="...apps.googleusercontent.com" required></div><div class="field"><label for="google-client-secret">OAuth client secret</label><input id="google-client-secret" name="client_secret" type="password" maxlength="255" autocomplete="new-password" placeholder="Leave blank to keep the saved secret"><small class="muted">The secret is stored in the application database. Never share it.</small></div><div class="field full"><label for="google-redirect-uri">Authorized callback URL</label><input id="google-redirect-uri" name="redirect_uri" type="url" value="<?= e($googleRedirectUri) ?>" placeholder="https://your-domain/google_auth.php?action=callback" required></div></div><div class="google-auth-options"><label class="required-field-option"><span><strong>Allow Google sign-in</strong><small>Use Google authentication for existing active user accounts.</small></span><select name="google_auth_enabled" aria-label="Allow Google sign-in"><option value="0" <?= $googleAuthEnabled !== '1' ? 'selected' : '' ?>>Off</option><option value="1" <?= $googleAuthEnabled === '1' ? 'selected' : '' ?>>On</option></select></label><label class="required-field-option"><span><strong>Restrict to workspace domain</strong><small>Only allow email addresses from the configured domain.</small></span><select name="workspace_domain_only" aria-label="Restrict to workspace domain"><option value="0" <?= $googleDomainOnly !== '1' ? 'selected' : '' ?>>Off</option><option value="1" <?= $googleDomainOnly === '1' ? 'selected' : '' ?>>On</option></select></label><div class="field"><label for="google-workspace-domain">Workspace domain</label><input id="google-workspace-domain" name="workspace_domain" value="<?= e($googleWorkspaceDomain) ?>" placeholder="harvest.org"></div></div><div class="form-actions"><a class="button secondary" href="google_setup.php">Open local setup page</a><button type="submit">Save Google settings</button></div></form></div></section>
    <?php
} elseif ($page === 'approvals') {
    $canReviewBad = has_privilege('assets.bad_approve');
    $canViewBad = $canReviewBad || has_privilege('assets.bad_request');
    $canReviewLocations = has_privilege('locations.approve');
    $canViewLocations = $canReviewLocations || has_privilege('locations.manage');
    $canReviewLifecycle = has_privilege('assets.lifecycle_approve');
    $canReviewCategory = has_privilege('assets.category_approve');
    $canViewCategory = $canReviewCategory || has_privilege('assets.category_request');
    $canReviewDepartments = has_privilege('departments.approve');
    $canViewDepartmentRequests = $canReviewDepartments || has_privilege('departments.request');
    $canViewLifecycle = $canReviewLifecycle || $hasDepartmentApprovalScope || has_privilege('assets.lifecycle_request')
        || has_privilege('assets.assignment_request') || has_privilege('assets.maintenance_request')
        || has_privilege('assets.purchase_request') || has_privilege('assets.disposal_request');
    $canReviewPeople = has_privilege('people.approve');
    $canViewPeopleChanges = $canReviewPeople || has_privilege('people.manage');
    $approvalFrom = (string) ($_GET['from'] ?? date('Y-m-d'));
    $approvalTo = (string) ($_GET['to'] ?? date('Y-m-d'));
    foreach (['approvalFrom', 'approvalTo'] as $dateVariable) {
        if ($$dateVariable !== '' && (!DateTime::createFromFormat('!Y-m-d', $$dateVariable) || DateTime::createFromFormat('!Y-m-d', $$dateVariable)->format('Y-m-d') !== $$dateVariable)) {
            $$dateVariable = date('Y-m-d');
        }
    }
    $approvalVisibility = static function (string $alias, string $historyDate, string $pendingExpression = '') use ($approvalFrom, $approvalTo): array {
        $prefix = 'hist_' . preg_replace('/[^a-z0-9]/i', '', $alias);
        $dateConditions = [];
        $params = [];
        if ($approvalFrom !== '') {
            $dateConditions[] = $historyDate . '>=:' . $prefix . '_from';
            $params[$prefix . '_from'] = $approvalFrom . ' 00:00:00';
        }
        if ($approvalTo !== '') {
            $dateConditions[] = $historyDate . '<:' . $prefix . '_to';
            $params[$prefix . '_to'] = date('Y-m-d H:i:s', strtotime($approvalTo . ' +1 day'));
        }
        $historyCondition = $dateConditions ? '(' . implode(' AND ', $dateConditions) . ')' : '1=1';
        return ['sql' => $pendingExpression !== '' ? '(' . $pendingExpression . ' OR ' . $historyCondition . ')' : $historyCondition, 'params' => $params];
    };

    if ($canViewCategory) {
        $visibility = $approvalVisibility('cat', 'r.reviewed_at', 'r.status="Pending"');
        if ($canReviewCategory) {
            $categoryRequestsStmt = $pdo->prepare('SELECT r.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM asset_category_change_requests r JOIN assets a ON a.id=r.asset_id JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE ' . $visibility['sql'] . ' ORDER BY (r.status="Pending") DESC, r.created_at DESC LIMIT 100');
            $categoryRequestsStmt->execute($visibility['params']);
        } else {
            $categoryRequestsStmt = $pdo->prepare('SELECT r.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM asset_category_change_requests r JOIN assets a ON a.id=r.asset_id JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE r.requested_by=:user_id AND ' . $visibility['sql'] . ' ORDER BY r.created_at DESC LIMIT 100');
            $categoryRequestsStmt->execute($visibility['params'] + ['user_id' => current_user()['id']]);
        }
        $categoryApprovalRequests = $categoryRequestsStmt->fetchAll();
    }
    if ($canViewDepartmentRequests) {
        $visibility = $approvalVisibility('dept', 'r.reviewed_at', 'r.status="Pending"');
        if ($canReviewDepartments) {
            $departmentRequestsStmt = $pdo->prepare('SELECT r.*, from_location.name AS from_location_name, to_location.name AS to_location_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM department_change_requests r LEFT JOIN locations from_location ON from_location.id=r.from_location_id JOIN locations to_location ON to_location.id=r.to_location_id JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE ' . $visibility['sql'] . ' ORDER BY (r.status="Pending") DESC, r.created_at DESC LIMIT 100');
            $departmentRequestsStmt->execute($visibility['params']);
        } else {
            $departmentRequestsStmt = $pdo->prepare('SELECT r.*, from_location.name AS from_location_name, to_location.name AS to_location_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM department_change_requests r LEFT JOIN locations from_location ON from_location.id=r.from_location_id JOIN locations to_location ON to_location.id=r.to_location_id JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE r.requested_by=:user_id AND ' . $visibility['sql'] . ' ORDER BY r.created_at DESC LIMIT 100');
            $departmentRequestsStmt->execute($visibility['params'] + ['user_id' => current_user()['id']]);
        }
        $departmentApprovalRequests = $departmentRequestsStmt->fetchAll();
    }

    if ($canViewPeopleChanges) {
        $visibility = $approvalVisibility('people', 'r.reviewed_at', 'r.status="Pending"');
        if ($canReviewPeople) {
            $peopleChangeStmt = $pdo->prepare('SELECT r.*, p.name AS person_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM people_change_requests r JOIN people p ON p.id=r.person_id JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE ' . $visibility['sql'] . ' ORDER BY (r.status="Pending") DESC, r.created_at DESC LIMIT 100');
            $peopleChangeStmt->execute($visibility['params']);
        } else {
            $peopleChangeStmt = $pdo->prepare('SELECT r.*, p.name AS person_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM people_change_requests r JOIN people p ON p.id=r.person_id JOIN users requester ON requester.id=r.requested_by LEFT JOIN users reviewer ON reviewer.id=r.reviewed_by WHERE r.requested_by=:user_id AND ' . $visibility['sql'] . ' ORDER BY r.created_at DESC LIMIT 100');
            $peopleChangeStmt->execute($visibility['params'] + ['user_id' => current_user()['id']]);
        }
        $peopleChangeRequests = $peopleChangeStmt->fetchAll();
    }
    $stocktakeVisibility = $approvalVisibility('stock', 's.reviewed_at', 's.status="Pending Review"');
    // Cancelled sessions remain in the stocktake register and audit log, but are never review work.
    $stocktakeVisibility['sql'] = '(' . $stocktakeVisibility['sql'] . ') AND s.status<>"Cancelled"';
    if ($canReviewLifecycle) { $stocktakeStmt = $pdo->prepare('SELECT s.*, u.name AS creator_name, (SELECT COUNT(*) FROM stocktake_items i WHERE i.session_id=s.id) AS item_count, (SELECT COUNT(*) FROM stocktake_items i WHERE i.session_id=s.id AND i.verified=1) AS verified_count FROM stocktake_sessions s LEFT JOIN users u ON u.id=s.created_by WHERE ' . $stocktakeVisibility['sql'] . ' ORDER BY (s.status="Pending Review") DESC, COALESCE(s.reviewed_at,s.created_at) DESC LIMIT 100'); $stocktakeStmt->execute($stocktakeVisibility['params']); $pendingStocktakes = $stocktakeStmt->fetchAll(); } else { $pendingStocktakes = []; }

    if ($canViewLifecycle) {
        $lifecycleVisibility = $approvalVisibility('life', 'COALESCE(lr.reviewed_at,lr.recalled_at)', 'lr.status="Pending"');
        if ($canReviewLifecycle) {
            $lifecycleApprovalStmt = $pdo->prepare('SELECT lr.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM asset_lifecycle_requests lr JOIN assets a ON a.id=lr.asset_id JOIN users requester ON requester.id=lr.requested_by LEFT JOIN users reviewer ON reviewer.id=lr.reviewed_by WHERE lr.status<>"Superseded" AND lr.request_type<>"Disposal" AND ' . $lifecycleVisibility['sql'] . ' ORDER BY (lr.status="Pending") DESC, COALESCE(lr.reviewed_at,lr.recalled_at,lr.created_at) DESC LIMIT 100');
            $lifecycleApprovalStmt->execute($lifecycleVisibility['params']);
        } elseif ($hasDepartmentApprovalScope) {
            $lifecycleApprovalStmt = $pdo->prepare('SELECT lr.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM asset_lifecycle_requests lr JOIN assets a ON a.id=lr.asset_id JOIN users requester ON requester.id=lr.requested_by LEFT JOIN users reviewer ON reviewer.id=lr.reviewed_by WHERE lr.status<>"Superseded" AND lr.request_type<>"Disposal" AND ' . $lifecycleVisibility['sql'] . ' ORDER BY (lr.status="Pending") DESC, COALESCE(lr.reviewed_at,lr.recalled_at,lr.created_at) DESC LIMIT 100');
            $lifecycleApprovalStmt->execute($lifecycleVisibility['params'] + ['user_id' => current_user()['id'], 'department_id' => $userDepartmentId]);
        } else {
            $lifecycleApprovalStmt = $pdo->prepare('SELECT lr.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name FROM asset_lifecycle_requests lr JOIN assets a ON a.id=lr.asset_id JOIN users requester ON requester.id=lr.requested_by LEFT JOIN users reviewer ON reviewer.id=lr.reviewed_by WHERE lr.requested_by=:user_id AND lr.status<>"Superseded" AND lr.request_type<>"Disposal" AND ' . $lifecycleVisibility['sql'] . ' ORDER BY COALESCE(lr.reviewed_at,lr.recalled_at,lr.created_at) DESC LIMIT 100');
            $lifecycleApprovalStmt->execute($lifecycleVisibility['params'] + ['user_id' => current_user()['id']]);
        }
        $lifecycleApprovals = $lifecycleApprovalStmt->fetchAll();
    }

    if ($canViewBad) {
        $badVisibility = $approvalVisibility('bad', 'br.reviewed_at', 'br.status="Pending"');
        $approvalTotalStmt = $canReviewBad
            ? $pdo->prepare('SELECT COUNT(*) FROM bad_asset_requests br WHERE ' . $badVisibility['sql'])
            : $pdo->prepare('SELECT COUNT(*) FROM bad_asset_requests br WHERE br.requested_by=:user_id AND ' . $badVisibility['sql']);
        $approvalTotalStmt->execute($badVisibility['params'] + ($canReviewBad ? [] : ['user_id' => current_user()['id']]));
        $approvalPage = pagination_state((int) $approvalTotalStmt->fetchColumn(), 'approvals_page');
        if ($canReviewBad) {
            $requestStmt = $pdo->prepare(
                'SELECT br.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name
                 FROM bad_asset_requests br JOIN assets a ON a.id=br.asset_id
                 JOIN users requester ON requester.id=br.requested_by LEFT JOIN users reviewer ON reviewer.id=br.reviewed_by
                 WHERE ' . $badVisibility['sql'] . ' ORDER BY (br.status="Pending") DESC, br.created_at DESC
                 LIMIT ' . $approvalPage['per_page'] . ' OFFSET ' . $approvalPage['offset']
            );
            $requestStmt->execute($badVisibility['params']);
        } else {
            $requestStmt = $pdo->prepare(
                'SELECT br.*, a.asset_tag, a.name AS asset_name, requester.name AS requester_name, reviewer.name AS reviewer_name
                 FROM bad_asset_requests br JOIN assets a ON a.id=br.asset_id
                 JOIN users requester ON requester.id=br.requested_by LEFT JOIN users reviewer ON reviewer.id=br.reviewed_by
                 WHERE br.requested_by=:user_id AND ' . $badVisibility['sql'] . ' ORDER BY br.created_at DESC
                 LIMIT ' . $approvalPage['per_page'] . ' OFFSET ' . $approvalPage['offset']
            );
            $requestStmt->execute($badVisibility['params'] + ['user_id' => current_user()['id']]);
        }
        $requests = $requestStmt->fetchAll();
    }

    if ($canViewLocations) {
        $locationVisibility = $approvalVisibility('loc', 'lr.reviewed_at', 'lr.status="Pending"');
        $locationCountStmt = $canReviewLocations
            ? $pdo->prepare('SELECT COUNT(*) FROM location_change_requests lr WHERE ' . $locationVisibility['sql'])
            : $pdo->prepare('SELECT COUNT(*) FROM location_change_requests lr WHERE lr.requested_by=:user_id AND ' . $locationVisibility['sql']);
        $locationCountStmt->execute($locationVisibility['params'] + ($canReviewLocations ? [] : ['user_id' => current_user()['id']]));
        $locationApprovalPage = pagination_state((int) $locationCountStmt->fetchColumn(), 'location_approvals_page');
        if ($canReviewLocations) {
            $locationRequestStmt = $pdo->prepare(
                'SELECT lr.*, l.name AS current_location_name, requester.name AS requester_name, reviewer.name AS reviewer_name
                 FROM location_change_requests lr
                 LEFT JOIN locations l ON l.id=lr.location_id
                 JOIN users requester ON requester.id=lr.requested_by
                 LEFT JOIN users reviewer ON reviewer.id=lr.reviewed_by
                 WHERE ' . $locationVisibility['sql'] . ' ORDER BY (lr.status="Pending") DESC, lr.created_at DESC
                 LIMIT ' . $locationApprovalPage['per_page'] . ' OFFSET ' . $locationApprovalPage['offset']
            );
            $locationRequestStmt->execute($locationVisibility['params']);
        } else {
            $locationRequestStmt = $pdo->prepare(
                'SELECT lr.*, l.name AS current_location_name, requester.name AS requester_name, reviewer.name AS reviewer_name
                 FROM location_change_requests lr
                 LEFT JOIN locations l ON l.id=lr.location_id
                 JOIN users requester ON requester.id=lr.requested_by
                 LEFT JOIN users reviewer ON reviewer.id=lr.reviewed_by
                 WHERE lr.requested_by=:user_id AND ' . $locationVisibility['sql'] . ' ORDER BY lr.created_at DESC
                 LIMIT ' . $locationApprovalPage['per_page'] . ' OFFSET ' . $locationApprovalPage['offset']
            );
            $locationRequestStmt->execute($locationVisibility['params'] + ['user_id' => current_user()['id']]);
        }
        $locationRequests = $locationRequestStmt->fetchAll();
    }
    ?>
    <section class="approval-hero"><div><span class="eyebrow">REQUEST CENTER</span><h1>Approvals</h1><p class="subtitle">Review requests, check the details, and record a decision.</p></div><div class="approval-hero-art" aria-hidden="true"><svg viewBox="0 0 120 100"><circle cx="60" cy="50" r="44" fill="#e5f5e8"/><rect x="31" y="25" width="58" height="54" rx="11" fill="#fff"/><path d="M43 40h27M43 51h17" stroke="#a5c9ad" stroke-width="4" stroke-linecap="round"/><circle cx="73" cy="63" r="13" fill="#16803c"/><path d="m67 63 4 4 8-9" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></div></section>
    <section class="panel approval-date-filter"><form method="get" data-auto-submit><input type="hidden" name="page" value="approvals"><label>From date<input type="date" name="from" value="<?= e($approvalFrom) ?>"></label><label>To date<input type="date" name="to" value="<?= e($approvalTo) ?>"></label><span class="auto-filter-hint">Pending requests stay visible · completed decisions show today by default</span><a class="button secondary" href="<?= e('index.php?' . http_build_query(['page' => 'approvals', 'from' => '', 'to' => ''])) ?>">All history</a><a class="button secondary" href="index.php?page=approvals">Today</a></form></section>
    <?php if ($canViewLifecycle): ?><?php $departmentNameById = []; foreach ($pdo->query('SELECT id, name FROM departments')->fetchAll() as $departmentRow) { $departmentNameById[(int) $departmentRow['id']] = $departmentRow['name']; } $locationNameById = []; foreach ($pdo->query('SELECT id, name FROM locations')->fetchAll() as $locationRow) { $locationNameById[(int) $locationRow['id']] = $locationRow['name']; } $personNameById = []; foreach ($pdo->query('SELECT id, name FROM people')->fetchAll() as $personRow) { $personNameById[(int) $personRow['id']] = $personRow['name']; } ?><section class="panel approval-panel"><div class="panel-head"><div><h2>Asset lifecycle requests</h2><span class="panel-caption">Review assignment, maintenance, and purchase changes to asset records.</span></div></div><div class="table-wrap"><table><thead><tr><th>Asset / request</th><th>Requested by</th><th>Request details</th><th>Status</th><th>Review</th></tr></thead><tbody><?php if (!$lifecycleApprovals): ?><tr><td colspan="5" class="empty">No lifecycle requests to show.</td></tr><?php endif; ?><?php foreach ($lifecycleApprovals as $lifecycle): $lifecyclePayload = json_decode($lifecycle['payload_json'], true) ?: []; $destinationDepartmentId = (int) ($lifecyclePayload['department_id'] ?? 0); $departmentReviewer = $hasDepartmentApprovalScope && $lifecycle['request_type'] === 'Disposal' && $destinationDepartmentId === $userDepartmentId; $canReviewThisLifecycle = $canReviewLifecycle || $departmentReviewer; ?><tr><td><?php if (has_privilege('assets.view')): ?><a href="index.php?page=asset&id=<?= e($lifecycle['asset_id']) ?>"><strong><?= e($lifecycle['asset_tag']) ?></strong></a><?php else: ?><strong><?= e($lifecycle['asset_tag']) ?></strong><?php endif; ?><br><?= e($lifecycle['request_type'] === 'Disposal' ? 'Retirement' : $lifecycle['request_type']) ?><br><span class="muted"><?= e($lifecycle['created_at']) ?></span></td><td><?= e($lifecycle['requester_name']) ?></td><td><?= e($lifecycle['reason']) ?><?php if ($lifecycle['request_type'] === 'Disposal'): ?><br><span class="pending-retirement-destination">Receiving department: <?= e($departmentNameById[$destinationDepartmentId] ?? ($lifecyclePayload['department_name'] ?? 'Department unavailable')) ?></span><?php elseif ($lifecyclePayload && $canReviewThisLifecycle && ((int) $lifecycle['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?><details class="audit-details"><summary>Requested changes</summary><dl class="request-change-list"><?php $payloadLabels = ['location_id' => 'Requested location', 'person_id' => 'Requested assignee', 'issue' => 'Issue', 'vendor' => 'Service provider', 'maintenance_id' => 'Maintenance record', 'cost' => 'Cost', 'completion_notes' => 'Completion notes', 'supplier_name' => 'Supplier', 'purchase_order' => 'Purchase order', 'purchase_cost' => 'Purchase cost', 'purchase_date' => 'Purchase date', 'warranty_expiry' => 'Warranty expiry', 'useful_life_months' => 'Useful life']; foreach ($lifecyclePayload as $payloadKey => $payloadValue): if (in_array($payloadKey, ['department_id', 'department_name'], true)) continue; $payloadDisplay = match ($payloadKey) { 'location_id' => $locationNameById[(int) $payloadValue] ?? 'Location unavailable', 'person_id' => (int) $payloadValue > 0 ? ($personNameById[(int) $payloadValue] ?? 'Person unavailable') : 'Not assigned', 'maintenance_id' => 'Record #' . (int) $payloadValue, default => $payloadValue === null || $payloadValue === '' ? 'Not provided' : (string) $payloadValue }; ?><div><dt><?= e($payloadLabels[$payloadKey] ?? ucwords(str_replace('_', ' ', $payloadKey))) ?></dt><dd><?= e($payloadDisplay) ?></dd></div><?php endforeach; ?></dl></details><?php endif; ?></td><td><span class="badge <?= e(strtolower($lifecycle['status'])) ?>"><?= e($lifecycle['status']) ?></span><?php if ($lifecycle['reviewer_name']): ?><br><span class="muted">by <?= e($lifecycle['reviewer_name']) ?></span><?php endif; ?></td><td><?php if ($canReviewThisLifecycle && $lifecycle['status'] === 'Pending' && ((int) $lifecycle['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?><form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_lifecycle"><input type="hidden" name="request_id" value="<?= e($lifecycle['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note"><div class="form-actions"><button type="submit" name="decision" value="Approved">Approve</button><button type="submit" class="button secondary" name="decision" value="Rejected"><?= $lifecycle['request_type'] === 'Disposal' ? 'Decline' : 'Reject' ?></button></div></form><?php elseif ($lifecycle['status'] === 'Pending' && (int) $lifecycle['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()): ?><span class="muted">Another reviewer must decide.</span><?php elseif ($lifecycle['status'] === 'Recalled'): ?><span class="muted">Recall reason: <?= e($lifecycle['recall_note'] ?: '—') ?></span><?php else: ?><?= e($lifecycle['decision_note'] ?: '—') ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
    <?php if ($canViewCategory): ?><section class="panel approval-panel"><div class="panel-head"><div><h2>Asset category corrections</h2><span class="panel-caption">Review requested category changes. Approval updates the asset record.</span></div></div><div class="table-wrap"><table><thead><tr><th>Asset</th><th>Requested by</th><th>Current → proposed</th><th>Reason</th><th>Status / review</th></tr></thead><tbody><?php if (!$categoryApprovalRequests): ?><tr><td colspan="5" class="empty">No category correction requests to show.</td></tr><?php endif; ?><?php foreach ($categoryApprovalRequests as $categoryRequest): ?><tr><td><a href="index.php?page=asset&id=<?= e($categoryRequest['asset_id']) ?>"><strong><?= e($categoryRequest['asset_tag']) ?></strong></a><br><span class="muted"><?= e($categoryRequest['asset_name']) ?></span><br><span class="muted"><?= e($categoryRequest['created_at']) ?></span></td><td><?= e($categoryRequest['requester_name']) ?></td><td><?= e($categoryRequest['old_category']) ?> → <strong><?= e($categoryRequest['new_category']) ?></strong></td><td><?= e($categoryRequest['reason']) ?></td><td><span class="badge <?= e(strtolower($categoryRequest['status'])) ?>"><?= e($categoryRequest['status']) ?></span><?php if ($categoryRequest['reviewer_name']): ?><br><span class="muted">by <?= e($categoryRequest['reviewer_name']) ?></span><?php endif; ?><?php if ($canReviewCategory && $categoryRequest['status'] === 'Pending' && ((int) $categoryRequest['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?><form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_category_change"><input type="hidden" name="request_id" value="<?= e($categoryRequest['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note"><div class="form-actions"><button type="submit" name="decision" value="Approved">Approve</button><button type="submit" class="button secondary" name="decision" value="Rejected">Reject</button></div></form><?php elseif ($categoryRequest['status'] === 'Pending' && (int) $categoryRequest['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()): ?><span class="muted">Another reviewer must decide.</span><?php elseif ($categoryRequest['decision_note']): ?><br><?= e($categoryRequest['decision_note']) ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
    <?php if ($canViewPeopleChanges): ?><section class="panel approval-panel people-email-approval-panel"><div class="panel-head"><div><h2>People email changes</h2><span class="panel-caption">Email edits are logged and reviewed independently when approval is enabled.</span></div><span class="badge"><?= e(count($peopleChangeRequests)) ?> request<?= count($peopleChangeRequests) === 1 ? '' : 's' ?></span></div><div class="table-wrap"><table data-no-table-tools><thead><tr><th>S/N</th><th>Person</th><th>Requested by</th><th>Current → proposed email</th><th>Reason</th><th>Status / review</th></tr></thead><tbody><?php if (!$peopleChangeRequests): ?><tr><td colspan="6" class="empty">No email change requests to show.</td></tr><?php endif; ?><?php foreach ($peopleChangeRequests as $personRequestIndex => $personRequest): ?><tr><td><span class="people-row-number" aria-label="Serial number <?= e($personRequestIndex + 1) ?>"><?= e($personRequestIndex + 1) ?></span></td><td><strong><?= e($personRequest['person_name']) ?></strong><br><span class="muted"><?= e(date('d M Y, H:i', strtotime($personRequest['created_at']))) ?></span></td><td><?= e($personRequest['requester_name']) ?></td><td><span class="email-change-value"><?= e($personRequest['old_value'] ?: '—') ?></span><span class="email-change-arrow" aria-hidden="true">↓</span><strong class="email-change-value"><?= e($personRequest['new_value'] ?: '—') ?></strong></td><td><span class="email-change-reason"><?= e($personRequest['reason'] ?: 'No reason provided') ?></span></td><td><div class="email-review-state"><span class="badge <?= e(strtolower($personRequest['status'])) ?>"><?= e($personRequest['status']) ?></span><?php if ($personRequest['reviewer_name']): ?><span class="muted">Reviewed by <?= e($personRequest['reviewer_name']) ?></span><?php endif; ?></div><?php if ($canReviewPeople && $personRequest['status'] === 'Pending' && ((int) $personRequest['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?><form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_person_email"><input type="hidden" name="request_id" value="<?= e($personRequest['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note"><div class="form-actions"><button type="submit" name="decision" value="Approved">Approve</button><button type="submit" class="button secondary" name="decision" value="Rejected">Reject</button></div></form><?php elseif ($personRequest['status'] === 'Pending' && (int) $personRequest['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()): ?><span class="muted">Another reviewer must decide.</span><?php elseif ($personRequest['decision_note']): ?><span class="email-review-note"><?= e($personRequest['decision_note']) ?></span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
    <?php if ($canReviewLifecycle): ?><section class="panel approval-panel"><div class="panel-head"><div><h2>Stocktake reviews</h2><span class="panel-caption">Administrators can approve any stocktake; other reviewers cannot approve their own.</span></div></div><div class="table-wrap"><table><thead><tr><th>Stocktake</th><th>Created by</th><th>Verified assets</th><th>Status</th><th>Review</th></tr></thead><tbody><?php if (!$pendingStocktakes): ?><tr><td colspan="5" class="empty">No stocktakes awaiting review.</td></tr><?php endif; ?><?php foreach ($pendingStocktakes as $stockSession): ?><tr><td><a href="index.php?page=stocktakes&id=<?= e($stockSession['id']) ?>"><strong><?= e($stockSession['name']) ?></strong></a><br><span class="muted"><?= e($stockSession['created_at']) ?></span></td><td><?= e($stockSession['creator_name'] ?: '—') ?></td><td><?= e($stockSession['verified_count']) ?> / <?= e($stockSession['item_count']) ?></td><td><span class="badge <?= e(strtolower(str_replace(' ', '-', $stockSession['status']))) ?>"><?= e($stockSession['status']) ?></span></td><td><?php if ($stockSession['status'] === 'Pending Review' && ((int) $stockSession['created_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_stocktake"><input type="hidden" name="session_id" value="<?= e($stockSession['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note" aria-label="Required stocktake decision note"><button type="submit" name="decision" value="Approved">Complete</button><button class="button secondary" type="submit" name="decision" value="Rejected">Return</button></form><?php elseif ((int) $stockSession['created_by'] === (int) current_user()['id']): ?><span class="muted">You submitted this stocktake.</span><?php else: ?><span class="muted">No action required.</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
    <?php if ($canViewBad): ?>
        <section class="panel approval-panel"><div class="panel-head"><h2>Bad-condition requests</h2></div><div class="table-wrap"><table><thead><tr><th>Asset</th><th>Requested by</th><th>Reason</th><th>Status</th><th>Review</th></tr></thead><tbody>
            <?php if (!$requests): ?><tr><td colspan="5" class="empty">No bad-condition requests to show.</td></tr><?php endif; ?>
            <?php foreach ($requests as $request): ?><tr>
                <td><a href="index.php?page=asset&id=<?= e($request['asset_id']) ?>"><strong><?= e($request['asset_tag']) ?></strong></a><br><span class="muted"><?= e($request['asset_name']) ?></span></td>
                <td><?= e($request['requester_name']) ?><br><span class="muted"><?= e($request['created_at']) ?></span></td><td><?= e($request['reason']) ?></td>
                <td><span class="badge <?= e(strtolower($request['status'])) ?>"><?= e($request['status']) ?></span><?php if ($request['reviewer_name']): ?><br><span class="muted">by <?= e($request['reviewer_name']) ?></span><?php endif; ?></td>
                <td><?php if ($canReviewBad && $request['status'] === 'Pending' && ((int) $request['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?>
                    <form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_bad_request"><input type="hidden" name="request_id" value="<?= e($request['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note"><div class="form-actions"><button type="submit" name="decision" value="Approved">Approve as bad</button><button type="submit" class="button secondary" name="decision" value="Rejected">Reject</button></div></form>
                <?php elseif ($request['status'] === 'Pending' && (int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()): ?><span class="muted">You initiated this request; another approver must review it.</span>
                <?php else: ?><?= e($request['decision_note'] ?: '—') ?><?php endif; ?></td>
            </tr><?php endforeach; ?>
        </tbody></table></div><?php pagination_controls($approvalPage, 'approvals_page', 'requests'); ?></section>
    <?php endif; ?>

    <?php if ($canViewDepartmentRequests): ?><section class="panel approval-panel"><div class="panel-head"><div><h2>Department and outlet requests</h2><span class="panel-caption">Review new departments and location moves.</span></div></div><div class="table-wrap"><table><thead><tr><th>Department / request</th><th>Requested by</th><th>Location change</th><th>Reason</th><th>Status / review</th></tr></thead><tbody><?php if (!$departmentApprovalRequests): ?><tr><td colspan="5" class="empty">No department requests to show.</td></tr><?php endif; ?><?php foreach ($departmentApprovalRequests as $departmentRequest): ?><tr><td><strong><?= e($departmentRequest['name']) ?></strong><br><?= e($departmentRequest['request_type'] === 'Create' ? 'New department' : 'Move location') ?><br><span class="muted"><?= e($departmentRequest['created_at']) ?></span></td><td><?= e($departmentRequest['requester_name']) ?></td><td><?= e($departmentRequest['from_location_name'] ?: 'Not set') ?> → <strong><?= e($departmentRequest['to_location_name']) ?></strong></td><td><?= e($departmentRequest['reason']) ?></td><td><span class="badge <?= e(strtolower($departmentRequest['status'])) ?>"><?= e($departmentRequest['status']) ?></span><?php if ($departmentRequest['reviewer_name']): ?><br><span class="muted">by <?= e($departmentRequest['reviewer_name']) ?></span><?php endif; ?><?php if ($canReviewDepartments && $departmentRequest['status'] === 'Pending' && ((int) $departmentRequest['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?><form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_department_request"><input type="hidden" name="request_id" value="<?= e($departmentRequest['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note"><div class="form-actions"><button type="submit" name="decision" value="Approved">Approve</button><button type="submit" class="button secondary" name="decision" value="Rejected">Reject</button></div></form><?php elseif ($departmentRequest['status'] === 'Pending' && (int) $departmentRequest['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()): ?><span class="muted">Another reviewer must decide.</span><?php elseif ($departmentRequest['decision_note']): ?><br><?= e($departmentRequest['decision_note']) ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>

    <?php if ($canViewLocations): ?>
        <section class="panel approval-panel"><div class="panel-head"><h2>Location change requests</h2></div><div class="table-wrap"><table><thead><tr><th>Requested change</th><th>Requested by</th><th>Status</th><th>Review</th></tr></thead><tbody>
            <?php if (!$locationRequests): ?><tr><td colspan="4" class="empty">No location change requests to show.</td></tr><?php endif; ?>
            <?php foreach ($locationRequests as $request):
                $requestLocation = $request['current_location_name'] ?: $request['name'];
                $changeLabel = $request['request_type'] === 'Create' ? 'Create location' : $request['request_type'] . ' location';
            ?><tr>
                <td><strong><?= e($changeLabel) ?>: <?= e($requestLocation) ?></strong><?php if ($request['details']): ?><br><span class="muted"><?= e($request['details']) ?></span><?php endif; ?><br><span class="muted"><?= e($request['created_at']) ?></span></td>
                <td><?= e($request['requester_name']) ?></td>
                <td><span class="badge <?= e(strtolower($request['status'])) ?>"><?= e($request['status']) ?></span><?php if ($request['reviewer_name']): ?><br><span class="muted">by <?= e($request['reviewer_name']) ?></span><?php endif; ?></td>
                <td><?php if ($canReviewLocations && $request['status'] === 'Pending' && ((int) $request['requested_by'] !== (int) current_user()['id'] || can_approve_own_requests())): ?>
                    <form method="post" class="review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_location_request"><input type="hidden" name="request_id" value="<?= e($request['id']) ?>"><input type="hidden" name="return_page" value="approvals"><input name="decision_note" maxlength="1000" required placeholder="Required decision note"><div class="form-actions"><button type="submit" name="decision" value="Approved">Approve</button><button type="submit" class="button secondary" name="decision" value="Rejected">Reject</button></div></form>
                <?php elseif ($request['status'] === 'Pending' && (int) $request['requested_by'] === (int) current_user()['id'] && !can_approve_own_requests()): ?><span class="muted">You requested this change; another approver must review it.</span>
                <?php else: ?><?= e($request['decision_note'] ?: '—') ?><?php endif; ?></td>
            </tr><?php endforeach; ?>
        </tbody></table></div><?php pagination_controls($locationApprovalPage, 'location_approvals_page', 'location requests'); ?></section>
    <?php endif; ?>
    <?php
} elseif ($page === 'stocktakes') {
    $sessionId = (int) ($_GET['id'] ?? 0);
    $sessions = $pdo->query('SELECT s.*, creator.name AS creator_name, reviewer.name AS reviewer_name, (SELECT COUNT(*) FROM stocktake_items i WHERE i.session_id=s.id) AS item_count, (SELECT COUNT(*) FROM stocktake_items i WHERE i.session_id=s.id AND i.verified=1) AS verified_count FROM stocktake_sessions s LEFT JOIN users creator ON creator.id=s.created_by LEFT JOIN users reviewer ON reviewer.id=s.reviewed_by ORDER BY s.created_at DESC LIMIT 100')->fetchAll();
    $currentSession = null;
    $items = [];
    if ($sessionId > 0) {
        $sessionStmt = $pdo->prepare('SELECT s.*, (SELECT COUNT(*) FROM stocktake_items i WHERE i.session_id=s.id) AS item_count FROM stocktake_sessions s WHERE s.id=:id');
        $sessionStmt->execute(['id' => $sessionId]);
        $currentSession = $sessionStmt->fetch();
        if ($currentSession) {
            $itemsStmt = $pdo->prepare('SELECT i.*, a.asset_tag, a.name AS asset_name, expected.name AS expected_location, observed.name AS observed_location, checker.name AS checker_name FROM stocktake_items i JOIN assets a ON a.id=i.asset_id LEFT JOIN locations expected ON expected.id=i.expected_location_id LEFT JOIN locations observed ON observed.id=i.observed_location_id LEFT JOIN users checker ON checker.id=i.checked_by WHERE i.session_id=:id ORDER BY i.verified ASC, a.asset_tag');
            $itemsStmt->execute(['id' => $sessionId]);
            $items = $itemsStmt->fetchAll();
        }
    }
    $stocktakeLocations = $pdo->query('SELECT id, name FROM locations ORDER BY name')->fetchAll();
    ?>
    <div class="page-heading"><div><span class="eyebrow">INVENTORY CONTROL</span><h1>Stocktakes</h1><p class="subtitle">Verify assets against their recorded locations and custodians.</p></div></div>
    <?php if (!$currentSession): ?><section class="panel stocktake-create-panel"><div class="panel-head"><div><h2>Start a stocktake</h2><span class="panel-caption">Creates a snapshot of all non-retired assets and records who initiated it.</span></div></div><div class="panel-body"><form method="post" class="stocktake-create-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_stocktake"><input type="hidden" name="return_page" value="stocktakes"><label>Stocktake name<input name="name" required maxlength="160" placeholder="e.g. 2026 annual inventory"></label><label>Notes<input name="notes" maxlength="1000" placeholder="Scope, site, or instructions"></label><button type="submit">Create stocktake</button></form></div></section><?php endif; ?>
    <?php if ($currentSession): ?><section class="panel stocktake-detail-panel"><div class="panel-head"><div><h2><?= e($currentSession['name']) ?></h2><span class="panel-caption">Created <?= e($currentSession['created_at']) ?> · <?= e($currentSession['item_count']) ?> assets in snapshot</span></div><div class="stocktake-detail-actions"><span class="badge <?= strtolower(str_replace(' ', '-', e($currentSession['status']))) ?>"><?= e($currentSession['status']) ?></span><?php if ($currentSession['status'] === 'Open'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_stocktake"><input type="hidden" name="session_id" value="<?= e($sessionId) ?>"><input type="hidden" name="return_page" value="stocktakes"><button type="submit" class="button danger">Cancel test stocktake</button></form><?php endif; ?></div></div><div class="panel-body"><p><?= e($currentSession['notes'] ?: 'Record the location where each asset was physically found.') ?></p><div class="stocktake-progress"><span style="width:<?= e((count($items) ? count(array_filter($items, static fn($item) => (int) $item['verified'] === 1)) / count($items) : 0) * 100) ?>%"></span></div><p class="muted"><?= e(count(array_filter($items, static fn($item) => (int) $item['verified'] === 1)) . ' of ' . count($items)) ?> checked</p></div><div class="table-wrap"><table><thead><tr><th>Asset</th><th>Expected location</th><th>Observed location</th><th>Verification</th><th>Check</th></tr></thead><tbody><?php foreach ($items as $item): ?><tr><td><a href="index.php?page=asset&id=<?= e($item['asset_id']) ?>"><strong><?= e($item['asset_tag']) ?></strong></a><br><?= e($item['asset_name']) ?></td><td><?= e($item['expected_location'] ?: '—') ?></td><td><?= e($item['observed_location'] ?: '—') ?></td><td><?= (int) $item['verified'] ? 'Checked by ' . e($item['checker_name'] ?: 'user') . '<br><span class="muted">' . e($item['checked_at']) . '</span>' : '<span class="badge pending">Not checked</span>' ?></td><td><?php if ($currentSession['status'] === 'Open'): ?><form method="post" class="stocktake-check-form"><?= csrf_field() ?><input type="hidden" name="action" value="verify_stocktake_item"><input type="hidden" name="session_id" value="<?= e($sessionId) ?>"><input type="hidden" name="item_id" value="<?= e($item['id']) ?>"><select name="observed_location_id"><option value="0">Select found location</option><?php foreach ($stocktakeLocations as $stocktakeLocation): ?><option value="<?= e($stocktakeLocation['id']) ?>" <?= (int) ($item['observed_location_id'] ?? 0) === (int) $stocktakeLocation['id'] ? 'selected' : '' ?>><?= e($stocktakeLocation['name']) ?></option><?php endforeach; ?></select><input name="notes" maxlength="500" placeholder="Notes"><button class="button secondary" type="submit">Mark checked</button></form><?php else: ?><?= e($item['notes'] ?: '—') ?><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php if ($currentSession['status'] === 'Open'): ?><div class="panel-body"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="submit_stocktake"><input type="hidden" name="session_id" value="<?= e($sessionId) ?>"><input type="hidden" name="return_page" value="stocktakes"><button type="submit">Submit for independent review</button></form></div><?php endif; ?></section><?php endif; ?>
    <section class="panel stocktake-list-panel"><div class="panel-head"><div><h2>Previous stocktakes</h2><span class="panel-caption"><?= e(count($sessions)) ?> recent sessions</span></div></div><div class="table-wrap"><table><thead><tr><th>Name</th><th>Progress</th><th>Status</th><th>Created by</th><th>Created</th><th></th></tr></thead><tbody><?php if (!$sessions): ?><tr><td class="empty" colspan="6">No stocktakes created yet.</td></tr><?php endif; ?><?php foreach ($sessions as $session): ?><tr><td><strong><?= e($session['name']) ?></strong></td><td><?= e($session['verified_count']) ?> / <?= e($session['item_count']) ?></td><td><span class="badge"><?= e($session['status']) ?></span></td><td><?= e($session['creator_name'] ?: '—') ?></td><td><?= e($session['created_at']) ?></td><td><a class="button secondary" href="index.php?page=stocktakes&id=<?= e($session['id']) ?>">Open</a></td></tr><?php endforeach; ?></tbody></table></div></section>
    <?php
} elseif ($page === 'asset_transfer_note') {
    $transferId = (int) ($_GET['id'] ?? 0);
    $transferStmt = $pdo->prepare('SELECT t.*, a.asset_tag, a.name AS asset_name, a.category, a.serial_number, a.status AS current_asset_status, current_location.name AS current_location_name, sender.name AS sender_name, sender.email AS sender_email, requested_user.name AS initiated_by_name, d.name AS destination_name, destination_location.name AS destination_location_name, source_location.name AS source_location_name, receiver.name AS receiver_name FROM department_asset_transfers t JOIN assets a ON a.id=t.asset_id JOIN people sender ON sender.id=t.from_person_id JOIN users requested_user ON requested_user.id=t.requested_by JOIN departments d ON d.id=t.destination_department_id LEFT JOIN locations source_location ON source_location.id=t.source_location_id LEFT JOIN locations destination_location ON destination_location.id=d.location_id LEFT JOIN locations current_location ON current_location.id=a.location_id LEFT JOIN users receiver ON receiver.id=t.responded_by WHERE t.id=:id');
    $transferStmt->execute(['id' => $transferId]);
    $transferNote = $transferStmt->fetch();
    if (!$transferNote) {
        http_response_code(404);
        echo '<section class="panel panel-body"><h1>Transfer note not found</h1><a href="index.php">Return to dashboard</a></section>';
    } elseif (!has_privilege('reports.department_transfers') && (int) $transferNote['requested_by'] !== (int) current_user()['id'] && (int) $transferNote['destination_department_id'] !== $userDepartmentId) {
        http_response_code(403);
        echo '<section class="panel panel-body"><h1>Transfer note unavailable</h1><p>You do not have access to this department transfer.</p></section>';
    } else {
        $transferNumber = 'TRF-' . date('Y', strtotime($transferNote['initiated_at'])) . '-' . str_pad((string) $transferNote['id'], 6, '0', STR_PAD_LEFT);
        ?>
        <div class="page-heading transfer-note-heading"><div><span class="eyebrow">ASSET MOVEMENT RECORD</span><h1>Department transfer note</h1><p class="subtitle"><?= e($transferNumber) ?> · initiated <?= e($transferNote['initiated_at']) ?></p></div><div class="form-actions"><a class="button secondary" href="index.php">Back to workspace</a><button type="button" onclick="window.print()">Print transfer note</button></div></div>
        <article class="panel transfer-note-document"><div class="transfer-note-banner"><div><span class="eyebrow">HARVEST · ASSET TRACKING</span><h2><?= e($transferNumber) ?></h2><p>Department receipt and assessment record</p></div><span class="badge <?= e(strtolower($transferNote['status'])) ?>"><?= e($transferNote['status'] === 'Accepted' ? 'Received' : $transferNote['status']) ?></span></div>
            <div class="transfer-note-section"><h3>Asset being sent</h3><dl class="request-change-list"><div><dt>Asset tag</dt><dd><?= e($transferNote['asset_tag']) ?></dd></div><div><dt>Asset name</dt><dd><?= e($transferNote['asset_name']) ?></dd></div><div><dt>Category</dt><dd><?= e($transferNote['category']) ?></dd></div><div><dt>Serial number</dt><dd><?= e($transferNote['serial_number'] ?: '—') ?></dd></div><div><dt>Status when sent</dt><dd><?= e($transferNote['asset_status_at_initiation']) ?></dd></div><div><dt>Current asset status</dt><dd><?= e($transferNote['current_asset_status']) ?></dd></div></dl></div>
            <div class="transfer-note-section"><h3>Sender and destination</h3><dl class="request-change-list"><div><dt>Sent by</dt><dd><?= e($transferNote['sender_name']) ?><?= $transferNote['sender_email'] ? ' · ' . e($transferNote['sender_email']) : '' ?></dd></div><div><dt>Initiated by account</dt><dd><?= e($transferNote['initiated_by_name']) ?></dd></div><div><dt>From location</dt><dd><?= e($transferNote['source_location_name'] ?: '—') ?></dd></div><div><dt>Receiving department</dt><dd><?= e($transferNote['destination_name']) ?></dd></div><div><dt>Department location</dt><dd><?= e($transferNote['destination_location_name'] ?: '—') ?></dd></div><div><dt>Initiated at</dt><dd><?= e($transferNote['initiated_at']) ?></dd></div></dl></div>
            <div class="transfer-note-section"><h3>Reason for sending</h3><p><?= nl2br(e($transferNote['reason'])) ?></p></div>
            <div class="transfer-note-section"><h3>Receiving department confirmation</h3><dl class="request-change-list"><div><dt>Current status</dt><dd><?= e($transferNote['status'] === 'Accepted' ? 'Received' : $transferNote['status']) ?></dd></div><div><dt>Received by</dt><dd><?= e($transferNote['status'] === 'Accepted' ? ($transferNote['receiver_name'] ?: '—') : 'Not received') ?></dd></div><div><dt>Time received</dt><dd><?= e($transferNote['received_at'] ?: 'Not received yet') ?></dd></div><div><dt>Decision time</dt><dd><?= e($transferNote['responded_at'] ?: 'Awaiting department response') ?></dd></div><div class="transfer-note-full"><dt><?= e($transferNote['status'] === 'Cancelled' ? 'Recall reason' : 'Department response note') ?></dt><dd><?= e($transferNote['response_note'] ?: '—') ?></dd></div></dl></div>
            <footer class="transfer-note-footer"><span>Sender signature: __________________________</span><span>Receiver signature: __________________________</span></footer>
        </article>
        <?php
    }
} elseif ($page === 'report') {
    $reportKey = (string) ($_GET['report'] ?? '');
    if (!isset($reportCatalog[$reportKey])) {
        http_response_code(404);
        echo '<section class="panel panel-body"><h1>Report not found</h1><p class="muted">Choose a report from the reports page.</p><a class="button secondary" href="index.php?page=reports">Back to reports</a></section>';
    } else {
        $reportInfo = $reportCatalog[$reportKey];
        $locationsForReports = $pdo->query('SELECT id, name FROM locations ORDER BY name')->fetchAll();
        $departmentsForReport = $reportKey === 'department_transfers' ? $pdo->query('SELECT id, name FROM departments WHERE is_active=1 ORDER BY name')->fetchAll() : [];
        $currentStatus = (string) ($_GET['status'] ?? '');
        $currentLocationId = (int) ($_GET['location_id'] ?? 0);
        $currentWarrantyState = (string) ($_GET['warranty_state'] ?? '');
        $reportUsesDailyHistory = in_array($reportKey, ['maintenance', 'assignments', 'stocktakes'], true);
        $currentSearch = trim((string) ($_GET['q'] ?? ''));
        $currentDepartmentId = (int) ($_GET['department_id'] ?? 0);
        $currentStatus = (string) ($_GET['status'] ?? '');
        $reportUsesDailyHistory = $reportUsesDailyHistory || $reportKey === 'department_transfers';
        $defaultReportDate = $reportUsesDailyHistory ? date('Y-m-d') : '';
        $currentFrom = (string) ($_GET['from'] ?? $defaultReportDate);
        $currentTo = (string) ($_GET['to'] ?? $defaultReportDate);
        if ($reportKey === 'department_transfers') {
            $transferPreviewWhere = [];
            $transferPreviewParams = [];
            if (in_array($currentStatus, ['Pending', 'Accepted', 'Declined', 'Cancelled'], true)) { $transferPreviewWhere[] = 't.status=:preview_status'; $transferPreviewParams['preview_status'] = $currentStatus; }
            if ($currentDepartmentId > 0) { $transferPreviewWhere[] = 't.destination_department_id=:preview_department'; $transferPreviewParams['preview_department'] = $currentDepartmentId; }
            if ($currentSearch !== '') {
                $transferPreviewWhere[] = '(CONCAT("TRF-", YEAR(t.initiated_at), "-", LPAD(t.id, 6, "0")) LIKE :preview_note OR a.asset_tag LIKE :preview_tag OR a.name LIKE :preview_asset OR sender.name LIKE :preview_sender OR d.name LIKE :preview_destination OR t.reason LIKE :preview_reason)';
                foreach (['preview_note', 'preview_tag', 'preview_asset', 'preview_sender', 'preview_destination', 'preview_reason'] as $searchKey) { $transferPreviewParams[$searchKey] = '%' . $currentSearch . '%'; }
            }
            if ($currentFrom !== '' && DateTime::createFromFormat('!Y-m-d', $currentFrom)) { $transferPreviewWhere[] = 't.initiated_at>=:preview_from'; $transferPreviewParams['preview_from'] = $currentFrom . ' 00:00:00'; }
            if ($currentTo !== '' && DateTime::createFromFormat('!Y-m-d', $currentTo)) { $transferPreviewWhere[] = 't.initiated_at<:preview_to'; $transferPreviewParams['preview_to'] = date('Y-m-d H:i:s', strtotime($currentTo . ' +1 day')); }
            $transferPreviewFrom = ' FROM department_asset_transfers t JOIN assets a ON a.id=t.asset_id JOIN people sender ON sender.id=t.from_person_id JOIN users initiator ON initiator.id=t.requested_by JOIN departments d ON d.id=t.destination_department_id LEFT JOIN locations source ON source.id=t.source_location_id LEFT JOIN locations destination ON destination.id=d.location_id LEFT JOIN users receiver ON receiver.id=t.responded_by';
            $transferPreviewWhereSql = $transferPreviewWhere ? ' WHERE ' . implode(' AND ', $transferPreviewWhere) : '';
            $transferCountStmt = $pdo->prepare('SELECT COUNT(*)' . $transferPreviewFrom . $transferPreviewWhereSql);
            $transferCountStmt->execute($transferPreviewParams);
            $transferPreviewPage = pagination_state((int) $transferCountStmt->fetchColumn(), 'transfer_report_page');
            $transferPreviewStmt = $pdo->prepare('SELECT t.id, t.initiated_at, t.received_at, t.status, t.reason, t.asset_status_at_initiation, t.response_note, a.asset_tag, a.name AS asset_name, a.status AS current_asset_status, sender.name AS sender_name, initiator.name AS initiator_name, source.name AS source_location, d.name AS destination_department, destination.name AS destination_location, CASE WHEN t.status="Accepted" THEN receiver.name ELSE NULL END AS receiver_name' . $transferPreviewFrom . $transferPreviewWhereSql . ' ORDER BY t.initiated_at DESC LIMIT ' . (int) $transferPreviewPage['per_page'] . ' OFFSET ' . (int) $transferPreviewPage['offset']);
            $transferPreviewStmt->execute($transferPreviewParams);
            $transferPreviewRows = $transferPreviewStmt->fetchAll();
        }
        ?>
        <div class="page-heading report-detail-heading"><div><span class="eyebrow">ANALYSIS &amp; EXPORTS</span><h1><?= e($reportInfo['title']) ?></h1><p class="subtitle"><?= e($reportInfo['description']) ?></p></div><div class="report-detail-mark" aria-hidden="true"><?= e($reportInfo['icon']) ?></div></div>
        <section class="panel report-detail-panel">
            <div class="panel-head"><div><h2>Report filters</h2><span class="panel-caption">Narrow the records included in your export.</span></div><span class="report-format-badge">CSV export</span></div>
            <div class="panel-body">
                <form method="get" action="index.php" class="report-detail-form" data-auto-submit>
                    <input type="hidden" name="page" value="report"><input type="hidden" name="report" value="<?= e($reportKey) ?>">
                    <?php if (in_array($reportKey, ['assets', 'warranties'], true)): ?>
                        <label>Asset status<select name="status"><option value="">Any status</option><?php foreach (['In Stock', 'Assigned', 'In Repair', 'Retired', 'Bad'] as $statusOption): ?><option value="<?= e($statusOption) ?>" <?= $currentStatus === $statusOption ? 'selected' : '' ?>><?= e($statusOption) ?></option><?php endforeach; ?></select></label>
                        <label>Location<select name="location_id" data-searchable-select data-search-placeholder="Search locations"><option value="0">All locations</option><?php foreach ($locationsForReports as $locOption): ?><option value="<?= e($locOption['id']) ?>" <?= $currentLocationId === (int) $locOption['id'] ? 'selected' : '' ?>><?= e($locOption['name']) ?></option><?php endforeach; ?></select></label>
                    <?php endif; ?>
                    <?php if ($reportKey === 'warranties'): ?><label>Warranty period<select name="warranty_state"><option value="" <?= $currentWarrantyState === '' ? 'selected' : '' ?>>All warranties</option><option value="upcoming" <?= $currentWarrantyState === 'upcoming' ? 'selected' : '' ?>>Expiring in 90 days</option><option value="expired" <?= $currentWarrantyState === 'expired' ? 'selected' : '' ?>>Expired</option></select></label><?php endif; ?>
                    <?php if ($reportKey === 'department_transfers'): ?><label>Search<input type="search" name="q" value="<?= e($currentSearch) ?>" placeholder="Transfer note, asset, sender, reason" autocomplete="off"></label><label>Transfer status<select name="status"><option value="">All statuses</option><?php foreach (['Pending', 'Accepted', 'Declined', 'Cancelled'] as $transferStatusOption): ?><option value="<?= e($transferStatusOption) ?>" <?= $currentStatus === $transferStatusOption ? 'selected' : '' ?>><?= e($transferStatusOption) ?></option><?php endforeach; ?></select></label><label>Destination department<select name="department_id" data-searchable-select data-search-placeholder="Search departments"><option value="0">All departments</option><?php foreach ($departmentsForReport as $departmentOption): ?><option value="<?= e($departmentOption['id']) ?>" <?= $currentDepartmentId === (int) $departmentOption['id'] ? 'selected' : '' ?>><?= e($departmentOption['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
                    <label>From date<input type="date" name="from" value="<?= e($currentFrom) ?>"></label><label>To date<input type="date" name="to" value="<?= e($currentTo) ?>"></label>
                    <div class="report-detail-actions"><span class="auto-filter-hint" aria-live="polite"><?= $currentFrom === '' && $currentTo === '' ? 'Showing all matching records' : ($currentFrom === $currentTo ? 'Showing records for the selected day' : 'Showing records for the selected date range') ?> · filters apply automatically</span><a class="button secondary" href="<?= e('index.php?' . http_build_query(['page' => 'report', 'report' => $reportKey, 'from' => '', 'to' => ''])) ?>">All dates</a><?php if ($reportUsesDailyHistory): ?><a class="button secondary" href="index.php?page=report&amp;report=<?= e($reportKey) ?>">Today</a><?php endif; ?><button type="submit" name="export" value="csv">Export <?= e($reportInfo['title']) ?> CSV <span aria-hidden="true">↓</span></button></div>
                </form>
            </div>
        </section>
        <?php if ($reportKey === 'department_transfers'): ?><section class="panel department-transfer-report-panel"><div class="panel-head"><div><h2>Department transfer records</h2><span class="panel-caption"><?= e($transferPreviewPage['total']) ?> matching transfer<?= $transferPreviewPage['total'] === 1 ? '' : 's' ?> · use the filters above to search older records.</span></div></div><div class="table-wrap"><table><thead><tr><th>Transfer note / asset</th><th>Initiated / sent by</th><th>Reason and destination</th><th>Receipt details</th><th>Current status</th></tr></thead><tbody><?php if (!$transferPreviewRows): ?><tr><td colspan="5" class="empty">No department transfers match these filters.</td></tr><?php endif; ?><?php foreach ($transferPreviewRows as $transferRow): $transferRowNumber = 'TRF-' . date('Y', strtotime($transferRow['initiated_at'])) . '-' . str_pad((string) $transferRow['id'], 6, '0', STR_PAD_LEFT); ?><tr><td><a href="index.php?page=asset_transfer_note&amp;id=<?= e($transferRow['id']) ?>"><strong><?= e($transferRowNumber) ?></strong></a><br><strong><?= e($transferRow['asset_tag']) ?></strong><br><?= e($transferRow['asset_name']) ?></td><td><?= e($transferRow['initiated_at']) ?><br><?= e($transferRow['sender_name']) ?><?php if ($transferRow['initiator_name'] !== $transferRow['sender_name']): ?><br><span class="muted">Account: <?= e($transferRow['initiator_name']) ?></span><?php endif; ?></td><td><?= nl2br(e($transferRow['reason'])) ?><br><span class="pending-retirement-destination">To <?= e($transferRow['destination_department']) ?><?= $transferRow['destination_location'] ? ' · ' . e($transferRow['destination_location']) : '' ?></span></td><td><?php if ($transferRow['receiver_name']): ?><strong><?= e($transferRow['receiver_name']) ?></strong><br>Received <?= e($transferRow['received_at']) ?><?php elseif ($transferRow['status'] === 'Pending'): ?><span class="badge pending">Awaiting receipt</span><?php else: ?><?= e($transferRow['status']) ?><?php if ($transferRow['received_at']): ?><br><?= e($transferRow['received_at']) ?><?php endif; ?><?php endif; ?><?php if ($transferRow['response_note']): ?><br><span class="muted"><?= e($transferRow['response_note']) ?></span><?php endif; ?></td><td><span class="badge <?= e(strtolower($transferRow['current_asset_status'])) ?>"><?= e($transferRow['current_asset_status']) ?></span><br><span class="muted">When sent: <?= e($transferRow['asset_status_at_initiation']) ?></span><br><span class="badge"><?= e($transferRow['status']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php pagination_controls($transferPreviewPage, 'transfer_report_page', 'transfers'); ?></section><?php endif; ?>
        <?php
    }
} elseif ($page === 'audit') {
    $auditFilters = ['actor' => trim((string) ($_GET['actor'] ?? '')), 'entity' => trim((string) ($_GET['entity'] ?? '')), 'q' => trim((string) ($_GET['q'] ?? '')), 'from' => trim((string) ($_GET['from'] ?? date('Y-m-d'))), 'to' => trim((string) ($_GET['to'] ?? date('Y-m-d')))];
    $auditWhere = [];
    $auditParams = [];
    if ($auditFilters['actor'] !== '' && ctype_digit($auditFilters['actor'])) { $auditWhere[] = 'al.actor_id=:actor'; $auditParams['actor'] = (int) $auditFilters['actor']; }
    if ($auditFilters['entity'] !== '') { $auditWhere[] = 'al.entity_type=:entity'; $auditParams['entity'] = $auditFilters['entity']; }
    if ($auditFilters['q'] !== '') { $auditWhere[] = '(al.summary LIKE :query_summary OR al.action LIKE :query_action OR al.details_json LIKE :query_details)'; $auditParams['query_summary'] = '%' . $auditFilters['q'] . '%'; $auditParams['query_action'] = '%' . $auditFilters['q'] . '%'; $auditParams['query_details'] = '%' . $auditFilters['q'] . '%'; }
    if ($auditFilters['from'] !== '' && DateTime::createFromFormat('!Y-m-d', $auditFilters['from'])) { $auditWhere[] = 'al.created_at>=:audit_from'; $auditParams['audit_from'] = $auditFilters['from'] . ' 00:00:00'; }
    if ($auditFilters['to'] !== '' && DateTime::createFromFormat('!Y-m-d', $auditFilters['to'])) { $auditWhere[] = 'al.created_at<:audit_to'; $auditParams['audit_to'] = date('Y-m-d H:i:s', strtotime($auditFilters['to'] . ' +1 day')); }
    $auditWhereSql = $auditWhere ? ' WHERE ' . implode(' AND ', $auditWhere) : '';
    $auditCountStmt = $pdo->prepare('SELECT COUNT(*) FROM audit_log al LEFT JOIN users u ON u.id=al.actor_id' . $auditWhereSql);
    $auditCountStmt->execute($auditParams);
    $auditTotal = (int) $auditCountStmt->fetchColumn();
    if (($_GET['export'] ?? '') === 'csv') {
        $exportStmt = $pdo->prepare('SELECT al.created_at, COALESCE(u.name,"System") AS actor_name, al.action, al.summary, al.entity_type, al.entity_id, al.details_json FROM audit_log al LEFT JOIN users u ON u.id=al.actor_id' . $auditWhereSql . ' ORDER BY al.created_at DESC');
        $exportStmt->execute($auditParams);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="assettrack-audit-' . date('Y-m-d') . '.csv"');
        $output = fopen('php://output', 'wb'); fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Date / time', 'Actor', 'Action', 'Summary', 'Record type', 'Record ID', 'Details']);
        while ($eventRow = $exportStmt->fetch(PDO::FETCH_NUM)) { fputcsv($output, array_map(static fn($value) => preg_match('/^[=+@\-]/', (string) $value) ? "'" . $value : (string) ($value ?? ''), $eventRow)); }
        fclose($output); exit;
    }
    $auditPage = pagination_state($auditTotal, 'audit_page');
    $eventsStmt = $pdo->prepare('SELECT al.*, u.name AS actor_name FROM audit_log al LEFT JOIN users u ON u.id=al.actor_id' . $auditWhereSql . ' ORDER BY al.created_at DESC LIMIT ' . $auditPage['per_page'] . ' OFFSET ' . $auditPage['offset']);
    $eventsStmt->execute($auditParams);
    $events = $eventsStmt->fetchAll();
    $auditActors = $pdo->query('SELECT DISTINCT u.id, u.name FROM audit_log al JOIN users u ON u.id=al.actor_id ORDER BY u.name')->fetchAll();
    $auditEntities = $pdo->query('SELECT DISTINCT entity_type FROM audit_log ORDER BY entity_type')->fetchAll(PDO::FETCH_COLUMN);
    ?>
    <div class="page-heading"><div><span class="eyebrow">ACCOUNTABILITY</span><h1>Audit log</h1><p class="subtitle">Search and review who changed what, and when.</p></div><a class="button" href="<?= e('index.php?' . http_build_query(array_merge(['page' => 'audit', 'export' => 'csv'], $auditFilters))) ?>">Export filtered CSV</a></div>
    <form method="get" class="audit-filter-bar" data-auto-submit><input type="hidden" name="page" value="audit"><input name="q" value="<?= e($auditFilters['q']) ?>" placeholder="Search action, summary, or details" autocomplete="off"><select name="actor"><option value="">All users</option><?php foreach ($auditActors as $actor): ?><option value="<?= e($actor['id']) ?>" <?= $auditFilters['actor'] === (string) $actor['id'] ? 'selected' : '' ?>><?= e($actor['name']) ?></option><?php endforeach; ?></select><select name="entity"><option value="">All record types</option><?php foreach ($auditEntities as $entity): ?><option value="<?= e($entity) ?>" <?= $auditFilters['entity'] === $entity ? 'selected' : '' ?>><?= e(ucfirst($entity)) ?></option><?php endforeach; ?></select><input type="date" name="from" value="<?= e($auditFilters['from']) ?>" aria-label="From date"><input type="date" name="to" value="<?= e($auditFilters['to']) ?>" aria-label="To date"><a class="button secondary" href="<?= e('index.php?' . http_build_query(['page' => 'audit', 'from' => '', 'to' => ''])) ?>">All history</a><span class="auto-filter-hint" aria-live="polite">Showing today by default · results update automatically</span></form>
    <section class="panel audit-panel"><div class="panel-head"><div><h2>Activity events</h2><span class="panel-caption"><?= e($auditTotal) ?> matching events · latest first</span></div></div><div class="table-wrap"><table><thead><tr><th>Date / time</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th></tr></thead><tbody>
        <?php if (!$events): ?><tr><td colspan="5" class="empty">No activity recorded yet.</td></tr><?php endif; ?>
        <?php foreach ($events as $event): ?><tr><td><?= e($event['created_at']) ?></td><td><?= e($event['actor_name'] ?: 'System') ?></td><td><strong><?= e($event['summary']) ?></strong><br><span class="muted"><?= e($event['action']) ?></span></td><td><?= e(ucfirst($event['entity_type'])) ?> #<?= e($event['entity_id']) ?><?php if ($event['entity_type'] === 'asset'): ?> · <a href="index.php?page=asset&id=<?= e($event['entity_id']) ?>">View</a><?php endif; ?></td><td><?php if ($event['details_json']): ?><details class="audit-details"><summary>View</summary><pre><?= audit_details($event['details_json']) ?></pre></details><?php else: ?><span class="muted">—</span><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php pagination_controls($auditPage, 'audit_page', 'events'); ?></section>
    <?php
}

page_footer();
