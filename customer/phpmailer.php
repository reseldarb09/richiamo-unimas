<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php'; // or manual PHPMailer requires

$guestName  = trim($_POST['guestName'] ?? 'Customer');
$guestPhone = trim($_POST['guestPhone'] ?? '-');
$orderCode  = trim($_POST['orderCode'] ?? '');
$replyTo    = filter_var($_POST['sender_mail'] ?? '', FILTER_VALIDATE_EMAIL);

$msg  = "E-mail sent from Richiamo UNIMAS.\n";
$msg .= "Customer's name:\t{$guestName}\n";
$msg .= "Customer's phone number:\t{$guestPhone}\n\n";
$msg .= "Thank you {$guestName} for ordering at Richiamo. Please wait while we are preparing your order.";
$msg .= "Your selected pick up slot time is {$slot_id}. Please collect your order within 15 minutes.";

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'your_email@gmail.com'; //Use your own valid email here.
    $mail->Password   = 'xxxx xxxx xxxx xxxx'; // Google App Password
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    $mail->setFrom('your_email@gmail.com', 'Richiamo UNIMAS');
    $mail->addAddress('aina@siswa.unimas.my');

    if ($replyTo) {
        $mail->addReplyTo($replyTo);
    }

    $pdfPath = __DIR__ . '/files/document.pdf';
    if (file_exists($pdfPath)) {
        $mail->addAttachment($pdfPath, 'Receipt.pdf');
    }

    $mail->isHTML(false); // Plain text, matching your \n and \t formatting
    $mail->Subject = "Richiamo UNIMAS: Receipt for {$orderCode}";
    $mail->Body    = $msg;

    $mail->send();
} catch (Exception $e) {
    error_log("Email failed: {$mail->ErrorInfo}");
}