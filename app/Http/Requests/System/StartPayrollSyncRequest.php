<?php

namespace App\Http\Requests\System;

use App\Enums\SigaDataset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartPayrollSyncRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->is_active && $this->user()->can('payroll.sync.run');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array>
     */
    public function rules(): array
    {
        return [
            'dataset' => ['required', Rule::in(['all', ...array_column(SigaDataset::cases(), 'value')])],
        ];
    }

    public function messages(): array
    {
        return ['dataset.required' => 'Selecciona un conjunto.', 'dataset.in' => 'El conjunto seleccionado no existe.'];
    }
}
