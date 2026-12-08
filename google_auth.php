<?php
declare(strict_types=1);
require __DIR__ . '/app.php';

function google_auth_http(string $url, array $options): array
{
    $context = stream_context_create(['http' => $options + ['timeout' => 15, 'ignore_errors' => true]]);
    $body = @file_get_contents($url, false, $context);
    if (!is_string($body)) {
        throw new RuntimeException('Could not contact Google. Check that PHP can make HTTPS requests.');
    }
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Google returned an unreadable response. Try again.');
    }
    return $decoded;
}

function google_base64url_decode(string $value): string|false
{
    $value = strtr($value, '-_', '+/');
    return base64_decode($value . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
}

function google_der_length(int $length): string
{
    if ($length < 128) return chr($length);
    $encoded = '';
    while ($length > 0) {
        $encoded = chr($length & 0xff) . $encoded;
        $length >>= 8;
    }
    return chr(0x80 | strlen($encoded)) . $encoded;
}

function google_der_integer(string $bytes): string
{
    $bytes = ltrim($bytes, "\0");
    if ($bytes === '') $bytes = "\0";
    if ((ord($bytes[0]) & 0x80) !== 0) $bytes = "\0" . $bytes;
    return "\x02" . google_der_length(strlen($bytes)) . $bytes;
}

function google_jwk_to_pem(array $jwk): string
{
    $modulus = google_base64url_decode((string) ($jwk['n'] ?? ''));
    $exponent = google_base64url_decode((string) ($jwk['e'] ?? ''));
    if ($modulus === false || $exponent === false || $modulus === '' || $exponent === '') throw new RuntimeException('Google returned an invalid verification key.');
    $rsaKey = google_der_integer($modulus) . google_der_integer($exponent);
    $rsaKey = "\x30" . google_der_length(strlen($rsaKey)) . $rsaKey;
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $bitString = "\x03" . google_der_length(strlen($rsaKey) + 1) . "\0" . $rsaKey;
    $publicKey = $algorithm . $bitString;
    $publicKey = "\x30" . google_der_length(strlen($publicKey)) . $publicKey;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($publicKey), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function verify_google_id_token(string $jwt, string $clientId, string $expectedNonce): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new RuntimeException('Google returned an invalid identity token.');
    $header = json_decode((string) google_base64url_decode($parts[0]), true);
    $claims = json_decode((string) google_base64url_decode($parts[1]), true);
    $signature = google_base64url_decode($parts[2]);
    if (!is_array($header) || !is_array($claims) || $signature === false || ($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
        throw new RuntimeException('Google returned an invalid identity token.');
    }
    $discovery = google_auth_http('https://accounts.google.com/.well-known/openid-configuration', ['method' => 'GET', 'header' => "Accept: application/json\r\n"]);
    $jwksUri = (string) ($discovery['jwks_uri'] ?? '');
    if (!str_starts_with($jwksUri, 'https://www.googleapis.com/')) throw new RuntimeException('Google verification keys could not be located.');
    $jwks = google_auth_http($jwksUri, ['method' => 'GET', 'header' => "Accept: application/json\r\n"]);
    $key = null;
    foreach (($jwks['keys'] ?? []) as $candidate) {
        if (is_array($candidate) && ($candidate['kid'] ?? '') === $header['kid'] && ($candidate['kty'] ?? '') === 'RSA' && ($candidate['alg'] ?? 'RS256') === 'RS256') {
            $key = $candidate;
            break;
        }
    }
    if (!$key) throw new RuntimeException('Google verification key expired or changed. Please sign in again.');
    $verified = openssl_verify($parts[0] . '.' . $parts[1], $signature, google_jwk_to_pem($key), OPENSSL_ALGO_SHA256);
    if ($verified !== 1) throw new RuntimeException('Google could not verify this sign-in. Please try again.');
    $audience = $claims['aud'] ?? null;
    $audienceMatches = is_string($audience) ? hash_equals($clientId, $audience) : (is_array($audience) && in_array($clientId, $audience, true));
    if (!$audienceMatches || !in_array($claims['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)
        || (is_array($audience) && isset($claims['azp']) && !hash_equals($clientId, (string) $claims['azp']))
        || (int) ($claims['exp'] ?? 0) <= time() || (int) ($claims['iat'] ?? PHP_INT_MAX) > time() + 60
        || empty($claims['sub']) || empty($expectedNonce) || !hash_equals($expectedNonce, (string) ($claims['nonce'] ?? ''))) {
        throw new RuntimeException('Google sign-in verification expired or did not match this request. Please start again.');
    }
    return $claims;
}

function google_auth_redirect_uri(): string
{
    $stored = app_setting('google_auth_redirect_uri');
    $current = google_auth_callback_uri();
    return $stored === $current ? $stored : $current;
}

$action = (string) ($_GET['action'] ?? 'start');
$clientId = app_setting('google_auth_client_id');
$clientSecret = app_setting('google_auth_client_secret');
$enabled = app_setting('google_auth_enabled', '0') === '1';
if (!$enabled || $clientId === '' || $clientSecret === '') {
    flash('success', 'Google sign-in is not ready. Ask an administrator to configure it, or use password sign-in.');
    redirect('login.php');
}

try {
    if ($action === 'start') {
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $_SESSION['google_oauth_state'] = $state;
        $_SESSION['google_oauth_nonce'] = $nonce;
        $_SESSION['google_oauth_started'] = time();
        $params = [
            'client_id' => $clientId,
            'redirect_uri' => google_auth_redirect_uri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
        ];
        if (app_setting('google_workspace_domain_only', '0') === '1') {
            $workspaceDomain = strtolower(ltrim(app_setting('google_workspace_domain'), '@'));
            if ($workspaceDomain !== '') $params['hd'] = $workspaceDomain;
        }
        redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    if ($action !== 'callback') throw new RuntimeException('This Google sign-in link is invalid.');
    if (!empty($_GET['error'])) throw new RuntimeException('Google sign-in was cancelled or denied. You can try again.');
    $returnedState = (string) ($_GET['state'] ?? '');
    $expectedState = (string) ($_SESSION['google_oauth_state'] ?? '');
    $expectedNonce = (string) ($_SESSION['google_oauth_nonce'] ?? '');
    $started = (int) ($_SESSION['google_oauth_started'] ?? 0);
    unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_nonce'], $_SESSION['google_oauth_started']);
    if ($expectedState === '' || !hash_equals($expectedState, $returnedState) || $started < time() - 600) {
        throw new RuntimeException('Your Google sign-in expired. Please start again.');
    }
    $code = (string) ($_GET['code'] ?? '');
    if ($code === '' || strlen($code) > 4096) throw new RuntimeException('Google did not return a sign-in code. Please try again.');
    $token = google_auth_http('https://oauth2.googleapis.com/token', [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
        'content' => http_build_query([
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => google_auth_redirect_uri(),
            'grant_type' => 'authorization_code',
        ], '', '&', PHP_QUERY_RFC3986),
    ]);
    if (empty($token['id_token'])) throw new RuntimeException('Google did not return an identity token. Check the OAuth setup and try again.');
    $identity = verify_google_id_token((string) $token['id_token'], $clientId, $expectedNonce);
    $email = strtolower(trim((string) ($identity['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($identity['email_verified'])) {
        throw new RuntimeException('Google did not provide a verified email address for this account.');
    }
    if (app_setting('google_workspace_domain_only', '0') === '1') {
        $domain = strtolower(trim(ltrim(app_setting('google_workspace_domain'), '@')));
        if ($domain === '' || strtolower((string) ($identity['hd'] ?? '')) !== $domain || substr($email, -strlen('@' . $domain)) !== '@' . $domain) {
            throw new RuntimeException('Use a verified Google account from the allowed workspace domain.');
        }
    }
    // Keep only the verified email in the server-side session so standby can
    // recheck this same Google identity after an administrator approves it.
    $_SESSION['google_standby_email'] = $email;
    $find = db()->prepare('SELECT u.id, u.name, u.email, u.is_active, u.last_login_at, r.id AS role_id, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE LOWER(u.email)=:email LIMIT 1');
    $find->execute(['email' => $email]);
    $user = $find->fetch();
    if (!$user) {
        $signupName = trim((string) ($identity['name'] ?? ''));
        if ($signupName === '') $signupName = strstr($email, '@', true) ?: $email;
        $signupName = function_exists('mb_substr') ? mb_substr($signupName, 0, 120, 'UTF-8') : substr($signupName, 0, 120);
        $signup = db()->prepare(
            "INSERT INTO google_signup_requests (name, email) VALUES (:name, :email)
             ON DUPLICATE KEY UPDATE name=VALUES(name), status='Pending', user_id=NULL, reviewed_by=NULL, reviewed_at=NULL, last_seen_at=CURRENT_TIMESTAMP"
        );
        $signup->execute(['name' => $signupName, 'email' => $email]);
        redirect('google_standby.php');
    }
    if ((int) $user['is_active'] !== 1) redirect('google_standby.php');
    unset($_SESSION['google_standby_email']);
    $firstGoogleSignIn = $user['last_login_at'] === null;
    $markLogin = db()->prepare('UPDATE users SET last_login_at=CURRENT_TIMESTAMP WHERE id=:id');
    $markLogin->execute(['id' => $user['id']]);
    $permissions = db()->prepare('SELECT p.privilege_key FROM role_privileges rp JOIN privileges p ON p.id=rp.privilege_id WHERE rp.role_id=:role_id');
    $permissions->execute(['role_id' => $user['role_id']]);
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'],
        'role_id' => (int) $user['role_id'], 'role' => $user['role_name'],
        'privileges' => $permissions->fetchAll(PDO::FETCH_COLUMN),
    ];
    $_SESSION['first_google_sign_in'] = $firstGoogleSignIn;
    if ($firstGoogleSignIn) redirect('index.php?page=welcome');
    redirect('index.php');
} catch (Throwable $exception) {
    error_log('Google sign-in: ' . $exception->getMessage());
    flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Google sign-in could not be completed. Check the configuration and try again.');
    redirect('login.php');
}
