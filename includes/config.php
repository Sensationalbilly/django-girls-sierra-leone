<?php
declare(strict_types=1);
// Database settings, in order of priority:
//   1. a DATABASE_URL environment variable (mysql://user:pass@host:port/dbname),
//   2. includes/db_settings.php (private, not committed; see db_settings.example.php),
//   3. the local XAMPP defaults below.
// A hosted database such as TiDB Cloud needs TLS; set DB_SSL to true for it.
(function (): void {
    $cfg = ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'django_girls_portal',
            'user' => 'root', 'pass' => '', 'ssl' => false];
    if (is_file(__DIR__ . '/db_settings.php')) {
        $cfg = array_merge($cfg, (array) require __DIR__ . '/db_settings.php');
    }
    $url = getenv('DATABASE_URL');
    if (is_string($url) && $url !== '' && ($u = parse_url($url)) !== false) {
        $cfg['host'] = $u['host'] ?? $cfg['host'];
        $cfg['port'] = (int) ($u['port'] ?? 3306);
        $cfg['user'] = rawurldecode($u['user'] ?? '');
        $cfg['pass'] = rawurldecode($u['pass'] ?? '');
        $cfg['name'] = ltrim($u['path'] ?? '', '/') ?: $cfg['name'];
        $cfg['ssl'] = str_contains($u['host'] ?? '', 'tidbcloud.com') || str_contains($u['query'] ?? '', 'ssl');
    }
    define('DB_HOST', (string) $cfg['host']);
    define('DB_PORT', (int) $cfg['port']);
    define('DB_NAME', (string) $cfg['name']);
    define('DB_USER', (string) $cfg['user']);
    define('DB_PASS', (string) $cfg['pass']);
    define('DB_SSL', (bool) $cfg['ssl']);
})();

/** First CA bundle found on this machine (Linux container or XAMPP on Windows). */
function db_ca_file(): ?string {
    $env = getenv('DB_SSL_CA');
    foreach ([is_string($env) ? $env : '', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem',
              '/etc/pki/tls/certs/ca-bundle.crt', 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
              (string) ini_get('openssl.cafile')] as $f) {
        if ($f !== '' && is_file($f)) return $f;
    }
    return null;
}

// Sierra Leone runs on GMT all year; keep PHP and MySQL on the same clock.
date_default_timezone_set('Africa/Freetown');
require_once __DIR__ . '/curriculum.php';
require_once __DIR__ . '/platform.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false];
        if (DB_SSL) {
            // Pdo\Mysql constants exist from PHP 8.4; older PHP uses the PDO::MYSQL_* names.
            $mysql = class_exists('Pdo\\Mysql') ? 'Pdo\\Mysql::' : 'PDO::MYSQL_';
            $ca = db_ca_file();
            if ($ca !== null) $options[constant($mysql . 'ATTR_SSL_CA')] = $ca;
            $options[constant($mysql . 'ATTR_SSL_VERIFY_SERVER_CERT')] = true;
        }
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            $options
        );
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}
function e(?string $s): string { return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function csrf_ok(): bool {
    return isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) && hash_equals(csrf_token(), $_POST['csrf_token']);
}
function redirect(string $path): never { header('Location: ' . $path); exit; }
function signed_in(): bool { return isset($_SESSION['user_id']) && is_int($_SESSION['user_id']); }
function require_auth(): void { if (!signed_in()) redirect('login.php'); enforce_active_account(); }
function flash(string $kind, string $message): void { $_SESSION['flash'] = [$kind, $message]; }
function display_flash(): void {
    if (isset($_SESSION['flash'])) {
        [$kind, $message] = $_SESSION['flash'];
        echo '<div class="alert alert-' . e($kind) . '" role="status">' . e($message) . '</div>';
        unset($_SESSION['flash']);
    }
}
function fmt_date(string $ts, string $format = 'j M Y'): string { return date($format, strtotime($ts)); }
/** Short, human-readable label for a user agent string, e.g. "Chrome on Windows". */
function device_label(string $ua): string {
    $browser = match (true) {
        str_contains($ua, 'Edg/') => 'Edge',
        str_contains($ua, 'OPR/') => 'Opera',
        str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/') => 'Chrome',
        str_contains($ua, 'Safari/') => 'Safari',
        default => 'Unknown browser',
    };
    $os = match (true) {
        str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS') => 'macOS',
        str_contains($ua, 'Linux') => 'Linux',
        default => '',
    };
    return $os === '' ? $browser : "$browser on $os";
}

