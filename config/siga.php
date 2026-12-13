<?php

return [
    'entity' => '0000000001',
    'schema' => env('SIGA_DB_SCHEMA', 'public'),
    'query_timeout_ms' => (int) env('SIGA_QUERY_TIMEOUT_MS', 60000),
    'sync_max_staleness_minutes' => filled(env('SIGA_SYNC_MAX_STALENESS_MINUTES'))
        ? (int) env('SIGA_SYNC_MAX_STALENESS_MINUTES')
        : null,
    'backup' => [
        'directory' => filled(env('SIGA_BACKUP_DIRECTORY'))
            ? env('SIGA_BACKUP_DIRECTORY')
            : storage_path('app/private/siga-backups'),
        'pg_dump' => env('SIGA_PG_DUMP_BINARY', 'pg_dump'),
        'pg_restore' => env('SIGA_PG_RESTORE_BINARY', 'pg_restore'),
        'timeout_seconds' => (int) env('SIGA_BACKUP_TIMEOUT_SECONDS', 900),
        'connect_timeout_seconds' => (int) env('SIGA_BACKUP_CONNECT_TIMEOUT_SECONDS', 10),
    ],
    'enabled_datasets' => array_values(array_filter(array_map('trim', explode(',', (string) env('SIGA_ENABLED_DATASETS', 'employees,receipts'))))),
    'views' => [
        'employees' => env('SIGA_EMPLOYEES_VIEW', 'autogest_empleados'),
        'receipts' => env('SIGA_RECEIPTS_VIEW', 'autogest_recibos_enc'),
        'receipt_items' => env('SIGA_RECEIPT_ITEMS_VIEW', 'autogest_recibos_det'),
        'payroll_runs' => env('SIGA_PAYROLL_RUNS_VIEW', 'autogest_nominas_estado'),
        'arc_annual' => env('SIGA_ARC_ANNUAL_VIEW', 'autogest_arc_anual'),
        'arc_monthly' => env('SIGA_ARC_MONTHLY_VIEW', 'autogest_arc_mensual'),
        'arc_report' => env('SIGA_ARC_REPORT_VIEW', 'autogest_arc_report'),
    ],
    'demo_payroll_codes' => env('PAYROLL_DEMO_CODES')
        ? array_values(array_filter(array_map('trim', explode(',', env('PAYROLL_DEMO_CODES')))))
        : null,
];
