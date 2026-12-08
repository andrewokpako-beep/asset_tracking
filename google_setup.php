<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

if (current_user()) redirect('index.php');
$remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$isLocal = in_array($remote, ['127.0.0.1', '::1'], true);
$error = null;
$configured = false;
$pdo = null;
try {
    $pdo = db();
    $configured = app_setting('google_auth_configured', '0') === '1';
} catch (Throwable $exception) {
    $error = 'The database is not available. Start MySQL and refresh this page.';
}

$defaultRedirect = google_auth_callback_uri();
$domainOnly = (string) ($_POST['workspace_domain_only'] ?? ($error ? '0' : app_setting('google_workspace_domain_only', '0')));
$workspaceDomain = trim((string) ($_POST['workspace_domain'] ?? ($error ? '' : app_setting('google_workspace_domain'))));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error && $isLocal && !$configured) {
    verify_csrf();
    $clientId = trim((string) ($_POST['client_id'] ?? ''));
    $clientSecret = trim((string) ($_POST['client_secret'] ?? ''));
    $redirectUri = trim((string) ($_POST['redirect_uri'] ?? ''));
    $parts = parse_url($redirectUri);
    $validRedirect = is_array($parts) && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['https', 'http'], true)
        && isset($parts['host']) && isset($parts['path']) && str_ends_with($parts['path'], '/google_auth.php')
        && (($parts['query'] ?? '') === 'action=callback') && !isset($parts['user']) && !isset($parts['pass'])
        && (strtolower($parts['scheme']) === 'https' || in_array(strtolower((string) $parts['host']), ['localhost', '127.0.0.1', '[::1]', '::1'], true));
    $workspaceDomain = strtolower(ltrim(trim((string) ($_POST['workspace_domain'] ?? '')), '@'));
    $domainOnly = (string) ($_POST['workspace_domain_only'] ?? '0');
    if ($clientId === '' || strlen($clientId) > 255 || $clientSecret === '' || strlen($clientSecret) > 255) {
        $error = 'Enter the OAuth client ID and client secret from Google Cloud Console.';
    } elseif (!$validRedirect) {
        $error = 'Enter a valid HTTPS callback URL ending with /google_auth.php?action=callback. HTTP is allowed only for localhost.';
    } elseif (!in_array($domainOnly, ['0', '1'], true) || ($domainOnly === '1' && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $workspaceDomain))) {
        $error = 'Enter a valid workspace domain, such as harvest.org, or turn off domain restriction.';
    } else {
        $values = [
            'google_auth_client_id' => $clientId,
            'google_auth_client_secret' => $clientSecret,
            'google_auth_redirect_uri' => $redirectUri,
            'google_workspace_domain_only' => $domainOnly,
            'google_workspace_domain' => $workspaceDomain,
            'google_auth_configured' => '1',
            'google_auth_enabled' => '1',
        ];
        $save = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (:setting_key, :setting_value, NULL) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=NULL');
        foreach ($values as $key => $value) $save->execute(['setting_key' => $key, 'setting_value' => $value]);
        flash('success', 'Google sign-in is configured. Sign in with the Google account matching your AssetTrack administrator email.');
        redirect('login.php');
    }
}

$ready = $isLocal && !$configured && !$error;
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" type="image/png" href="<?= e(public_asset_url('favicon.png')) ?>"><title>Google sign-in setup · AssetTrack</title><link rel="stylesheet" href="<?= e(public_asset_url('style.css')) ?>"></head>
<body class="login-page"><main class="login-wrap google-setup-wrap"><div class="brand login-brand"><span class="brand-mark">A</span> AssetTrack</div><section class="panel login-panel"><div class="panel-body">
    <span class="eyebrow">ACCOUNT ACCESS</span><h1 class="login-title">Set up Google sign-in</h1><p class="subtitle">Connect your Google Workspace account to regain access to AssetTrack.</p>
    <?php if ($error): ?><div class="login-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$isLocal): ?><div class="login-alert" role="alert"><strong>Local setup required</strong><br>For security, this setup page only works from the server itself. Open <code>http://localhost/asset_tracking/google_setup.php</code> on the XAMPP computer.</div>
    <?php elseif ($configured): ?><div class="login-alert login-alert-success">Google sign-in has already been configured. Sign in, then manage it from Settings.</div><a class="button" href="login.php">Back to sign in</a>
    <?php elseif ($ready): ?>
        <ol class="google-setup-steps"><li>In <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Cloud Console</a>, configure the OAuth consent screen, then create an OAuth 2.0 <strong>Web application</strong> client.</li><li>If the app is in Testing mode, add the administrator's Google account as a test user.</li><li>Add this callback under Authorized redirect URIs:<code><?= e($defaultRedirect) ?></code></li><li>Copy the client ID and secret into the form below.</li></ol>
        <form method="post" class="google-setup-form"><?= csrf_field() ?><div class="field"><label for="client_id">Google OAuth client ID</label><input id="client_id" name="client_id" required maxlength="255" value="<?= e($_POST['client_id'] ?? '') ?>" placeholder="...apps.googleusercontent.com"></div><div class="field"><label for="client_secret">Google OAuth client secret</label><input id="client_secret" name="client_secret" type="password" required maxlength="255" autocomplete="new-password"></div><div class="field"><label for="redirect_uri">Authorized callback URL</label><input id="redirect_uri" name="redirect_uri" type="url" required value="<?= e($_POST['redirect_uri'] ?? $defaultRedirect) ?>"></div><label class="google-domain-toggle"><input type="checkbox" name="workspace_domain_only" value="1" <?= $domainOnly === '1' ? 'checked' : '' ?>><span><strong>Restrict sign-in to one workspace domain</strong><small>Only allow verified Google accounts from the domain below.</small></span></label><div class="field"><label for="workspace_domain">Workspace domain</label><input id="workspace_domain" name="workspace_domain" value="<?= e($workspaceDomain) ?>" placeholder="harvest.org"><small class="muted">Leave the restriction off to allow any Google domain for existing active users.</small></div><button type="submit" class="google-setup-submit">Save Google settings and enable sign-in <span aria-hidden="true">→</span></button></form>
    <?php endif; ?>
    <p class="login-help"><a href="login.php">Return to password sign-in</a></p>
</div></section></main><script src="<?= e(public_asset_url('app.js')) ?>" defer></script></body></html>
