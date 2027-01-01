<?php
// TEMPLATE ONLY – safe to keep on GitHub.
//
// 1. Copy this file and name the copy  mail_config.php  (same folder).
// 2. Fill in the Gmail address and its 16-letter App Password
//    (Google Account > Security > 2-Step Verification > App passwords).
//    Never use the normal Gmail password.
// 3. Do NOT push mail_config.php to GitHub or share it in the group chat.
//    On InfinityFree, create it directly in File Manager (htdocs/includes/).

return [
    'host'      => 'smtp.gmail.com',
    'port'      => 587,
    'secure'    => 'tls',                       // STARTTLS on port 587
    'username'  => 'yourgmail@gmail.com',
    'password'  => 'xxxx xxxx xxxx xxxx',       // Gmail App Password
    'from_name' => 'Richiamo Coffee UNIMAS',
];
