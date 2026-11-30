<?php

return [
    'name' => 'Notice',

    // role_id values allowed to create/edit/publish notices (1 = User::ADMIN).
    'manager_role_ids' => [1],

    // Notice body is stored as plain text (tags stripped). Frontend must render it as text.
    'allow_html' => false,

    // How bell notifications are created when a notice is published:
    //  'after_response' = right after the HTTP response, NO queue worker needed (default)
    //  'queue'          = real queue (needs `php artisan queue:work` running)
    'notify_mode' => 'after_response',
    'mail_logo_url' => env('NOTICE_MAIL_LOGO_URL'),

    'attachment' => [
        'disk' => 'public',
        'path' => 'uploads/notices',
        'max_files' => 5,
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'],
    ],
];
