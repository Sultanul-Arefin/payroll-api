<?php

return [
    'name' => 'Asset',

    // role_id values allowed to manage assets (1 = User::ADMIN).
    'manager_role_ids' => [1],

    // A warranty ending within this many days is reported as "expiring soon".
    'warranty_alert_days' => 30,
];
