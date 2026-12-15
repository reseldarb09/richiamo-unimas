<?php
require_once __DIR__ . '/_analytics.php';

[$period, $from, $to] = reportRange($_GET);
$data = reportData($pdo, $from, $to);
$export = $_GET['export'] ?? '';
$fileName = "richiamo-sales_{$from}_to_{$to}";

if ($export === 'csv') { // must run before any HTML is sent
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$fileName.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // lets Excel read UTF-8
    $row = fn(array $r) => fputcsv($out, array_map( // block spreadsheet formula injection
        fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'$v" : $v, $r), ',', '"', '');
    $row(['Date', 'All orders', 'Paid orders', 'Revenue (RM)']);
    foreach ($data['days'] as $d => $r) $row([$d, $r['orders'], $r['paid'], number_format($r['revenue'], 2, '.', '')]);
    $row([]);
    $row(['Best-selling product', 'Units', 'Sales (RM)']);
    foreach ($data['best'] as $b) $row([$b['name'], $b['units'], $b['sales']]);
    exit;
}

if ($export === 'pdf') {
    require __DIR__ . '/../includes/lib/fpdf/fpdf.php';
    $pdf = new FPDF();
    $pdf->AddPage();
    $txt = fn($s) => iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$s); // for "Caffè"
    $line = function (array $cells, string $style = '') use ($pdf, $txt) {
        $pdf->SetFont('Helvetica', $style, 10);
        foreach ($cells as $i => $c) $pdf->Cell($i ? 35 : 80, 7, $txt($c), 1, 0, $i ? 'R' : 'L');
        $pdf->Ln();
    };
    $pdf->SetFont('Helvetica', 'B', 16);
    $pdf->Cell(0, 9, 'Richiamo Coffee UNIMAS - Sales Report', 0, 1);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->Cell(0, 7, "$from to $to", 0, 1);
    $pdf->Cell(0, 7, 'Revenue: RM ' . number_format($data['revenue'], 2) . '    Orders: ' . $data['orders']
        . '    Average paid order: RM ' . number_format($data['average'], 2), 0, 1);
    $pdf->Ln(3);
    $line(['Date', 'All orders', 'Paid orders', 'Revenue (RM)'], 'B');
    foreach ($data['days'] as $d => $r) $line([$d, $r['orders'], $r['paid'], number_format($r['revenue'], 2)]);
    $pdf->Ln(4);
    $line(['Best-selling product', 'Units', 'Sales (RM)'], 'B');
    foreach ($data['best'] as $b) $line([$b['name'], $b['units'], number_format((float)$b['sales'], 2)]);
    $pdf->Output('D', "$fileName.pdf");
    exit;
}

pageStart('Sales & reports', 'reports');
?>
<form method="get" class="queue-filters" style="margin-bottom:16px">
  <label>Period
    <select name="period">
      <?php foreach (['daily', 'weekly', 'monthly', 'custom'] as $p): ?>
        <option value="<?= $p ?>" <?= $p === $period ? 'selected' : '' ?>><?= ucfirst($p) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>From (custom only) <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
  <button class="btn btn-dark">Apply</button>
  <button class="btn btn-outline" name="export" value="csv">Export CSV</button>
  <button class="btn btn-outline" name="export" value="pdf">Export PDF</button>
</form>
<div class="kpi-grid">
<?php
kpi('Revenue in period', 'RM ' . number_format($data['revenue'], 2), "$from to $to");
kpi('Orders in period', (string)$data['orders'], 'All statuses');
kpi('Average paid order', 'RM ' . number_format($data['average'], 2), 'Revenue ÷ paid orders');
?>
</div>
<div class="kpi-card" style="margin-bottom:14px;overflow-x:auto">
  <table class="report-table">
    <tr><th>Date</th><th>All orders</th><th>Paid orders</th><th>Revenue (RM)</th></tr>
    <?php foreach ($data['days'] as $d => $r): ?>
      <tr><td><?= e($d) ?></td><td><?= $r['orders'] ?></td><td><?= $r['paid'] ?></td><td><?= number_format($r['revenue'], 2) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>
<?php chartsAndPageEnd($data);
