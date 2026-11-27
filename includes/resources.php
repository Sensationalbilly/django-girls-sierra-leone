<?php
// Resource card and toggle buttons, shared by resources.php, resource.php and the dashboard.

const RESOURCE_ICONS = ['tutorial' => 'book', 'video' => 'video', 'article' => 'file', 'guide' => 'note', 'cheatsheet' => 'layers'];

/** The signed-in member's saved/completed state for each resource id. */
function my_resource_states(array $ids): array {
    if (!signed_in() || !$ids) return [];
    $stmt = db()->prepare('SELECT resource_id, saved, completed_at FROM user_resources WHERE user_id = :u AND resource_id IN (' . implode(',', array_map('intval', $ids)) . ')');
    $stmt->execute(['u' => $_SESSION['user_id']]);
    $out = [];
    foreach ($stmt->fetchAll() as $r) $out[(int)$r['resource_id']] = $r;
    return $out;
}

function resource_toggle(int $id, string $action, bool $on, string $back): string {
    [$label_on, $label_off, $icon, $cls] = $action === 'save'
        ? ['Saved', 'Save', 'bookmark', '']
        : ['Completed', 'Mark complete', 'check', ' done'];
    return '<form method="post" action="resource_action.php" data-resource-toggle><input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'
        . '<input type="hidden" name="resource_id" value="' . $id . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<button class="icon-toggle' . $cls . '" type="submit" aria-pressed="' . ($on ? 'true' : 'false') . '" data-on="' . e($label_on) . '" data-off="' . e($label_off) . '">'
        . icon($icon, 15) . '<span>' . e($on ? $label_on : $label_off) . '</span></button></form>';
}

function resource_card(array $r, ?array $state, string $back, int $delay = 0, string $why = ''): string {
    $done = $state && $state['completed_at'];
    $href = resource_href($r);
    $external = resource_is_external($r);
    ob_start(); ?>
    <article class="card lift res-card hero-in<?= $done ? ' is-complete' : '' ?><?= ($yt = youtube_id($r['url'])) ? ' has-video' : '' ?>" style="--d: <?= $delay ?>ms">
      <?php if ($yt): ?>
        <a class="video-thumb" href="<?= e($href) ?>" aria-label="Watch <?= e($r['title']) ?>">
          <img src="<?= e(youtube_thumb($yt)) ?>" alt="" loading="lazy" width="480" height="360">
          <span class="play-badge" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22"><path d="M8 5v14l11-7z" fill="currentColor"/></svg></span>
          <span class="video-length">~<?= e(duration_label((int)$r['minutes'])) ?></span>
        </a>
      <?php endif; ?>
      <div class="res-head">
        <span class="res-icon"><?= icon(RESOURCE_ICONS[$r['type']] ?? 'book', 19) ?></span>
        <div>
          <h3><a href="<?= e($href) ?>"<?= $external || (!$yt && $r['file_name']) ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= e($r['title']) ?></a></h3>
          <div class="chips"><span class="pill pill-accent"><?= e(RESOURCE_TYPES[$r['type']]) ?></span><span class="pill"><?= e(interest_name($r['interest_id'] ? (int)$r['interest_id'] : null)) ?></span><span class="pill"><?= e(LEVELS[$r['level']]) ?></span></div>
        </div>
      </div>
      <p><?= e($r['summary']) ?></p>
      <?php if ($why): ?><span class="rec-why"><?= e($why) ?></span><?php endif; ?>
      <div class="res-actions">
        <span class="muted small res-time"><?= icon('clock', 13) ?></span><span class="muted small res-time"><?= e(duration_label((int)$r['minutes'])) ?></span>
        <span class="spacer"></span>
        <?php if (signed_in()): ?>
          <?= resource_toggle((int)$r['id'], 'save', (bool)($state['saved'] ?? false), $back) ?>
          <?= resource_toggle((int)$r['id'], 'complete', (bool)$done, $back) ?>
        <?php endif; ?>
      </div>
    </article>
    <?php return ob_get_clean();
}
