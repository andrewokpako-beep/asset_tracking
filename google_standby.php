<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

if (current_user()) redirect('index.php');

$standbyEmail = strtolower(trim((string) ($_SESSION['google_standby_email'] ?? '')));
if ($standbyEmail !== '' && filter_var($standbyEmail, FILTER_VALIDATE_EMAIL)) {
    if (app_setting('google_workspace_domain_only', '0') === '1') {
        $allowedDomain = strtolower(trim(ltrim(app_setting('google_workspace_domain'), '@')));
        $emailDomain = strtolower(substr(strrchr($standbyEmail, '@') ?: '', 1));
        if ($allowedDomain === '' || $emailDomain !== $allowedDomain) unset($_SESSION['google_standby_email']);
    }
    if (!empty($_SESSION['google_standby_email'])) {
        $userStmt = db()->prepare('SELECT u.id, u.name, u.email, u.is_active, u.last_login_at, r.id AS role_id, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE LOWER(u.email)=:email LIMIT 1');
        $userStmt->execute(['email' => $standbyEmail]);
        $approvedUser = $userStmt->fetch();
        if ($approvedUser && (int) $approvedUser['is_active'] === 1) {
            $firstGoogleSignIn = $approvedUser['last_login_at'] === null;
            db()->prepare('UPDATE users SET last_login_at=CURRENT_TIMESTAMP WHERE id=:id')->execute(['id' => $approvedUser['id']]);
            $permissions = db()->prepare('SELECT p.privilege_key FROM role_privileges rp JOIN privileges p ON p.id=rp.privilege_id WHERE rp.role_id=:role_id');
            $permissions->execute(['role_id' => $approvedUser['role_id']]);
            unset($_SESSION['google_standby_email']);
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $approvedUser['id'],
                'name' => $approvedUser['name'],
                'email' => $approvedUser['email'],
                'role_id' => (int) $approvedUser['role_id'],
                'role' => $approvedUser['role_name'],
                'privileges' => $permissions->fetchAll(PDO::FETCH_COLUMN),
            ];
            $_SESSION['first_google_sign_in'] = $firstGoogleSignIn;
            if ($firstGoogleSignIn) redirect('index.php?page=welcome');
            redirect('index.php');
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" type="image/png" href="<?= e(public_asset_url('favicon.png')) ?>"><title>Access setup · AssetTrack</title><link rel="stylesheet" href="<?= e(public_asset_url('style.css')) ?>"></head>
<body class="login-page"><main class="login-wrap"><div class="brand login-brand"><span class="brand-mark">A</span> AssetTrack</div><section class="panel login-panel"><div class="panel-body account-standby-content"><span class="standby-icon" aria-hidden="true">…</span><span class="eyebrow">ACCOUNT ACCESS</span><h1 class="login-title">Your account is on standby</h1><p class="subtitle">Google verified your sign-in, but access is waiting for an administrator.</p><div class="standby-next-step"><strong>What happens next?</strong><span>If this is your first sign-in, your request is in the Users page for review. An administrator will assign your role and may link your account to a People record. After approval, reload this page to continue automatically. If you already had an account, ask an administrator to check its status.</span></div><a class="button" href="login.php">Return to sign in</a></div></section></main></body></html>
