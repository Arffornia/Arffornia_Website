<?php

namespace Database\Factories;

use App\Models\ServiceAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceAccount>
 */
class ServiceAccountFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'client_id' => fake()->uuid(),
            'client_secret' => 'unused',
            'roles' => 'game_server',
        ];
    }
}
