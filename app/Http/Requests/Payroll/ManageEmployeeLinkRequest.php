<?php

namespace App\Http\Requests\Payroll;

use App\Services\Payroll\EmployeeAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManageEmployeeLinkRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $action = $this->input('action');

        return $this->user()?->is_active === true && $this->user()->can('payroll.employees.view')
            && is_string($action) && isset(EmployeeAccess::PERMISSIONS[$action])
            && $this->user()->can(EmployeeAccess::PERMISSIONS[$action]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(array_keys(EmployeeAccess::PERMISSIONS))],
            'link_id' => ['required_unless:action,link', 'nullable', 'integer'],
            'decision_event_id' => ['nullable', 'integer'],
            'user_id' => ['required_if:action,link,correct', 'nullable', 'integer', 'exists:users,id'],
            'verified_email' => ['required_if:action,link,correct', 'nullable', 'email', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
            'evidence' => ['required', 'string', 'max:500'],
            'decided_by' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Indica el motivo de la decisión.',
            'evidence.required' => 'Indica la referencia de la evidencia institucional.',
            'verified_email.required_if' => 'Confirma el correo que verificaste con la ficha.',
            'user_id.required_if' => 'Selecciona una cuenta.',
        ];
    }
}
