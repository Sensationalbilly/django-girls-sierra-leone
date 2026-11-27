<?php
// Helpers for the community platform: roles, interests, notifications, formatting.
// Loaded by config.php, so every page has them.

/** The signed-in member's row, read once per request. Null for guests. */
function me(): ?array {
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (!signed_in()) return null;
    try {
        $stmt = db()->prepare('SELECT id,name,email,email_verified_at,avatar,role,status,bio,location,skill_level,is_mentor,mentor_intent,mentor_capacity,weekly_goal,created_at FROM users WHERE id = :id');
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
    } catch (PDOException $ex) { $user = null; }
    return $user;
}
function is_admin(): bool { $u = me(); return $u !== null && $u['role'] === 'admin'; }

/** Signed out, deleted or suspended accounts lose their session immediately. */
function enforce_active_account(): void {
    $u = me();
    if ($u !== null && $u['status'] === 'active' && $u['email_verified_at'] !== null) return;
    remember_forget();
    $_SESSION = [];
    session_regenerate_id(true);
    flash('error', !$u ? 'Please sign in again.' : ($u['status'] !== 'active' ? 'Your account has been suspended. Contact the organisers if you think this is a mistake.' : 'Please confirm your email address before signing in.'));
    redirect('login.php');
}
function require_admin(): void {
    require_auth();
    if (!is_admin()) { http_response_code(403); flash('error', 'Only administrators can open that page.'); redirect('dashboard.php'); }
}
/** Stop unless this is a POST carrying a valid CSRF token. */
function require_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) {
        if (wants_json()) json_out(['ok' => false, 'message' => 'Your session expired. Refresh the page.'], 403);
        flash('error', 'Your form expired. Please try again.');
        redirect(safe_back('dashboard.php'));
    }
}
/** A same-site page to return to after an action ("events.php?x=1"), never an outside URL. */
function safe_back(string $fallback): string {
    $back = (string)($_POST['back'] ?? $_GET['back'] ?? '');
    return preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_=&%.+-]*)?(#[A-Za-z0-9_-]+)?$/', $back) ? $back : $fallback;
}
function db_fail(): never { http_response_code(503); exit('Database unavailable. Please try again later.'); }

// ---- Interests ----------------------------------------------------------------
/** @return array<int,array{id:int,slug:string,name:string}> keyed by id */
function all_interests(): array {
    static $rows = null;
    if ($rows === null) {
        $rows = [];
        foreach (db()->query('SELECT id,slug,name FROM interests ORDER BY name')->fetchAll() as $r) $rows[(int)$r['id']] = $r;
    }
    return $rows;
}
/** @return int[] */
function user_interest_ids(int $uid): array {
    $stmt = db()->prepare('SELECT interest_id FROM user_interests WHERE user_id = :u');
    $stmt->execute(['u' => $uid]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}
/** Replace a member's interests with the submitted list of ids (unknown ids are ignored). */
function save_interests(int $uid, array $ids): void {
    $valid = array_values(array_intersect(array_map('intval', $ids), array_keys(all_interests())));
    db()->prepare('DELETE FROM user_interests WHERE user_id = :u')->execute(['u' => $uid]);
    $ins = db()->prepare('INSERT INTO user_interests (user_id, interest_id) VALUES (:u, :i)');
    foreach ($valid as $id) $ins->execute(['u' => $uid, 'i' => $id]);
}
function interest_name(?int $id): string { return $id && isset(all_interests()[$id]) ? all_interests()[$id]['name'] : 'General'; }

/** Selectable chips for choosing interests. */
function interest_picker(array $selected, string $name = 'interests[]'): string {
    $html = '<div class="chip-picker">';
    foreach (all_interests() as $id => $i) {
        $html .= '<label class="chip-option"><input type="checkbox" name="' . e($name) . '" value="' . $id . '"' . (in_array($id, $selected, true) ? ' checked' : '') . '><span>' . e($i['name']) . '</span></label>';
    }
    return $html . '</div>';
}

// ---- Notifications ---------------------------------------------------------------
function notify(int $uid, string $icon, string $message, string $link, bool $even_self = false): void {
    // Never notify people about their own actions (reminders pass $even_self = true).
    if (!$even_self && $uid === (int)($_SESSION['user_id'] ?? 0)) return;
    try {
        db()->prepare('INSERT INTO notifications (user_id, icon, message, link) VALUES (:u, :i, :m, :l)')
            ->execute(['u' => $uid, 'i' => $icon, 'm' => mb_substr($message, 0, 255), 'l' => $link]);
    } catch (PDOException $ex) { /* a missed notification must not break the action */ }
}
function unread_notifications(): int {
    if (!signed_in()) return 0;
    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0');
        $stmt->execute(['u' => $_SESSION['user_id']]);
        return (int)$stmt->fetchColumn();
    } catch (PDOException $ex) { return 0; }
}

