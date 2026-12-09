<?php

namespace Database\Factories;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\ReminderLog>
 */
class ReminderLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'type' => ReminderType::Manual,
            'cycle_expiry_date' => now()->addMonth()->toDateString(),
            'scheduled_for' => now()->toDateString(),
            'target' => fake()->numerify('1203############@g.us'),
            'message' => fake()->sentence(),
            'status' => ReminderStatus::Queued,
            'attempts' => 0,
        ];
    }
}
