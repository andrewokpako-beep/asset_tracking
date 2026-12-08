<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

$error = null;
$databaseAvailable = true;
$activeUser = null;
try {
    $activeUser = current_user();
} catch (PDOException $exception) {
    error_log('AssetTrack login session check: ' . $exception->getMessage());
    $databaseAvailable = false;
    $error = 'AssetTrack could not connect to its database. Please try again shortly or contact your administrator.';
}

if ($activeUser) {
    redirect('index.php');
}
$sessionExpired = !empty($_SESSION['session_expired']);
unset($_SESSION['session_expired']);

$googleEnabled = false;
$workspaceDomainOnly = false;
if ($databaseAvailable) {
    try {
        $googleEnabled = app_setting('google_auth_enabled', '0') === '1'
            && app_setting('google_auth_client_id') !== ''
            && app_setting('google_auth_client_secret') !== '';
        $workspaceDomainOnly = app_setting('google_workspace_domain_only', '0') === '1';
    } catch (PDOException $exception) {
        error_log('AssetTrack login settings: ' . $exception->getMessage());
        $databaseAvailable = false;
        $error = 'AssetTrack could not connect to its database. Please try again shortly or contact your administrator.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    flash('error', 'Password sign-in is disabled. Continue with Google.');
    redirect('login.php');
}
$message = flash('success');
$errorMessage = flash('error');
if ($sessionExpired) {
    $errorMessage = 'Your session expired after inactivity. Please sign in again.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" type="image/png" href="<?= e(public_asset_url('favicon.png')) ?>">
    <title>Sign in · AssetTrack</title>
    <link rel="stylesheet" href="<?= e(public_asset_url('style.css')) ?>">
</head>
<body class="login-page">
<div class="login-wrap" data-toast-success="<?= e($message ?? '') ?>" data-toast-error="<?= e($errorMessage ?? $error ?? '') ?>">
    <div class="brand login-brand"><span class="brand-mark">A</span> AssetTrack</div>
    <section class="panel login-panel">
        <div class="panel-body">
            <span class="eyebrow">YOUR ORGANIZATION WORKSPACE</span><h1 class="login-title">Welcome back</h1>
            <p class="subtitle">Sign in securely to manage your organization's assets.</p>
            <?php if (!$databaseAvailable): ?><div class="login-setup-notice" role="alert"><strong>Database connection unavailable</strong><span><?= e($error) ?></span></div>
            <?php elseif ($googleEnabled): ?><a class="google-signin-button" data-google-signin href="google_auth.php?action=start"><span class="google-g-mark" aria-hidden="true">G</span><span>Continue with Google</span><span class="google-signin-arrow" aria-hidden="true">→</span></a><?php if ($workspaceDomainOnly): ?><p class="google-domain-note">Use your organization's Google Workspace account.</p><?php endif; ?>
            <?php else: ?><div class="login-setup-notice"><strong>Google sign-in needs to be configured.</strong><span>Open the setup page from the XAMPP computer to connect your Google OAuth account.</span><a class="button" href="google_setup.php">Set up Google sign-in</a></div><?php endif; ?>
        </div>
    </section>
</div>
<div class="login-loading-overlay" data-login-loading role="status" aria-live="polite" aria-hidden="true"><div class="login-skeleton-card"><span class="login-skeleton-mark"></span><span class="login-skeleton-line wide"></span><span class="login-skeleton-line medium"></span><span class="login-skeleton-button"></span><strong>Securely signing you in…</strong></div></div>
<script src="<?= e(public_asset_url('app.js')) ?>" defer></script>
</body>
</html>
