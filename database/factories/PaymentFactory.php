<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        $paidAt = fake()->dateTimeBetween('-1 year', 'now');
        $month = (int) $paidAt->format('n');
        $year = (int) $paidAt->format('Y');

        return [
            'item_id' => Item::factory(),
            'period_month' => $month,
            'period_year' => $year,
            'invoice_no' => sprintf('INV-%d-%02d-%04d', $year, $month, fake()->unique()->numberBetween(1, 9999)),
            'paid_at' => $paidAt,
            'previous_expiry_date' => (clone $paidAt)->modify('+1 day'),
            'new_expiry_date' => (clone $paidAt)->modify('+1 year'),
            'created_by' => User::factory(),
        ];
    }
}
