<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

$error = null;
$configured = false;
$tablesReady = true;
$upgradeRequired = false;
try {
    $pdo = db();
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    try {
        $pdo->query('SELECT id FROM roles LIMIT 1');
        $configured = $userCount > 0;
    } catch (PDOException $exception) {
        if ($userCount > 0 && schema_upgrade_error($exception)) {
            $upgradeRequired = true;
            $error = 'This existing database uses the earlier schema. Back it up, then import migrate_roles_approvals_prefixes.sql using phpMyAdmin.';
        } else {
            $tablesReady = false;
            $error = 'Database tables are not ready. Import the current schema.sql into MySQL, then refresh this page.';
        }
    }
} catch (PDOException $exception) {
    $tablesReady = false;
    $error = 'Database is not ready. Check config.php and import schema.sql into MySQL, then refresh this page.';
}

if ($configured) {
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error && !$upgradeRequired) {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter your name and a valid email address.';
    } elseif (strlen($password) < 12) {
        $error = 'Choose a password with at least 12 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The passwords do not match.';
    } else {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                $pdo->rollBack();
                redirect('login.php');
            }
            $stmt = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, role_id)
                 SELECT :name, :email, :password_hash, id FROM roles WHERE name = 'Administrator'"
            );
            $stmt->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $pdo->commit();
            flash('success', 'Administrator created. Sign in to get started.');
            redirect('login.php');
        } catch (PDOException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $error = 'Could not create the administrator. Check the database connection and that the email is not already in use.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="icon" type="image/png" href="<?= e(public_asset_url('favicon.png')) ?>">
    <title>Set up AssetTrack</title>
    <link rel="stylesheet" href="<?= e(public_asset_url('style.css')) ?>">
</head>
<body>
<div class="login-wrap" data-toast-error="<?= e($error ?? '') ?>">
    <div class="brand login-brand"><span class="brand-mark">A</span> AssetTrack</div>
    <section class="panel">
        <div class="panel-body">
            <h1 class="login-title">Create your admin</h1>
            <p class="subtitle">This first account will manage your asset register.</p>
            <?php if ($tablesReady && !$upgradeRequired): ?>
                <form method="post" style="margin-top:22px">
                    <?= csrf_field() ?>
                    <div class="field"><label for="name">Your name</label><input id="name" name="name" required maxlength="120" value="<?= e($_POST['name'] ?? '') ?>"></div>
                    <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" required maxlength="190" value="<?= e($_POST['email'] ?? '') ?>"></div>
                    <div class="field"><label for="password">Password (12+ characters)</label><input id="password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
                    <div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" name="confirm_password" type="password" required minlength="12" autocomplete="new-password"></div>
                    <button type="submit" style="width:100%">Create administrator</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
<script src="<?= e(public_asset_url('app.js')) ?>" defer></script>
</body>
</html>
