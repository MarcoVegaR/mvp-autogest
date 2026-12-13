<?php

namespace Database\Factories;

use App\Models\PayrollSyncRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollSyncRun>
 */
class PayrollSyncRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_code' => '0000000001',
            'dataset' => 'employees',
            'contract_version' => 'v1',
            'status' => 'pending',
        ];
    }
}
