<?php

namespace Database\Factories;

use App\Models\PayrollEmployee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollEmployee>
 */
class PayrollEmployeeFactory extends Factory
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
            'source_person_id' => fake()->unique()->numerify('##########'),
            'national_id' => fake()->unique()->numerify('00######'),
            'name' => fake()->name(),
            'employment_status' => 'AC',
            'positions' => [],
        ];
    }
}
