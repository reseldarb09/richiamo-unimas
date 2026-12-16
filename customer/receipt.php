<?php
require 'vendor/autoload.php';
use Dompdf\Dompdf;

$status = $_GET['status'] ?? 'failed';
$order  = htmlspecialchars($_GET['order'] ?? 'N/A');
$txn    = htmlspecialchars($_GET['txn'] ?? 'N/A');
$amount = htmlspecialchars($_GET['amount'] ?? '50.00'); // Optional: pass amount in URL or fetch from DB
$date   = date('Y-m-d H:i:s');

// Build the receipt HTML (shared between web view and PDF)
$receiptHtml = "
<div style='font-family: Arial, sans-serif; max-width: 500px; margin: 20px auto; padding: 20px; border: 1px solid #ddd;'>
    <h2 style='color: #2c3e50; margin-top: 0;'>Official Payment Receipt</h2>
    <hr style='border: 0; border-top: 1px solid #eee;'>
    <p><strong>Status:</strong> <span style='color: green;'>PAID</span></p>
    <p><strong>Order ID:</strong> {$order}</p>
    <p><strong>Transaction ID:</strong> {$txn}</p>
    <p><strong>Date:</strong> {$date}</p>
    <p><strong>Amount Paid:</strong> RM {$amount}</p>
    <hr style='border: 0; border-top: 1px solid #eee;'>
    <p style='font-size: 12px; color: #777;'>Thank you for your payment!</p>
</div>
";

// Trigger PDF download if ?download=pdf is in the URL
if ($status === 'success' && isset($_GET['download']) && $_GET['download'] === 'pdf') {
    $dompdf = new Dompdf();
    $dompdf->loadHtml($receiptHtml);
    $dompdf->setPaper('A5', 'portrait');
    $dompdf->render();
    
    // Force download ("Attachment" => true)
    $dompdf->stream("Receipt_{$order}.pdf", ["Attachment" => true]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt</title>
</head>
<body>

<?php if ($status === 'success'): ?>
    <?= $receiptHtml ?>
    
    <div style="text-align: center; margin-top: 15px;">
        <!-- Optional PDF Download Button -->
        <a href="?status=success&order=<?= urlencode($order) ?>&txn=<?= urlencode($txn) ?>&amount=<?= urlencode($amount) ?>&download=pdf" 
           style="display: inline-block; padding: 10px 20px; background: #007bff; color: #fff; text-decoration: none; border-radius: 4px;">
            Download Receipt (PDF)
        </a>
    </div>
<?php else: ?>
    <div style="font-family: Arial, sans-serif; max-width: 500px; margin: 20px auto; padding: 20px; border: 1px solid #f5c6cb; background: #f8d7da; color: #721c24;">
        <h2>Payment Declined</h2>
        <p>Order ID: <?= $order ?> could not be processed. Please try again.</p>
    </div>
<?php endif; ?>

</body>
</html>