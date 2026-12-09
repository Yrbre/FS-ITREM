<?php

namespace Database\Factories;

use App\Enums\SettingType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Setting>
 */
class SettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => 'test.'.fake()->unique()->word(),
            'value' => fake()->word(),
            'type' => SettingType::String,
        ];
    }
}
