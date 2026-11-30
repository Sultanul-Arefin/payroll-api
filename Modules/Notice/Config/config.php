<?php

return [
    'name' => 'Notice',

    // role_id values allowed to create/edit/publish notices (1 = User::ADMIN).
    'manager_role_ids' => [1],

    // Notice body is stored as plain text (tags stripped). Frontend must render it as text.
    'allow_html' => false,

    'attachment' => [
        'disk' => 'public',
        'path' => 'uploads/notices',
        'max_files' => 5,
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'],
    ],
];
