<?php

namespace App\Enums;

enum SigaDataset: string
{
    case Employees = 'employees';
    case Receipts = 'receipts';
    case Arc = 'arc';

    /**
     * @return list<string>
     */
    public function views(): array
    {
        return match ($this) {
            self::Employees => ['employees'],
            self::Receipts => ['receipts', 'receipt_items', 'payroll_runs'],
            self::Arc => ['arc_report'],
        };
    }
}
