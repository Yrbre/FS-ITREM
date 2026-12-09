<?php

namespace Database\Factories;

use App\Enums\ItemStatus;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Item>
 */
class ItemFactory extends Factory
{
    public function definition(): array
    {
        $expiry = fake()->dateTimeBetween('+1 month', '+1 year');

        return [
            'name' => ucfirst(fake()->words(3, true)),
            'category_id' => Category::factory(),
            'pic_id' => User::factory(),
            'start_date' => (clone $expiry)->modify('-1 year'),
            'expiry_date' => $expiry,
            'status' => ItemStatus::Active,
        ];
    }

    public function stopped(): static
    {
        return $this->state(fn () => [
            'status' => ItemStatus::Stopped,
            'stopped_at' => now(),
            'stop_reason' => 'Tidak diperpanjang',
        ]);
    }
}
