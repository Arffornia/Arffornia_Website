<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A paid and fulfilled small Arffs pack.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'product' => 'arffs_small',
            'amount_cents' => 500,
            'currency' => 'eur',
            'arffs' => 1200,
            'status' => Payment::STATUS_PAID,
            'fulfilled_at' => now(),
        ];
    }
}
