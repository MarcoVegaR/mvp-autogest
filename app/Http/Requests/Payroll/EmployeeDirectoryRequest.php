<?php

namespace App\Http\Requests\Payroll;

use App\Services\Payroll\EmployeeDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeDirectoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_active === true && $this->user()->can('payroll.employees.view');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'scope' => ['nullable', Rule::in(['active', 'observed', 'portal', 'all'])],
            'unit' => ['nullable', 'array', 'list'],
            'unit.*' => ['required', 'string', 'max:260'],
            'location_node' => ['nullable', 'string', 'max:260'],
            'location_direction' => ['nullable', 'string', 'max:260'],
            'location_direct' => ['nullable', 'boolean'],
            'location_unconfirmed' => ['nullable', 'boolean'],
            'type' => ['nullable', 'array', 'list'],
            'type.*' => ['required', 'string', Rule::in(array_keys(EmployeeDirectory::TYPES))],
            'status' => ['nullable', 'array', 'list'],
            'status.*' => ['required', 'string', 'max:8'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'search.max' => 'La búsqueda admite hasta 120 caracteres.',
            'scope.in' => 'El alcance del directorio no es válido.',
            'type.*.in' => 'El tipo de empleado no es válido.',
            'status.*.max' => 'El código de estado laboral SIGA admite hasta ocho caracteres.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->missing('scope') && $this->boolean('outside')) {
            $this->merge(['scope' => 'all']);
        }

        foreach (['unit', 'type', 'status'] as $field) {
            $value = $this->input($field);
            if (is_string($value) && $value !== '') {
                $this->merge([$field => [$value === 'ps' && $field === 'type' ? 'survivor' : $value]]);
            }
        }
    }
}
