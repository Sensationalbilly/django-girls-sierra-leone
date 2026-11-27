<?php
// Shared event queries and the event card, used by events.php, event.php and the dashboard.

const EVENT_COLUMNS = "e.id,e.title,e.type,e.summary,e.description,e.interest_id,e.venue,e.is_online,e.starts_at,e.ends_at,e.capacity,e.status,e.checkin_code,
    (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken";

/** The signed-in member's registration status for each event id: ['12' => 'registered', ...]. */
function my_registrations(array $event_ids): array {
    if (!signed_in() || !$event_ids) return [];
    $ids = implode(',', array_map('intval', $event_ids));
    $stmt = db()->prepare("SELECT event_id, status FROM event_registrations WHERE user_id = :u AND event_id IN ($ids)");
    $stmt->execute(['u' => $_SESSION['user_id']]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}
function event_is_past(array $ev): bool { return strtotime($ev['ends_at']) < time(); }
function event_started(array $ev): bool { return strtotime($ev['starts_at']) <= time(); }
function event_is_full(array $ev): bool { return (int)$ev['taken'] >= (int)$ev['capacity']; }
/** Check-in opens an hour before the start and closes two hours after the end. */
function checkin_open(array $ev): bool {
    return time() >= strtotime($ev['starts_at']) - 3600 && time() <= strtotime($ev['ends_at']) + 7200;
}

/** Status pill for the viewer's registration, or the event state. */
function event_state_pill(array $ev, ?string $mine): string {
    if ($ev['status'] === 'cancelled') return '<span class="pill pill-danger">Cancelled</span>';
    return match ($mine) {
        'registered' => event_is_past($ev) ? '<span class="pill pill-warn">Not checked in</span>' : '<span class="pill pill-success">' . icon('check', 12) . 'Registered</span>',
        'attended' => '<span class="pill pill-success">' . icon('check', 12) . 'Attended</span>',
        'absent' => '<span class="pill pill-danger">Missed</span>',
        default => event_is_past($ev) ? '<span class="pill">Ended</span>' : (event_is_full($ev) ? '<span class="pill pill-warn">Full</span>' : ''),
    };
}

/** Register / cancel button for a card or the event page. */
function event_action_button(array $ev, ?string $mine, string $back, bool $wide = false): string {
    $cls = $wide ? ' btn-wide' : '';
    if (!signed_in()) return event_is_past($ev) ? '' : '<a class="btn btn-primary btn-sm' . $cls . '" href="login.php">Sign in to register</a>';
    if ($ev['status'] === 'cancelled' || event_is_past($ev)) return '';
    $form = fn(string $action, string $label, string $style) =>
        '<form method="post" action="event_action.php" class="inline-form"><input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
        . '<input type="hidden" name="event_id" value="' . (int)$ev['id'] . '"><input type="hidden" name="action" value="' . $action . '">'
        . '<input type="hidden" name="back" value="' . e($back) . '"><button class="btn ' . $style . ' btn-sm' . $cls . '" type="submit">' . $label . '</button></form>';
    if ($mine === 'registered') return event_started($ev) ? '' : $form('cancel', 'Cancel registration', 'btn-secondary');
    if (event_is_full($ev)) return '<span class="btn btn-secondary btn-sm is-disabled' . $cls . '">Event full</span>';
    if (event_started($ev)) return '';
    return $form('register', 'Register', 'btn-primary');
}

function event_card(array $ev, ?string $mine, string $back, int $delay = 0): string {
    $past = event_is_past($ev);
    $left = max(0, (int)$ev['capacity'] - (int)$ev['taken']);
    $pct = min(100, (int)round((int)$ev['taken'] / max(1, (int)$ev['capacity']) * 100));
    ob_start(); ?>
    <article class="card lift event-card hero-in<?= $past ? ' is-past' : '' ?>" style="--d: <?= $delay ?>ms">
      <div class="event-top">
        <?= date_block($ev['starts_at']) ?>
        <div>
          <div class="chips"><span class="pill pill-accent"><?= e(EVENT_TYPES[$ev['type']]) ?></span><span class="pill"><?= e(interest_name($ev['interest_id'] ? (int)$ev['interest_id'] : null)) ?></span><?= event_state_pill($ev, $mine) ?></div>
          <h3><a href="event.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a></h3>
          <p class="event-summary"><?= e($ev['summary']) ?></p>
        </div>
      </div>
      <ul class="meta-list">
        <li><?= icon('clock', 15) ?><?= e(event_when($ev)) ?></li>
        <?php if (!$past && $ev['status'] === 'published'): ?><li><?= countdown_html($ev['starts_at'], $ev['ends_at'], 'countdown-pill') ?></li><?php endif; ?>
        <li><?= icon($ev['is_online'] ? 'video' : 'map', 15) ?><?= e($ev['venue']) ?></li>
      </ul>
      <div class="event-foot">
        <div class="seats">
          <?php if ($past): ?><?= plural((int)$ev['taken'], 'person', 'people') ?> registered
          <?php else: ?><?= $left ? plural($left, 'place') . ' left of ' . (int)$ev['capacity'] : 'No places left' ?>
            <span class="mini-bar<?= $left ? '' : ' is-full' ?>"><span style="width: <?= $pct ?>%"></span></span>
          <?php endif; ?>
        </div>
        <?= event_action_button($ev, $mine, $back) ?: '<a class="btn btn-secondary btn-sm" href="event.php?id=' . (int)$ev['id'] . '">Details</a>' ?>
      </div>
    </article>
    <?php return ob_get_clean();
}