// ---- Formatting -----------------------------------------------------------------
function time_ago(string $ts): string {
    $diff = time() - strtotime($ts);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return intdiv($diff, 60) . ' min ago';
    if ($diff < 86400) { $h = intdiv($diff, 3600); return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago'; }
    if ($diff < 86400 * 7) { $d = intdiv($diff, 86400); return $d === 1 ? 'yesterday' : $d . ' days ago'; }
    return date('j M Y', strtotime($ts));
}
/** Escaped multi-line text: blank lines become paragraphs, single line breaks become <br>. */
function format_text(string $text): string {
    $out = '';
    foreach (preg_split("/\n\s*\n/", trim(str_replace("\r\n", "\n", $text))) as $para) {
        $out .= '<p>' . nl2br(e($para), false) . '</p>';
    }
    return $out;
}
function plural(int $n, string $word, ?string $many = null): string { return $n . ' ' . ($n === 1 ? $word : ($many ?? $word . 's')); }
function first_name(string $name): string { return mb_convert_case(explode(' ', trim($name))[0], MB_CASE_TITLE); }

const EVENT_TYPES = ['workshop' => 'Workshop', 'training' => 'Training', 'meetup' => 'Meetup', 'webinar' => 'Webinar'];
const RESOURCE_TYPES = ['tutorial' => 'Tutorial', 'video' => 'Video', 'article' => 'Article', 'guide' => 'Guide', 'cheatsheet' => 'Cheat sheet'];
const LEVELS = ['beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced'];

/** "Sat 6 Dec, 09:00 to 17:00" (or across days when needed). */
function event_when(array $ev): string {
    $s = strtotime($ev['starts_at']); $f = strtotime($ev['ends_at']);
    return date('D j M, H:i', $s) . ' to ' . (date('Y-m-d', $s) === date('Y-m-d', $f) ? date('H:i', $f) : date('D j M, H:i', $f));
}
/** "Starts in 2 days", "Starts in 1 h 5 min", "Happening now", "Ended". */
function starts_in(string $starts_at, string $ends_at): string {
    $now = time(); $s = strtotime($starts_at); $f = strtotime($ends_at);
    if ($now >= $f) return 'Ended';
    if ($now >= $s) return 'Happening now';
    $mins = (int)ceil(($s - $now) / 60);
    if ($mins < 60) return 'Starts in ' . plural($mins, 'min', 'min');
    if ($mins < 24 * 60) { $h = intdiv($mins, 60); $m = $mins % 60; return 'Starts in ' . $h . ' h' . ($m ? ' ' . $m . ' min' : ''); }
    $days = (int)round($mins / 1440);
    return $days <= 1 ? 'Starts tomorrow' : 'Starts in ' . $days . ' days';
}
/** A countdown the page keeps up to date (see main.js). */
function countdown_html(string $starts_at, string $ends_at, string $class = 'countdown'): string {
    return '<span class="' . e($class) . '" data-countdown data-start="' . strtotime($starts_at) . '" data-end="' . strtotime($ends_at) . '">' . e(starts_in($starts_at, $ends_at)) . '</span>';
}
/** "today at 18:00", "tomorrow at 09:00", or "on Sat 6 Dec at 10:00". */
function friendly_when(string $starts_at): string {
    $s = strtotime($starts_at);
    $day = date('Y-m-d', $s);
    if ($day === date('Y-m-d')) return 'today at ' . date('H:i', $s);
    if ($day === date('Y-m-d', strtotime('+1 day'))) return 'tomorrow at ' . date('H:i', $s);
    return 'on ' . date('D j M', $s) . ' at ' . date('H:i', $s);
}

/** Calendar-style date block used on event cards. */
function date_block(string $ts): string {
    $t = strtotime($ts);
    return '<span class="date-block"><span>' . date('M', $t) . '</span><strong>' . date('j', $t) . '</strong><small>' . date('D', $t) . '</small></span>';
}

/** Small pager. $params are the current query parameters to keep. */
function pager(int $page, int $pages, array $params): string {
    if ($pages <= 1) return '';
    $link = fn(int $p) => '?' . http_build_query(array_merge($params, ['page' => $p]));
    $html = '<nav class="pager" aria-label="Pages">';
    $html .= $page > 1 ? '<a href="' . e($link($page - 1)) . '">Previous</a>' : '<span class="is-disabled">Previous</span>';
    $html .= '<span class="pager-pos">Page ' . $page . ' of ' . $pages . '</span>';
    $html .= $page < $pages ? '<a href="' . e($link($page + 1)) . '">Next</a>' : '<span class="is-disabled">Next</span>';
    return $html . '</nav>';
}

// ---- Resource files (PDF learning materials uploaded by admins) ------------------------
const RESOURCE_DIR = __DIR__ . '/../uploads/resources';
const RESOURCE_MAX_BYTES = 10 * 1024 * 1024;
function store_resource_file(array $file, ?string &$error): ?string {
    $error = null;
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($code === UPLOAD_ERR_NO_FILE) return null;
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > RESOURCE_MAX_BYTES) { $error = 'The PDF must be 10 MB or smaller.'; return null; }
    if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) { $error = 'The file could not be uploaded. Please try again.'; return null; }
    if ((new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== 'application/pdf') { $error = 'Only PDF files can be uploaded.'; return null; }
    if (!is_dir(RESOURCE_DIR) && !mkdir(RESOURCE_DIR, 0755, true)) { $error = 'The file could not be saved.'; return null; }
    $name = bin2hex(random_bytes(16)) . '.pdf';
    if (!move_uploaded_file($file['tmp_name'], RESOURCE_DIR . '/' . $name)) { $error = 'The file could not be saved.'; return null; }
    return $name;
}
function resource_file_url(?string $file): ?string {
    return $file && preg_match('/^[a-f0-9]{32}\.pdf$/', $file) ? 'uploads/resources/' . $file : null;
}
function delete_resource_file(?string $file): void {
    if (resource_file_url($file) && is_file(RESOURCE_DIR . '/' . $file)) unlink(RESOURCE_DIR . '/' . $file);
}

