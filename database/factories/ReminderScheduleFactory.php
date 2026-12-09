<?php

namespace Database\Factories;

use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\ReminderSchedule>
 */
class ReminderScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'days_before' => fake()->randomElement([30, 14, 7, 3, 1]),
        ];
    }
}
