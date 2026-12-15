<?php

return [
    // Map SIGA categories to labor roles for the administrative category change.
    'receipt_roles' => [],

    'my_receipts_excluded_payroll_codes' => [
        '1069',
        '1105',
        '1106',
        '1109',
        '1110',
        '1111',
        '1113',
        '1114',
        '1143',
    ],
    'my_receipts_payroll_statuses' => [3],

    'approved_certificate_issuer' => env('PAYROLL_CERTIFICATE_APPROVED_ISSUER'),
];
