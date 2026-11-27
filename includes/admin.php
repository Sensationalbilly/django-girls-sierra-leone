<?php
// Shared layout and helpers for the admin pages (admin*.php).
require_once __DIR__ . '/config.php';
require_admin();

const ADMIN_PAGES = [
    'admin.php' => ['chart', 'Overview'],
    'admin_users.php' => ['users', 'Members'],
    'admin_mentors.php' => ['star', 'Mentor applications'],
    'admin_events.php' => ['calendar', 'Events'],
    'admin_resources.php' => ['book', 'Resources'],
    'admin_forum.php' => ['chat', 'Forum'],
    'admin_reports.php' => ['file', 'Reports'],
];

function admin_start(string $heading, string $intro, string $actions = ''): void {
    global $page_title; $page_title = 'Admin: ' . $heading;
    $here = basename($_SERVER['SCRIPT_NAME'] ?? '');
    try { $waiting = (int)db()->query("SELECT COUNT(*) FROM mentor_applications WHERE status = 'pending'")->fetchColumn(); } catch (PDOException $ex) { $waiting = 0; }
    include __DIR__ . '/header.php'; ?>
<section class="page">
  <div class="container" style="width: min(1240px, calc(100% - 48px))">
    <div class="admin-layout">
      <nav class="admin-nav" aria-label="Admin sections">
        <p>Admin panel</p>
        <?php foreach (ADMIN_PAGES as $file => [$ic, $label]): ?>
          <a href="<?= e($file) ?>" class="<?= $here === $file ? 'is-active' : '' ?>"<?= $here === $file ? ' aria-current="page"' : '' ?>><?= icon($ic, 17) ?><?= e($label) ?><?php if ($file === 'admin_mentors.php' && $waiting): ?><span class="nav-count"><?= $waiting ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </nav>
      <div>
        <div class="page-head row">
          <div><p class="kicker">Admin panel</p><h1><?= e($heading) ?></h1><p><?= e($intro) ?></p></div>
          <?php if ($actions): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
        </div>
        <?php display_flash(); ?>
<?php }

function admin_end(): void { ?>
      </div>
    </div>
  </div>
</section>
<div class="viz-tip" role="tooltip" hidden data-chart-tip></div>
<?php include __DIR__ . '/footer.php';
}

/** Hidden inputs for a POST form on an admin page. */
function admin_hidden(string $action, array $extra = []): string {
    $html = '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($extra as $k => $v) $html .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return $html;
}

/**
 * Column chart for a time series: one bar per period, value shown on hover and above the latest bar.
 * @param array<int,array{label:string,value:int,tip:string}> $points
 */
function column_chart(array $points, string $aria): string {
    $max = max(1, ...array_column($points, 'value'));
    $last = count($points) - 1;
    $first_max = array_search($max, array_column($points, 'value'), true);
    $html = '<div class="colchart" role="img" aria-label="' . e($aria) . '">';
    foreach ($points as $i => $p) {
        $h = $p['value'] ? max(3, (int)round($p['value'] / $max * 100)) : 0;
        $html .= '<div class="col' . ($p['value'] ? '' : ' is-zero') . '" data-tip="' . e($p['tip']) . '" style="--i:' . $i . '">'
            . ($i === $last || $i === $first_max ? '<b style="bottom: calc(' . $h . '% + 4px)">' . $p['value'] . '</b>' : '')
            . '<span style="height:' . $h . '%; animation-delay:' . ($i * 30) . 'ms"></span></div>';
    }
    $html .= '</div><div class="col-labels" aria-hidden="true">';
    foreach ($points as $i => $p) $html .= '<span>' . ($i % 2 === ($last % 2) ? e($p['label']) : '') . '</span>';
    return $html . '</div>';
}

/** Horizontal bars for a ranked list. @param array<int,array{label:string,value:int|float,suffix?:string}> $rows */
function bar_list(array $rows, string $aria, ?float $max = null): string {
    if (!$rows) return '<p class="muted" style="margin:0">No data yet.</p>';
    $max = $max ?? max(1, ...array_column($rows, 'value'));
    $html = '<ul class="bars" aria-label="' . e($aria) . '">';
    foreach ($rows as $i => $r) {
        $w = $max ? round($r['value'] / $max * 100, 1) : 0;
        $html .= '<li data-tip="' . e($r['label'] . ': ' . $r['value'] . ($r['suffix'] ?? '')) . '"><span class="bar-label">' . e($r['label']) . '</span>'
            . '<span class="bar-track"><span class="bar-fill" style="width:' . $w . '%; animation-delay:' . ($i * 50) . 'ms"></span></span>'
            . '<span class="bar-value">' . e((string)$r['value']) . e($r['suffix'] ?? '') . '</span></li>';
    }
    return $html . '</ul>';
}

/** Weekly counts for the last $weeks weeks (Monday first) from a list of timestamps. */
function weekly_series(array $timestamps, int $weeks = 12): array {
    $monday = strtotime('monday this week');
    $start = strtotime('-' . ($weeks - 1) . ' weeks', $monday);
    $counts = array_fill(0, $weeks, 0);
    foreach ($timestamps as $ts) {
        $t = strtotime($ts);
        if ($t < $start) continue;
        $i = intdiv($t - $start, 7 * 86400);
        if ($i >= 0 && $i < $weeks) $counts[$i]++;
    }
    return array_map(fn($i) => ['label' => date('j M', strtotime("+$i weeks", $start)), 'value' => $counts[$i]], array_keys($counts));
}

/** Send rows as a CSV download and stop. */
function csv_download(string $filename, array $header, array $rows): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel opens UTF-8 names correctly
    fputcsv($out, $header);
    foreach ($rows as $row) {
        // Neutralise spreadsheet formulas in user-supplied text.
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row));
    }
    fclose($out);
    exit;
}
