<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserAchievement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserAchievement> */
class UserAchievementFactory extends Factory
{
    protected $model = UserAchievement::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'achievement_id' => 'arffornia:'.$this->faker->unique()->slug(2),
            'level' => 1,
            'unlocked_at' => now(),
            'source' => 'web',
        ];
    }
}
