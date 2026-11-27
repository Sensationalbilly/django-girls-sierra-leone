<?php
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/events.php';
$uid = (int)$_SESSION['user_id'];

function new_checkin_code(): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O or 1/I, easy to read aloud
    $code = '';
    for ($i = 0; $i < 6; $i++) $code .= $chars[random_int(0, strlen($chars) - 1)];
    return $code;
}
function load_event(int $id): array|false {
    $stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . ' FROM events e WHERE e.id = :id');
    $stmt->execute(['id' => $id]);
    return $stmt->fetch();
}

$id = (int)($_GET['id'] ?? $_POST['event_id'] ?? 0);
$mode = $id ? 'edit' : ((($_GET['action'] ?? '') === 'new' || ($_POST['action'] ?? '') === 'save') ? 'new' : 'list');
$errors = [];
$form = ['title' => '', 'type' => 'workshop', 'summary' => '', 'description' => '', 'interest_id' => '', 'venue' => '', 'is_online' => 0,
         'date' => date('Y-m-d', strtotime('+14 days')), 'start' => '10:00', 'end' => '13:00', 'capacity' => 30];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            foreach (array_keys($form) as $f) if (isset($_POST[$f])) $form[$f] = is_string($_POST[$f]) ? trim($_POST[$f]) : $form[$f];
            $form['is_online'] = empty($_POST['is_online']) ? 0 : 1;
            if (mb_strlen($form['title']) < 5 || mb_strlen($form['title']) > 150) $errors['title'] = 'Title must be 5 to 150 characters.';
            if (!isset(EVENT_TYPES[$form['type']])) $errors['type'] = 'Choose a type.';
            if (mb_strlen($form['summary']) < 10 || mb_strlen($form['summary']) > 255) $errors['summary'] = 'Summary must be 10 to 255 characters.';
            if (mb_strlen($form['description']) < 20) $errors['description'] = 'Describe the event in at least 20 characters.';
            if (mb_strlen($form['venue']) < 3 || mb_strlen($form['venue']) > 150) $errors['venue'] = 'Enter a venue or the online platform.';
            $start = DateTime::createFromFormat('Y-m-d H:i', $form['date'] . ' ' . $form['start']);
            $end = DateTime::createFromFormat('Y-m-d H:i', $form['date'] . ' ' . $form['end']);
            if (!$start || !$end) $errors['date'] = 'Enter a valid date and times.';
            elseif ($end <= $start) $errors['date'] = 'The end time must be after the start time.';
            $cap = (int)$form['capacity'];
            if ($cap < 1 || $cap > 5000) $errors['capacity'] = 'Capacity must be between 1 and 5000.';
            $interest = isset(all_interests()[(int)$form['interest_id']]) ? (int)$form['interest_id'] : null;
            if ($id && !$errors && ($ev = load_event($id)) && $cap < (int)$ev['taken']) $errors['capacity'] = 'Capacity cannot be lower than the ' . (int)$ev['taken'] . ' people already registered.';
            if (!$errors) {
                $data = ['t' => $form['title'], 'ty' => $form['type'], 's' => $form['summary'], 'd' => str_replace("\r\n", "\n", $form['description']), 'i' => $interest,
                         'v' => $form['venue'], 'o' => $form['is_online'], 'st' => $start->format('Y-m-d H:i:s'), 'en' => $end->format('Y-m-d H:i:s'), 'c' => $cap];
                if ($id) {
                    db()->prepare('UPDATE events SET title=:t,type=:ty,summary=:s,description=:d,interest_id=:i,venue=:v,is_online=:o,starts_at=:st,ends_at=:en,capacity=:c WHERE id=:id')->execute($data + ['id' => $id]);
                    flash('success', 'Event updated.');
                } else {
                    db()->prepare('INSERT INTO events (title,type,summary,description,interest_id,venue,is_online,starts_at,ends_at,capacity,checkin_code,created_by) VALUES (:t,:ty,:s,:d,:i,:v,:o,:st,:en,:c,:code,:by)')
                        ->execute($data + ['code' => new_checkin_code(), 'by' => $uid]);
                    $id = (int)db()->lastInsertId();
                    // Let members who follow this topic know.
                    if ($interest) {
                        $stmt = db()->prepare("SELECT ui.user_id FROM user_interests ui JOIN users u ON u.id = ui.user_id WHERE ui.interest_id = :i AND u.status = 'active'");
                        $stmt->execute(['i' => $interest]);
                        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $member) notify((int)$member, 'calendar', 'New ' . strtolower(EVENT_TYPES[$form['type']]) . ': ' . $form['title'] . ' on ' . $start->format('j M'), 'event.php?id=' . $id);
                    }
                    flash('success', 'Event created. Members who follow ' . interest_name($interest) . ' have been notified.');
                }
                redirect('admin_events.php?id=' . $id);
            }
            $mode = $id ? 'edit' : 'new';
        } else {
            $ev = load_event($id);
            if (!$ev) { flash('error', 'That event could not be found.'); redirect('admin_events.php'); }
            $notify_registered = function (string $message) use ($id): void {
                $stmt = db()->prepare("SELECT user_id FROM event_registrations WHERE event_id = :e AND status = 'registered'");
                $stmt->execute(['e' => $id]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $member) notify((int)$member, 'calendar', $message, 'event.php?id=' . $id);
            };
            switch ($action) {
                case 'attendance':
                    $status = $_POST['status'] === 'attended' ? 'attended' : ($_POST['status'] === 'absent' ? 'absent' : 'registered');
                    db()->prepare("UPDATE event_registrations SET status = :s WHERE event_id = :e AND user_id = :u AND status <> 'cancelled'")
                        ->execute(['s' => $status, 'e' => $id, 'u' => (int)$_POST['user_id']]);
                    if (wants_json()) json_out(['ok' => true, 'message' => 'Attendance saved.']);
                    flash('success', 'Attendance saved.'); break;
                case 'mark_rest_absent':
                    $n = db()->prepare("UPDATE event_registrations SET status = 'absent' WHERE event_id = :e AND status = 'registered'");
                    $n->execute(['e' => $id]);
                    flash('success', plural($n->rowCount(), 'member') . ' marked absent.'); break;
                case 'new_code':
                    db()->prepare('UPDATE events SET checkin_code = :c WHERE id = :id')->execute(['c' => new_checkin_code(), 'id' => $id]);
                    flash('success', 'A new check-in code has been generated.'); break;
                case 'cancel':
                    db()->prepare("UPDATE events SET status = 'cancelled' WHERE id = :id")->execute(['id' => $id]);
                    $notify_registered('Cancelled: ' . $ev['title'] . ' on ' . date('j M', strtotime($ev['starts_at'])) . '. Sorry for the change.');
                    flash('success', 'Event cancelled. Registered members have been notified.'); break;
                case 'restore':
                    db()->prepare("UPDATE events SET status = 'published' WHERE id = :id")->execute(['id' => $id]);
                    $notify_registered('Back on: ' . $ev['title'] . ' is going ahead as planned.');
                    flash('success', 'Event restored.'); break;
                case 'delete':
                    db()->prepare('DELETE FROM events WHERE id = :id')->execute(['id' => $id]);
                    flash('success', 'Event deleted.'); redirect('admin_events.php');
                default: flash('error', 'Unknown action.');
            }
            redirect('admin_events.php?id=' . $id . ($action === 'attendance' || $action === 'mark_rest_absent' ? '#attendance' : ''));
        }
    } catch (PDOException $ex) {
        if (wants_json()) json_out(['ok' => false, 'message' => 'Could not save.'], 500);
        $errors['form'] = 'Something went wrong while saving. Please try again.';
        $mode = $id ? 'edit' : 'new';
    }
}