/** Where a resource opens: its link, its PDF, or its page on this site. */
function resource_href(array $r): string {
    if (youtube_id($r['url'] ?? null)) return 'resource.php?id=' . (int)$r['id']; // videos play on our own page
    return $r['url'] ?: (resource_file_url($r['file_name']) ?? 'resource.php?id=' . (int)$r['id']);
}
function resource_is_external(array $r): bool { return (bool)$r['url'] && !youtube_id($r['url']); }

/** The 11-character video id from a YouTube link (watch, youtu.be, embed or shorts), or null. */
function youtube_id(?string $url): ?string {
    if (!$url) return null;
    $parts = parse_url($url);
    $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $parts['host'] ?? ''));
    $path = $parts['path'] ?? '';
    $id = null;
    if ($host === 'youtu.be') $id = ltrim($path, '/');
    elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com', 'music.youtube.com'], true)) {
        if ($path === '/watch') { parse_str($parts['query'] ?? '', $q); $id = $q['v'] ?? null; }
        elseif (preg_match('#^/(embed|shorts|live|v)/([^/?]+)#', $path, $m)) $id = $m[2];
    }
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
}
function youtube_thumb(string $id): string { return 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg'; }
function duration_label(int $minutes): string {
    if ($minutes < 60) return $minutes . ' min';
    $h = intdiv($minutes, 60); $m = $minutes % 60;
    return $h . ' h' . ($m ? ' ' . $m . ' min' : '');
}
