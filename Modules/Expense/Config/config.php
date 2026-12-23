<?php

return [
    'name' => 'Expense',

    // Which roles (role_id) may do what. 1 = User::ADMIN.
    // A role that approves, pays, manages or exports must also be in "view",
    // because "view" is what opens the admin area.
    'permissions' => [
        'view' => [1],      // open the admin page, see every claim, the audit log and summaries
        'approve' => [1],   // approve or reject claims (these roles also get "new claim" notifications)
        'pay' => [1],       // mark an approved claim as reimbursed
        'manage' => [1],    // categories and their limits
        'export' => [1],    // download the Excel / PDF report
    ],

    // How a reimbursement was paid. There is deliberately no "with salary" option:
    // reimbursements are kept apart from regular salary payments and never touch payslips.
    'payment_methods' => ['cash', 'bank_transfer', 'mobile_banking', 'cheque', 'other'],

    'receipts' => [
        'disk' => 'public',
        'path' => 'uploads/expenses',
        'max_files' => 5,
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    // Most rows an Excel / PDF report may contain.
    'export_max_rows' => 5000,
];
