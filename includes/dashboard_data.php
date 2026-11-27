<?php
// Personalised dashboard data: recommendations from interests, events, community and mentorship.
// Included by dashboard.php after $uid and $user are set.
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/resources.php';

$my_interests = user_interest_ids($uid);
$in_list = $my_interests ? implode(',', $my_interests) : '0';

// Events the member has registered for and that have not finished.
$stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . ", r.status AS my_status FROM events e JOIN event_registrations r ON r.event_id = e.id AND r.user_id = :u
    WHERE r.status = 'registered' AND e.status = 'published' AND e.ends_at >= NOW() ORDER BY e.starts_at LIMIT 4");
$stmt->execute(['u' => $uid]); $my_events = $stmt->fetchAll();

$stmt = db()->prepare("SELECT COUNT(*) FROM event_registrations WHERE user_id = :u AND status = 'attended'");
$stmt->execute(['u' => $uid]); $events_attended = (int)$stmt->fetchColumn();
$stmt = db()->prepare('SELECT COUNT(*) FROM user_resources WHERE user_id = :u AND completed_at IS NOT NULL');
$stmt->execute(['u' => $uid]); $resources_done = (int)$stmt->fetchColumn();

// Recommended events: upcoming, on a followed topic, not yet registered, with places left.
$stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . " FROM events e WHERE e.status = 'published' AND e.starts_at > NOW()
    AND NOT EXISTS (SELECT 1 FROM event_registrations x WHERE x.event_id = e.id AND x.user_id = :u AND x.status IN ('registered','attended'))
    ORDER BY (e.interest_id IN ($in_list)) DESC, e.starts_at LIMIT 6");
$stmt->execute(['u' => $uid]);
$rec_events = array_values(array_filter($stmt->fetchAll(), fn($e) => !event_is_full($e)));

// Recommended resources: on a followed topic and not finished; closest to the member's level first.
$stmt = db()->prepare("SELECT r.* FROM resources r WHERE r.is_published = 1
    AND NOT EXISTS (SELECT 1 FROM user_resources x WHERE x.resource_id = r.id AND x.user_id = :u AND x.completed_at IS NOT NULL)
    ORDER BY (r.interest_id IN ($in_list)) DESC, (r.level = :lvl) DESC, r.created_at DESC LIMIT 6");
$stmt->execute(['u' => $uid, 'lvl' => me()['skill_level']]); $rec_resources = $stmt->fetchAll();

// Mix: up to 2 events and the rest resources, four in total.
$recommendations = [];
foreach (array_slice($rec_events, 0, 2) as $e) {
    $follow = $e['interest_id'] && in_array((int)$e['interest_id'], $my_interests, true);
    $recommendations[] = ['href' => 'event.php?id=' . (int)$e['id'], 'icon' => 'calendar', 'title' => $e['title'],
        'meta' => EVENT_TYPES[$e['type']] . ' · ' . date('D j M', strtotime($e['starts_at'])),
        'why' => $follow ? 'Because you follow ' . interest_name((int)$e['interest_id']) : 'Coming up soon'];
}
foreach ($rec_resources as $r) {
    if (count($recommendations) >= 4) break;
    $follow = $r['interest_id'] && in_array((int)$r['interest_id'], $my_interests, true);
    $recommendations[] = ['href' => 'resource.php?id=' . (int)$r['id'], 'icon' => RESOURCE_ICONS[$r['type']] ?? 'book', 'title' => $r['title'],
        'meta' => RESOURCE_TYPES[$r['type']] . ' · ' . LEVELS[$r['level']],
        'why' => $follow ? 'Because you follow ' . interest_name((int)$r['interest_id']) : 'Popular with members'];
}

// Community: latest discussions, plus how many are still unanswered.
$threads = db()->query('SELECT t.id, t.title, t.last_post_at, t.is_solved, c.name AS cat_name,
        (SELECT COUNT(*) FROM forum_posts p WHERE p.thread_id = t.id) AS replies
    FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id ORDER BY t.last_post_at DESC LIMIT 4')->fetchAll();
$unanswered = (int)db()->query('SELECT COUNT(*) FROM forum_threads t WHERE NOT EXISTS (SELECT 1 FROM forum_posts p WHERE p.thread_id = t.id)')->fetchColumn();

// Mentorship summary.
$stmt = db()->prepare("SELECT m.status, m.mentor_id, m.mentee_id, a.name AS mentor_name, a.avatar AS mentor_avatar, b.name AS mentee_name, b.avatar AS mentee_avatar
    FROM mentorships m JOIN users a ON a.id = m.mentor_id JOIN users b ON b.id = m.mentee_id
    WHERE (m.mentor_id = :a OR m.mentee_id = :b) AND m.status IN ('pending','active')");
$stmt->execute(['a' => $uid, 'b' => $uid]); $pairs = $stmt->fetchAll();
$mentor_requests = count(array_filter($pairs, fn($p) => (int)$p['mentor_id'] === $uid && $p['status'] === 'pending'));
$active_pairs = array_values(array_filter($pairs, fn($p) => $p['status'] === 'active'));
$waiting = count(array_filter($pairs, fn($p) => (int)$p['mentee_id'] === $uid && $p['status'] === 'pending'));
$suggested_mentor = null;
if (!$active_pairs && !me()['is_mentor']) {
    $stmt = db()->prepare("SELECT u.id, u.name, u.avatar, u.skill_level,
            (SELECT COUNT(*) FROM user_interests s WHERE s.user_id = u.id AND s.interest_id IN ($in_list)) AS shared
        FROM users u WHERE u.is_mentor = 1 AND u.status = 'active' AND u.id <> :u
        AND (SELECT COUNT(*) FROM mentorships a WHERE a.mentor_id = u.id AND a.status = 'active') < u.mentor_capacity
        ORDER BY shared DESC, u.name LIMIT 1");
    $stmt->execute(['u' => $uid]); $suggested_mentor = $stmt->fetch() ?: null;
}