// Profile photos are stored under uploads/avatars with random names; only the file name goes in the database.
const AVATAR_DIR = __DIR__ . '/../uploads/avatars';
const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
const AVATAR_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

function avatar_url(?string $file): ?string {
    return $file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file) ? 'uploads/avatars/' . $file : null;
}
function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? ''; $last = count($parts) > 1 ? end($parts) : '';
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1)) ?: '?';
}
/**
 * Validate and save an uploaded photo from $_FILES. Returns the stored file name,
 * or null when no file was sent or it was rejected (then $error explains why).
 */
function store_avatar(array $file, ?string &$error): ?string {
    $error = null;
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_NO_FILE) return null;
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > AVATAR_MAX_BYTES) {
        $error = 'Your photo must be 2 MB or smaller.'; return null;
    }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        $error = 'Your photo could not be uploaded. Please try again.'; return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $size = @getimagesize($file['tmp_name']);
    if (!isset(AVATAR_TYPES[$mime]) || !$size || ($size['mime'] ?? '') !== $mime) {
        $error = 'Choose a JPG, PNG or WebP image.'; return null;
    }
    if ($size[0] > 5000 || $size[1] > 5000) {
        $error = 'Your photo is too large. Use an image under 5000 x 5000 pixels.'; return null;
    }
    if (!is_dir(AVATAR_DIR) && !mkdir(AVATAR_DIR, 0755, true)) {
        $error = 'Your photo could not be saved. Please try again.'; return null;
    }
    $name = bin2hex(random_bytes(16)) . '.' . AVATAR_TYPES[$mime];
    if (!move_uploaded_file($file['tmp_name'], AVATAR_DIR . '/' . $name)) {
        $error = 'Your photo could not be saved. Please try again.'; return null;
    }
    return $name;
}
function delete_avatar(?string $file): void {
    if (avatar_url($file) !== null && is_file(AVATAR_DIR . '/' . $file)) unlink(AVATAR_DIR . '/' . $file);
}
/** Round profile picture, falling back to the person's initials. */
function avatar_html(?string $file, string $name, string $class = 'avatar'): string {
    $url = avatar_url($file);
    return $url
        ? '<span class="' . e($class) . '" data-avatar><img src="' . e($url) . '" alt=""></span>'
        : '<span class="' . e($class) . ' avatar-initials" data-avatar aria-hidden="true">' . e(initials($name)) . '</span>';
}

// ---- Returning users -------------------------------------------------------
// "Keep me signed in" uses a selector:validator cookie (validator stored hashed, rotated on use).
// Separately, a random device cookie lets the sign-in page list accounts used on this browser.
const REMEMBER_COOKIE = 'dg_remember';
const DEVICE_COOKIE = 'dg_device';
const REMEMBER_DAYS = 30;
const DEVICE_DAYS = 180;

