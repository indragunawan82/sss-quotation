<?php

return [
    'sender' => env('MAIL_FROM_ADDRESS', 'lemocranesystem@gmail.com'),
    'recipients' => \App\Constants\MailRecipients::TO,
    'drive_email' => 'servicecrane.sss@gmail.com',
    'draft_email' => env('SSS_DRAFT_EMAIL', 'servicecrane.sss@gmail.com'),
    'mail_transport' => env('SSS_MAIL_TRANSPORT', 'google'),
    'google_client_id' => env('GOOGLE_CLIENT_ID'),
    'google_client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'node_binary' => env('NODE_BINARY', 'node'),
];
