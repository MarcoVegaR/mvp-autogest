<?php

namespace App\Support;

final class SigaContract
{
    private const ARC_COMMON = [
        'text' => [
            'entity_code', 'tax_year', 'national_id', 'person_source_id', 'employment_status', 'beneficiary_name', 'beneficiary_tax_id',
            'withholding_agent_tax_id', 'authorized_signatory', 'signatory_title', 'signatory_authority', 'data_status',
            'administrative_unit_code', 'withholding_agent_state', 'beneficiary_rif', 'withholding_agent_rif', 'authorized_official_name',
        ],
        'varchar' => [
            'withholding_agent_name', 'withholding_agent_address', 'withholding_agent_phone',
            'withholding_agent_city', 'withholding_agent_postal_code',
        ],
        'int4' => ['payroll_receipt_count', 'report_position_count'],
        '_text' => ['report_payroll_codes'],
    ];

    private const VIEWS = [
        'employees' => [
            'text' => ['entity_code', 'person_source_id', 'national_id', 'name', 'employee_number', 'employment_status'],
            'jsonb' => ['positions_json'],
            'date' => ['hire_date'],
        ],
        'receipts' => [
            'text' => [
                'receipt_source_id', 'payroll_source_id', 'entity_code', 'person_source_id', 'national_id', 'position_code',
                'exercise', 'document_number', 'payroll_code', 'payroll_name', 'period', 'employee_name', 'job_code', 'job_title',
                'assigned_unit_name', 'work_location_name', 'work_schedule_name', 'employment_condition_name',
                'payroll_group_code', 'payroll_group_name', 'payment_method', 'bank_account_masked',
            ],
            'date' => ['period_start', 'period_end', 'payment_date'],
            'int2' => ['payroll_status', 'payment_method_code'],
            'int4' => ['item_count'],
            'float8' => ['total_assignments', 'total_deductions', 'total_employee_withholdings', 'total_employer_contributions', 'net_pay'],
        ],
        'receipt_items' => [
            'text' => [
                'item_source_id', 'receipt_source_id', 'payroll_source_id', 'entity_code', 'person_source_id', 'national_id',
                'position_code', 'exercise', 'payroll_code', 'period', 'concept_code', 'concept_name',
            ],
            'int2' => ['payroll_status', 'concept_type'],
            'int4' => ['item_count', 'item_order'],
            'float8' => ['assignment_amount', 'deduction_amount', 'employer_contribution_amount', 'employee_withholding_amount'],
        ],
        'payroll_runs' => [
            'text' => ['payroll_source_id', 'entity_code', 'exercise', 'payroll_code', 'period'],
            'int2' => ['payroll_status'],
            'int4' => ['receipt_count'],
        ],
        'arc_annual' => [
            'int4' => ['months_with_data'],
            'numeric' => [
                'annual_listed_remuneration', 'annual_pension_retirement_concepts',
                'annual_listed_non_pension_remuneration', 'annual_income_tax_withheld',
            ],
        ],
        'arc_monthly' => [
            'int4' => ['payment_month', 'withholding_rate_count'],
            'date' => ['first_payment_date', 'last_payment_date'],
            'text' => ['month_name', 'withholding_rates_or_quantities'],
            'numeric' => ['listed_remuneration', 'pension_retirement_concepts', 'listed_non_pension_remuneration', 'income_tax_withheld'],
        ],
        'arc_report' => [
            'text' => [
                'source_document_key', 'entity_code', 'administrative_unit_code', 'tax_year', 'source_exercise',
                'national_id', 'person_source_id', 'beneficiary_name', 'beneficiary_rif', 'payroll_code',
                'payroll_name', 'month_name', 'withholding_agent_name', 'withholding_agent_rif',
                'withholding_agent_address', 'withholding_agent_phone', 'withholding_agent_city',
                'withholding_agent_postal_code', 'withholding_agent_state', 'authorized_official_name',
                'authorized_official_national_id', 'authorized_official_rif', 'signatory_title',
                'signatory_authority', 'position_source_id', 'execution_unit_name', 'distribution_code',
                'work_location_name', 'id_dp', 'id_uel', 'id_ue',
            ],
            'int4' => ['payment_month', 'source_row_order'],
            'numeric' => [
                'listed_remuneration', 'income_tax_withheld', 'withholding_rate_or_quantity',
                'annual_listed_remuneration', 'annual_income_tax_withheld',
            ],
        ],
    ];

    /**
     * @return array<string, string>
     */
    public static function columns(string $view): array
    {
        $groups = self::VIEWS[$view];
        if ($view === 'arc_annual' || $view === 'arc_monthly') {
            $groups = array_merge_recursive(self::ARC_COMMON, $groups);
        }

        $columns = [];
        foreach ($groups as $type => $names) {
            $columns += array_fill_keys($names, $type);
        }

        return $columns;
    }
}
