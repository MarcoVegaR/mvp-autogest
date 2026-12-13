<?php

namespace Database\Factories;

use App\Models\PayrollEmployee;
use App\Models\PayrollHistoricalAdmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollHistoricalAdmission>
 */
class PayrollHistoricalAdmissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payroll_employee_id' => PayrollEmployee::factory()->state([
                'employment_status' => 'EG',
                'historical_only' => true,
            ]),
            'fiscal_year' => 2026,
            'reason' => fake()->sentence(),
            'authorized_by' => User::factory(),
            'executed_by' => User::factory(),
            'authorized_at' => now(),
            'executed_at' => now(),
        ];
    }
}
