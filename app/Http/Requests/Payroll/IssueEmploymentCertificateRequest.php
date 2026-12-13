<?php

namespace App\Http\Requests\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class IssueEmploymentCertificateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $isHrRequest = $this->routeIs('payroll.employees.certificate.issue');

        return $user?->is_active === true
            && $user->can($isHrRequest ? 'payroll.certificates.view-any' : 'payroll.certificates.view-own')
            && $user->can($isHrRequest ? 'payroll.certificates.issue-any' : 'payroll.certificates.issue-own');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