function app_path(): string {
    return rtrim(str_replace(chr(92), '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
}
function set_app_cookie(string $name, string $value, int $expires): void {
    setcookie($name, $value, [
        'expires' => $expires, 'path' => app_path(), 'httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    if ($expires > time()) $_COOKIE[$name] = $value; else unset($_COOKIE[$name]);
}

/** Start an authenticated session for a user row (needs id, name, avatar). */
function sign_in_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_avatar'] = $user['avatar'] ?? null;
    $_SESSION['user_email'] = $user['email'] ?? null;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO login_events (user_id,ip_address,user_agent) VALUES (:id,:ip,:ua)')->execute([
        'id' => $user['id'],
        'ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);
}

function remember_issue(int $user_id): void {
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_DAYS * 86400;
    db()->prepare('INSERT INTO remember_tokens (user_id,selector,validator_hash,expires_at) VALUES (:u,:s,:h,FROM_UNIXTIME(:e))')
        ->execute(['u' => $user_id, 's' => $selector, 'h' => hash('sha256', $validator), 'e' => $expires]);
    set_app_cookie(REMEMBER_COOKIE, "$selector:$validator", $expires);
}
/** @return array{0:string,1:string}|null */
function remember_cookie_parts(): ?array {
    $raw = (string)($_COOKIE[REMEMBER_COOKIE] ?? '');
    return preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $raw, $m) ? [$m[1], $m[2]] : null;
}
/** Revoke this browser's remember token (used on sign-out). */
function remember_forget(): void {
    if ($parts = remember_cookie_parts()) {
        try { db()->prepare('DELETE FROM remember_tokens WHERE selector = :s')->execute(['s' => $parts[0]]); }
        catch (PDOException $ex) { /* cookie is cleared below either way */ }
    }
    if (isset($_COOKIE[REMEMBER_COOKIE])) set_app_cookie(REMEMBER_COOKIE, '', time() - 3600);
}
/** Revoke every remember token for a user, e.g. after a password change. */
function remember_revoke_all(int $user_id): void {
    db()->prepare('DELETE FROM remember_tokens WHERE user_id = :u')->execute(['u' => $user_id]);
}
/** If there is no session but a valid remember cookie, sign the person back in. */
function remember_login(): void {
    if (signed_in() || !isset($_COOKIE[REMEMBER_COOKIE])) return;
    $parts = remember_cookie_parts();
    if (!$parts) { set_app_cookie(REMEMBER_COOKIE, '', time() - 3600); return; }
    [$selector, $validator] = $parts;
    try {
        $stmt = db()->prepare('SELECT t.id AS token_id, t.validator_hash, u.id, u.name, u.email, u.avatar
            FROM remember_tokens t JOIN users u ON u.id = t.user_id
            WHERE t.selector = :s AND t.expires_at > NOW() AND u.status = \'active\' AND u.email_verified_at IS NOT NULL LIMIT 1');
        $stmt->execute(['s' => $selector]);
        $row = $stmt->fetch();
        if (!$row) { set_app_cookie(REMEMBER_COOKIE, '', time() - 3600); return; }
        if (!hash_equals($row['validator_hash'], hash('sha256', $validator))) {
            // Right selector, wrong validator: the token may have been copied. Revoke all of them.
            remember_revoke_all((int)$row['id']);
            set_app_cookie(REMEMBER_COOKIE, '', time() - 3600);
            return;
        }
        db()->prepare('DELETE FROM remember_tokens WHERE id = :id')->execute(['id' => $row['token_id']]);
        sign_in_user($row);
        remember_issue((int)$row['id']);
        device_remember_account((int)$row['id']);
    } catch (PDOException $ex) {
        // Database unavailable: carry on as a guest.
    }
}

function device_hash(bool $create): ?string {
    $id = (string)($_COOKIE[DEVICE_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
        if (!$create) return null;
        $id = bin2hex(random_bytes(16));
    }
    if ($create) set_app_cookie(DEVICE_COOKIE, $id, time() + DEVICE_DAYS * 86400);
    return hash('sha256', $id);
}
function device_remember_account(int $user_id): void {
    db()->prepare('INSERT INTO known_accounts (device_hash,user_id) VALUES (:d,:u) ON DUPLICATE KEY UPDATE last_used_at = CURRENT_TIMESTAMP')
        ->execute(['d' => device_hash(true), 'u' => $user_id]);
}
function device_forget_account(int $user_id): void {
    if ($hash = device_hash(false)) {
        db()->prepare('DELETE FROM known_accounts WHERE device_hash = :d AND user_id = :u')->execute(['d' => $hash, 'u' => $user_id]);
    }
}
/** Accounts used on this browser in the last DEVICE_DAYS days, most recent first. */
function device_accounts(): array {
    $hash = device_hash(false);
    if (!$hash) return [];
    try {
        $stmt = db()->prepare('SELECT u.id, u.name, u.email, u.avatar, k.last_used_at
            FROM known_accounts k JOIN users u ON u.id = k.user_id
            WHERE k.device_hash = :d AND k.last_used_at > NOW() - INTERVAL ' . DEVICE_DAYS . ' DAY
            ORDER BY k.last_used_at DESC LIMIT 5');
        $stmt->execute(['d' => $hash]);
        return $stmt->fetchAll();
    } catch (PDOException $ex) { return []; }
}

function wants_json(): bool {
    return str_contains((string)($_SERVER["HTTP_ACCEPT"] ?? ""), "application/json");
}
function json_out(array $data, int $status = 200): never {
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    echo json_encode($data);
    exit;
}
/** Name, email and photo of the signed-in person for the header; fills gaps from the database once. */
function current_user_brief(): array {
    if (!signed_in()) return [];
    if (!array_key_exists("user_email", $_SESSION) || $_SESSION["user_email"] === null) {
        try {
            $stmt = db()->prepare("SELECT name,email,avatar FROM users WHERE id = :id");
            $stmt->execute(["id" => $_SESSION["user_id"]]);
            if ($row = $stmt->fetch()) {
                $_SESSION["user_name"] = $row["name"];
                $_SESSION["user_email"] = $row["email"];
                $_SESSION["user_avatar"] = $row["avatar"];
            }
        } catch (PDOException $ex) { /* header falls back to what the session has */ }
    }
    return ["name" => (string)($_SESSION["user_name"] ?? ""), "email" => (string)($_SESSION["user_email"] ?? ""), "avatar" => $_SESSION["user_avatar"] ?? null];
}

remember_login();

// Event reminders are checked during ordinary page visits (free hosting has no scheduler).
require_once __DIR__ . '/reminders.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try { run_due_reminders(); } catch (Throwable $ex) { error_log('Reminders: ' . $ex->getMessage()); }
}

/** Inline stroke icon (24px grid). Decorative: hidden from screen readers. */
/** The "Django Girls" logo, drawn inline so it reads well on light and dark backgrounds. */
function wordmark(): string {
    return '<svg class="wordmark" viewBox="0 0 300 76" width="150" height="38" role="img" aria-label="Django Girls"><text x="0" y="54" font-family="\'Segoe UI\', Helvetica, Arial, sans-serif" font-size="50" font-weight="700" letter-spacing="-1.5">Django <tspan>Girls</tspan></text></svg>';
}

function icon(string $name, int $size = 18): string {
    static $paths = [
        'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>',
        'moon'     => '<path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11z"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
        'lock'     => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'exit'     => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 17l-5-5 5-5"/><path d="M5 12h11"/>',
        'camera'   => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/>',
        'book'     => '<path d="M3 5c3-1 6-1 9 1 3-2 6-2 9-1v14c-3-1-6-1-9 1-3-2-6-2-9-1z"/><path d="M12 6v14"/>',
        'flame'    => '<path d="M12 3c1 4 5 5 5 10a5 5 0 0 1-10 0c0-2 1-3 2-4 0 2 1 3 2 3 0-3-1-5 1-9z"/>',
        'target'   => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'award'    => '<circle cx="12" cy="9" r="6"/><path d="M8.5 14 7 22l5-3 5 3-1.5-8"/>',
        'flag'     => '<path d="M5 21V4h11l-2 4 2 4H5"/>',
        'layers'   => '<path d="M12 3 2 8l10 5 10-5-10-5z"/><path d="M2 13l10 5 10-5"/>',
        'half'     => '<circle cx="12" cy="12" r="9"/><path d="M12 3v18"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor" stroke="none"/>',
        'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18"/><path d="M12 3a14 14 0 0 0 0 18"/>',
        'bolt'     => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>',
        'cap'      => '<path d="M2 9l10-5 10 5-10 5-10-5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
        'check'    => '<path d="M5 12.5l4.5 4.5L19 7"/>',
        'external' => '<path d="M14 4h6v6"/><path d="M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'note'     => '<path d="M5 4h14v12l-4 4H5z"/><path d="M15 20v-4h4"/><path d="M9 9h6M9 13h4"/>',
        'shield'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
        'pencil'   => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'device'   => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
        'arrow'    => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
        'bell'     => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c1-3.5 3.5-5.5 6.5-5.5s5.5 2 6.5 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14.5c2.2 0 3.8 1.5 4.5 4"/>',
        'chat'     => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>',
        'pin'      => '<path d="M9 3h6l-1 6 4 4H6l4-4z"/><path d="M12 13v8"/>',
        'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l5 5"/>',
        'map'      => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'video'    => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3"/>',
        'file'     => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9 13h6M9 17h4"/>',
        'link'     => '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1"/><path d="M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
        'chart'    => '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M8 16v-5M12 16V8M16 16v-3"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'trash'    => '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/>',
        'download' => '<path d="M12 4v11"/><path d="M7 10l5 5 5-5"/><path d="M5 20h14"/>',
        'star'     => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        'bookmark' => '<path d="M6 3h12v18l-6-4-6 4z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
        'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'x'        => '<path d="M6 6l12 12M18 6L6 18"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/>',
    ];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}
