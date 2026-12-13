<?php

namespace App\Http\Requests\System;

use App\Enums\SigaDataset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollSyncIncidentsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->is_active === true && $this->user()->can('payroll.alerts.view');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array>
     */
    public function rules(): array
    {
        return [
            'dataset' => ['nullable', 'string', Rule::enum(SigaDataset::class)],
            'resolution' => ['nullable', 'string', Rule::in(['open', 'resolved'])],
        ];
    }

    public function messages(): array
    {
        return [
            'dataset.enum' => 'El conjunto de SIGA no es válido.',
            'resolution.in' => 'El estado de la incidencia no es válido.',
        ];
    }
}
