<?php

return [
    'name' => 'Pension',

    // role_id values that can see every employee's pension (1 = User::ADMIN).
    'manager_role_ids' => [1],

    // A payslip deduction line counts as "pension" when its salary item name contains one of these
    // words (case-insensitive). "Pension Scheme", "Pension Top-up", "Employer Pension" all match "pension".
    'name_keywords' => ['pension'],

    // Optional: also count these exact salary item ids (salary_items_names.id), whatever their name.
    'salary_item_ids' => [],
];
