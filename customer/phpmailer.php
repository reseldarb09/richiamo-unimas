<?php
$msg = "E-mail sent from Richiamo UNIMAS\n";
$msg .= "Sender's name: \t" . ($_POST['guest_name'] ?? '') . "\n";
$msg .= "Sender's e-mail: \t" . ($_POST['guest_mail'] ?? '') . "\n";
$msg .= "Message: \t" . ($_POST['sender_message'] ?? '') . "\n";
$to = "aina@siswa.unimas.my";
$subject = "Web Site feedback";
$mailheaders = "From: Richiamo UNIMAS <noreply@yourdomain.com>\r\n";
$reply_to = str_replace(["\r", "\n"], '', $_POST['sender_mail'] ?? '');
$mailheaders .= "Reply-To: " . $reply_to . "\r\n";
mail($to, $subject, $msg, $mailheaders);
>