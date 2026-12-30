<?php
require_once __DIR__ . '/_analytics.php';

$today = date('Y-m-d');
$now = reportData($pdo, $today, $today);
$counts = query($pdo, "SELECT COALESCE(SUM(o.status <> 'Completed' AND " . PAID_SQL . "),0) pending,
        COALESCE(SUM(status = 'Completed'),0) completed
    FROM orders o WHERE created_at >= ? AND created_at < ? + INTERVAL 1 DAY", [$today, $today])[0];
$week = reportData($pdo, date('Y-m-d', strtotime('-6 days')), $today);

pageStart('Administrator dashboard', 'dashboard');
echo '<div class="kpi-grid">';
kpi('Total sales today', 'RM ' . number_format($now['revenue'], 2), 'Paid orders only');
kpi('Total orders today', (string)$now['orders'], 'All statuses');
kpi('Pending orders', (string)$counts['pending'], 'Placed today, not yet collected');
kpi('Completed orders', (string)$counts['completed'], 'Placed today and collected');
echo '</div><h2 style="font-size:1.1rem;margin-bottom:10px">Last 7 days</h2>';
chartsAndPageEnd($week);
