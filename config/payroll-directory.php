<?php

return [
    // Labels and portal roster eligibility are approved independently.
    'categories' => [
        'AC' => ['type' => 'fixed', 'operational' => false],
        'CT' => ['type' => 'contracted', 'operational' => false],
        'JU' => ['type' => 'retired', 'operational' => false],
        'PE' => ['type' => 'pensioner', 'operational' => false],
        'PS' => ['type' => 'survivor', 'operational' => false],
    ],

    // Enable a directory action by naming its authorized GET entry route.
    'routes' => [
        'receipts' => 'payroll.employees.receipts',
        'certificate' => filled(env('PAYROLL_CERTIFICATE_APPROVED_ISSUER')) ? 'payroll.employees.certificate' : null,
        'arc' => 'payroll.employees.arc',
    ],

    'demo_routes' => [
        'certificate' => 'payroll.employees.certificate',
    ],
];