try {
    if ($mode === 'edit') {
        $ev = load_event($id);
        if (!$ev) { flash('error', 'That event could not be found.'); redirect('admin_events.php'); }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $form = ['title' => $ev['title'], 'type' => $ev['type'], 'summary' => $ev['summary'], 'description' => $ev['description'], 'interest_id' => (string)$ev['interest_id'],
            'venue' => $ev['venue'], 'is_online' => (int)$ev['is_online'], 'date' => date('Y-m-d', strtotime($ev['starts_at'])), 'start' => date('H:i', strtotime($ev['starts_at'])), 'end' => date('H:i', strtotime($ev['ends_at'])), 'capacity' => (int)$ev['capacity']];
        $stmt = db()->prepare("SELECT r.status, r.registered_at, u.id, u.name, u.email, u.avatar FROM event_registrations r JOIN users u ON u.id = r.user_id
            WHERE r.event_id = :id ORDER BY FIELD(r.status, 'attended', 'registered', 'absent', 'cancelled'), u.name");
        $stmt->execute(['id' => $id]); $regs = $stmt->fetchAll();
        $by_status = array_count_values(array_column($regs, 'status'));
    } elseif ($mode === 'list') {
        $filter = (string)($_GET['show'] ?? 'upcoming');
        $cond = match ($filter) { 'past' => "e.status = 'published' AND e.ends_at < NOW()", 'cancelled' => "e.status = 'cancelled'", default => "e.status = 'published' AND e.ends_at >= NOW()" };
        $events = db()->query('SELECT ' . EVENT_COLUMNS . ",
            (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.status = 'attended') AS attended
            FROM events e WHERE $cond ORDER BY e.starts_at " . ($filter === 'upcoming' ? 'ASC' : 'DESC'))->fetchAll();
    }
} catch (PDOException $ex) { db_fail(); }

$err = function (string $f) use ($errors): void { if (isset($errors[$f])) echo '<p class="field-error">' . e($errors[$f]) . '</p>'; };

if ($mode === 'list'):
    admin_start('Events', 'Create events, track registrations and record attendance.', '<a class="btn btn-primary" href="admin_events.php?action=new">' . icon('plus', 15) . 'New event</a>'); ?>
  <nav class="tabs">
    <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled'] as $k => $l): ?><a href="admin_events.php?show=<?= $k ?>" class="<?= $filter === $k ? 'is-active' : '' ?>"><?= $l ?></a><?php endforeach; ?>
  </nav>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Event</th><th>Date</th><th>Topic</th><th class="num">Registered</th><th class="num"><?= $filter === 'past' ? 'Attended' : 'Places left' ?></th><th>Check-in code</th><th class="num"></th></tr></thead>
      <tbody>
        <?php foreach ($events as $ev): ?>
          <tr>
            <td><strong><a href="admin_events.php?id=<?= (int)$ev['id'] ?>" style="text-decoration:none"><?= e($ev['title']) ?></a></strong><br><span class="muted small"><?= e(EVENT_TYPES[$ev['type']]) ?> &middot; <?= e($ev['venue']) ?></span></td>
            <td class="small"><?= e(date('D j M Y', strtotime($ev['starts_at']))) ?><br><span class="muted"><?= e(date('H:i', strtotime($ev['starts_at']))) ?> to <?= e(date('H:i', strtotime($ev['ends_at']))) ?></span></td>
            <td><span class="pill"><?= e(interest_name($ev['interest_id'] ? (int)$ev['interest_id'] : null)) ?></span></td>
            <td class="num"><?= (int)$ev['taken'] ?> / <?= (int)$ev['capacity'] ?></td>
            <td class="num"><?php if ($filter === 'past'): $rate = $ev['taken'] ? (int)round($ev['attended'] / $ev['taken'] * 100) : 0; ?><?= (int)$ev['attended'] ?> <span class="muted small">(<?= $rate ?>%)</span><?php else: ?><?= max(0, (int)$ev['capacity'] - (int)$ev['taken']) ?><?php endif; ?></td>
            <td><span class="code-badge"><?= e($ev['checkin_code']) ?></span></td>
            <td><div class="actions"><a class="btn btn-secondary btn-xs" href="event.php?id=<?= (int)$ev['id'] ?>">View</a><a class="btn btn-primary btn-xs" href="admin_events.php?id=<?= (int)$ev['id'] ?>">Manage</a></div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$events): ?><tr><td colspan="7" class="muted" style="text-align:center; padding:32px">No events here.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php admin_end(); exit; endif;

$title = $mode === 'new' ? 'New event' : $form['title'];
admin_start($mode === 'new' ? 'New event' : 'Manage event', $mode === 'new' ? 'Members who follow the topic are notified when you publish.' : 'Edit details, record attendance and manage the event.',
    $mode === 'edit' ? '<a class="btn btn-secondary" href="event.php?id=' . $id . '">' . icon('eye', 15) . 'View page</a>' : '');
?>
<a class="back-link" href="admin_events.php">All events</a>
<?php if ($mode === 'edit'): ?>
  <?php if ($ev['status'] === 'cancelled'): ?><div class="alert alert-error">This event is cancelled. It is hidden from members.</div><?php endif; ?>
  <div class="kpi-grid">
    <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('users') ?></span>Registered</div><div class="st-value"><?= (int)$ev['taken'] ?><small>/ <?= (int)$ev['capacity'] ?></small></div><div class="st-bar"><span style="width: <?= (int)round($ev['taken'] / max(1, $ev['capacity']) * 100) ?>%"></span></div></div>
    <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('check') ?></span>Attended</div><div class="st-value"><?= (int)($by_status['attended'] ?? 0) ?></div><p class="st-meta"><?= (int)($by_status['absent'] ?? 0) ?> absent</p></div>
    <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('x') ?></span>Cancelled</div><div class="st-value"><?= (int)($by_status['cancelled'] ?? 0) ?></div><p class="st-meta">Members who cancelled</p></div>
    <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('lock') ?></span>Check-in code</div><div class="st-value" style="letter-spacing:.12em; font-family: Consolas, monospace"><?= e($ev['checkin_code']) ?></div>
      <form method="post" action="admin_events.php" data-confirm="Generate a new code? The old one will stop working."><?= admin_hidden('new_code', ['event_id' => $id]) ?><button class="link-btn small link" type="submit" style="font-size:13px">Generate a new code</button></form></div>
  </div>
<?php endif; ?>

<div class="<?= $mode === 'edit' ? 'split' : '' ?>" style="<?= $mode === 'edit' ? 'grid-template-columns: minmax(0, 1fr) minmax(0, 1fr)' : 'max-width: 780px' ?>">
  <section class="card">
    <div class="card-head"><h2>Event details</h2></div>
    <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
    <form method="post" action="admin_events.php" novalidate>
      <?= admin_hidden('save', $id ? ['event_id' => $id] : []) ?>
      <div class="field"><label for="title">Title</label><input id="title" name="title" maxlength="150" value="<?= e($form['title']) ?>" required><?php $err('title'); ?></div>
      <div class="field-row">
        <div class="field"><label for="type">Type</label><select id="type" name="type"><?php foreach (EVENT_TYPES as $k => $l): ?><option value="<?= $k ?>"<?= $form['type'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="interest_id">Topic</label><select id="interest_id" name="interest_id"><option value="">General</option><?php foreach (all_interests() as $i): ?><option value="<?= (int)$i['id'] ?>"<?= (string)$form['interest_id'] === (string)$i['id'] ? ' selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="field"><label for="summary">Short summary</label><input id="summary" name="summary" maxlength="255" value="<?= e($form['summary']) ?>" placeholder="One sentence shown on event cards"><?php $err('summary'); ?></div>
      <div class="field"><label for="description">Full description</label><textarea id="description" name="description" rows="7"><?= e($form['description']) ?></textarea><p class="hint">Leave a blank line between paragraphs.</p><?php $err('description'); ?></div>
      <div class="field-row three">
        <div class="field"><label for="date">Date</label><input id="date" name="date" type="date" value="<?= e($form['date']) ?>"></div>
        <div class="field"><label for="start">Starts</label><input id="start" name="start" type="time" value="<?= e($form['start']) ?>"></div>
        <div class="field"><label for="end">Ends</label><input id="end" name="end" type="time" value="<?= e($form['end']) ?>"></div>
      </div>
      <?php $err('date'); ?>
      <div class="field-row">
        <div class="field"><label for="venue">Venue or platform</label><input id="venue" name="venue" maxlength="150" value="<?= e($form['venue']) ?>" placeholder="Limkokwing University, Lab 3"><?php $err('venue'); ?></div>
        <div class="field"><label for="capacity">Capacity</label><input id="capacity" name="capacity" type="number" min="1" max="5000" value="<?= (int)$form['capacity'] ?>"><?php $err('capacity'); ?></div>
      </div>
      <label class="toggle-row"><input type="checkbox" name="is_online" value="1"<?= $form['is_online'] ? ' checked' : '' ?>><span><span class="check-label">Online event</span><span class="check-hint">Shows a video icon instead of a map pin.</span></span></label>
      <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $mode === 'new' ? 'Publish event' : 'Save changes' ?></button><a class="btn btn-ghost" href="admin_events.php">Cancel</a></div>
    </form>
    <?php if ($mode === 'edit'): ?>
      <div class="form-actions" style="margin-top:20px; padding-top:18px; border-top:1px solid var(--border)">
        <?php if ($ev['status'] === 'published'): ?>
          <form method="post" action="admin_events.php" data-confirm="Cancel this event? Registered members will be notified."><?= admin_hidden('cancel', ['event_id' => $id]) ?><button class="btn btn-secondary btn-sm" type="submit">Cancel event</button></form>
        <?php else: ?>
          <form method="post" action="admin_events.php"><?= admin_hidden('restore', ['event_id' => $id]) ?><button class="btn btn-secondary btn-sm" type="submit">Restore event</button></form>
        <?php endif; ?>
        <form method="post" action="admin_events.php" data-confirm="Delete this event and all its registrations permanently?"><?= admin_hidden('delete', ['event_id' => $id]) ?><button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 14) ?>Delete</button></form>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($mode === 'edit'): ?>
  <section class="card" id="attendance">
    <div class="card-head"><div><h2>Registrations and attendance</h2><p class="muted">Members can check in with the code, or mark them here.</p></div>
      <?php if (event_started($ev) && ($by_status['registered'] ?? 0)): ?><form method="post" action="admin_events.php" data-confirm="Mark everyone who has not checked in as absent?"><?= admin_hidden('mark_rest_absent', ['event_id' => $id]) ?><button class="btn btn-secondary btn-xs" type="submit">Mark the rest absent</button></form><?php endif; ?>
    </div>
    <?php if ($regs): ?>
      <ul class="mini-list">
        <?php foreach ($regs as $r): ?>
          <li>
            <?= avatar_html($r['avatar'], $r['name'], 'avatar avatar-sm') ?>
            <div class="mini-body"><a href="profile.php?id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a><span><?= e($r['email']) ?> &middot; registered <?= e(fmt_date($r['registered_at'], 'j M')) ?></span></div>
            <?php if ($r['status'] === 'cancelled'): ?><span class="pill">Cancelled</span>
            <?php else: ?>
              <form class="attendance-form" method="post" action="admin_events.php"><?= admin_hidden('attendance', ['event_id' => $id, 'user_id' => $r['id']]) ?>
                <button class="att-yes" type="submit" name="status" value="<?= $r['status'] === 'attended' ? 'registered' : 'attended' ?>" aria-pressed="<?= $r['status'] === 'attended' ? 'true' : 'false' ?>">Attended</button>
                <button class="att-no" type="submit" name="status" value="<?= $r['status'] === 'absent' ? 'registered' : 'absent' ?>" aria-pressed="<?= $r['status'] === 'absent' ? 'true' : 'false' ?>">Absent</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted" style="margin:0">Nobody has registered yet.</p><?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<?php admin_end(); ?>
