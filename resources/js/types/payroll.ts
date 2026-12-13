import type { PaginatedData } from './ui';

export type PayrollEmployee = {
    id: number;
    national_id: string | null;
    name: string | null;
    employee_number: string | null;
    hire_date: string | null;
    positions: Array<{
        id: string;
        title: string | null;
        unit: string | null;
        is_primary: boolean;
        is_active?: boolean;
    }>;
};

export type PayrollReceipt = {
    id: number;
    national_id: string | null;
    position_code: string | null;
    fiscal_year: number;
    source_status: number;
    payroll_code: string;
    payroll_name: string | null;
    period: string;
    period_label?: string;
    document_number: string | null;
    payment_date: string | null;
    employee_name: string | null;
    job_title: string | null;
    assigned_unit_name: string | null;
    work_location_name: string | null;
    payroll_group_name: string | null;
    work_schedule_name: string | null;
    employment_condition_name: string | null;
    payment_method: string | null;
    assignments_total: number | null;
    deductions_total: number | null;
    withholdings_total: number | null;
    employer_contributions_total: number | null;
    net_total: number | null;
    items?: PayrollReceiptItem[];
};

export type PayrollReceiptItem = {
    id: number;
    concept_code: string | null;
    description: string | null;
    concept_type: number | null;
    assignment_amount: number | null;
    deduction_amount: number | null;
    withholding_amount: number | null;
    employer_contribution_amount: number | null;
};

export type PaginatedPayrollReceipts = PaginatedData<PayrollReceipt>;
