<?php
// M6 shared code: admin guard, report queries, layout.
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: /richiamo-unimas/barista/login.php'); // staff login also accepts admin
    exit;
}
date_default_timezone_set('Asia/Kuching');
$pdo->exec("SET time_zone = '+08:00'"); // so TIMESTAMP columns are read in Malaysia time

/** A sale = a non-cancelled order that has at least one Paid payment. */
const PAID_SQL = "o.status <> 'Cancelled' AND EXISTS
    (SELECT 1 FROM payments p WHERE p.order_id = o.order_id AND p.payment_status = 'Paid')";

function validDate($s): ?string {
    $d = is_string($s) ? DateTime::createFromFormat('!Y-m-d', $s) : false;
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

/** daily = the "to" date, weekly = 7 days ending on it, monthly = its calendar month, custom = from..to */
function reportRange(array $in): array {
    $period = in_array($in['period'] ?? '', ['daily', 'weekly', 'monthly', 'custom'], true) ? $in['period'] : 'weekly';
    $to = validDate($in['to'] ?? null) ?? date('Y-m-d');
    $from = $to;
    if ($period === 'weekly') $from = date('Y-m-d', strtotime("$to -6 days"));
    if ($period === 'monthly') {
        $from = date('Y-m-01', strtotime($to));
        $to = date('Y-m-t', strtotime($to));
    }
    if ($period === 'custom') {
        $from = validDate($in['from'] ?? null) ?? $to;
        if ($from > $to) [$from, $to] = [$to, $from];
        $from = max($from, date('Y-m-d', strtotime("$to -365 days")));
    }
    return [$period, $from, $to];
}

function query(PDO $pdo, string $sql, array $params): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function reportData(PDO $pdo, string $from, string $to): array {
    $range = [$from . ' 00:00:00', date('Y-m-d', strtotime("$to +1 day")) . ' 00:00:00'];
    $where = 'o.created_at >= ? AND o.created_at < ?';
    $paid = PAID_SQL;

    $days = []; // every date, so days without orders show as zero
    for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $days[$d] = ['orders' => 0, 'paid' => 0, 'revenue' => 0.0];
    }
    foreach (query($pdo, "SELECT DATE(o.created_at) d, COUNT(*) orders,
                SUM($paid) paid, SUM(IF($paid, o.total_amount, 0)) revenue
            FROM orders o WHERE $where GROUP BY DATE(o.created_at)", $range) as $r) {
        $days[$r['d']] = ['orders' => (int)$r['orders'], 'paid' => (int)$r['paid'], 'revenue' => (float)$r['revenue']];
    }

    $best = query($pdo, "SELECT pr.name, SUM(oi.quantity) units, SUM(oi.quantity * oi.unit_price) sales
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.order_id
            JOIN products pr ON pr.product_id = oi.product_id
            WHERE $where AND $paid
            GROUP BY pr.product_id, pr.name ORDER BY units DESC, sales DESC LIMIT 5", $range);

    // Two-hour windows starting on odd hours (9:00 = 9:00 to 10:59)
    $hours = array_fill_keys([9, 11, 13, 15, 17, 19, 21], 0);
    foreach (query($pdo, "SELECT HOUR(o.created_at) h, COUNT(*) n FROM orders o
            WHERE $where AND $paid GROUP BY HOUR(o.created_at)", $range) as $r) {
        $h = (int)$r['h'];
        $start = ($h % 2) ? $h : ($h + 23) % 24;
        $hours[$start] = ($hours[$start] ?? 0) + (int)$r['n'];
    }
    ksort($hours);

    $revenue = array_sum(array_column($days, 'revenue'));
    $paidCount = array_sum(array_column($days, 'paid'));
    return [
        'days' => $days, 'best' => $best, 'hours' => $hours, 'revenue' => $revenue,
        'orders' => array_sum(array_column($days, 'orders')),
        'average' => $paidCount ? $revenue / $paidCount : 0,
    ];
}

function kpi(string $label, string $value, string $sub): void {
    echo '<div class="kpi-card"><div class="kpi-label">' . e($label) . '</div><div class="kpi-value">'
        . e($value) . '</div><div class="kpi-sub">' . e($sub) . '</div></div>';
}

function pageStart(string $title, string $active): void {
    global $pdo;
    $wideLayout = true;
    $pageTitle = "$title · Richiamo Coffee UNIMAS";
    require __DIR__ . '/../includes/header.php';
    echo '<link rel="stylesheet" href="' . $basePath . '/assets/css/barista.css">
    <style>
      .barista-layout > section { min-width: 0; }
      .chart-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
      .chart-box { position:relative; height:260px; }
      .report-table { width:100%; border-collapse:collapse; font-size:.86rem; }
      .report-table th, .report-table td { padding:8px; border-bottom:1px solid var(--border); text-align:right; }
      .report-table th:first-child, .report-table td:first-child { text-align:left; }
      @media (max-width:800px) { .barista-layout, .chart-grid { grid-template-columns:1fr; }
        .barista-sidebar { position:static; } .kpi-grid { grid-template-columns:repeat(2,1fr); } }
    </style>
    <div class="barista-layout"><aside class="barista-sidebar">
      <div class="sidebar-label">Management</div><div class="sidebar-outlet">UNIMAS Campus Outlet</div>
      <nav class="sidebar-nav">';
    $links = ['dashboard' => 'Dashboard', 'products' => 'Menu management', 'users' => 'Users', 'reports' => 'Sales &amp; reports'];
    foreach ($links as $file => $label) {
        if (!is_file(__DIR__ . "/$file.php")) continue; // teammates' pages appear once added
        echo '<a class="sidebar-link' . ($file === $active ? ' active' : '') . '" href="' . $basePath . "/admin/$file.php\">$label</a>";
    }
    echo '</nav></aside><section><div class="page-header-row"><div><div class="page-kicker">Administrator</div>
      <h1 class="page-title">' . e($title) . '</h1><div class="page-meta">' . date('l, j F Y') . '</div></div></div>';
}

function chartsAndPageEnd(array $data): void {
    $basePath = '/richiamo-unimas';
    $labels = array_map(fn($d) => date('j M', strtotime($d)), array_keys($data['days']));
    $charts = [
        ['sales', 'Sales overview (RM)', 'line', $labels, array_column($data['days'], 'revenue')],
        ['best', 'Best-selling products (units)', 'bar', array_column($data['best'], 'name'), array_map('intval', array_column($data['best'], 'units'))],
        ['hours', 'Peak ordering hours (paid orders)', 'bar', array_map(fn($h) => "$h:00", array_keys($data['hours'])), array_values($data['hours'])],
        ['trend', 'Daily order trends', 'line', $labels, array_column($data['days'], 'orders')],
    ];
    echo '<div class="chart-grid">';
    foreach ($charts as [$id, $title]) {
        echo '<div class="kpi-card"><div class="kpi-label">' . e($title) . '</div><div class="chart-box"><canvas id="'
            . $id . '" role="img" aria-label="' . e($title) . '"></canvas></div></div>';
    }
    echo '</div></section></div>';
    $json = json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo <<<JS
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
if (window.Chart) {
  $json.forEach(([id, title, type, labels, values]) => new Chart(document.getElementById(id), {
    type,
    data: { labels, datasets: [{ label: title, data: values, borderColor: '#4a2c1d',
      backgroundColor: type === 'bar' ? '#c8963e' : 'rgba(200,150,62,0.2)', fill: true }] },
    options: { maintainAspectRatio: false, indexAxis: id === 'best' ? 'y' : 'x',
      plugins: { legend: { display: false } },
      scales: { [id === 'best' ? 'x' : 'y']: { beginAtZero: true, ticks: id === 'sales' ? {} : { precision: 0 } } } }
  }));
} else {
  document.querySelectorAll('.chart-box').forEach(b => b.textContent = 'Chart.js could not load. Check your internet connection.');
}
</script>
JS;
    $wideLayout = true; require __DIR__ . '/../includes/footer.php';
}
