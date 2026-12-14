<?php

return [
    // Map SIGA categories to labor roles for the administrative category change.
    'receipt_roles' => [],

    'my_receipts_excluded_payroll_codes' => ['1110'],
    'my_receipts_payroll_statuses' => [3],

    'approved_certificate_issuer' => env('PAYROLL_CERTIFICATE_APPROVED_ISSUER'),
];
