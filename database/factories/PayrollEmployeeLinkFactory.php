<?php

namespace Database\Factories;

use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeeLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollEmployeeLink>
 */
class PayrollEmployeeLinkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payroll_employee_id' => PayrollEmployee::factory(),
            'user_id' => User::factory(),
            'access_enabled' => false,
        ];
    }
}
