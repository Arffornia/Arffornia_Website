<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ShopItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(2, true),
            'description' => $this->faker->sentence(),
            'img_url' => 'images/shop_items/meka_icon.png',
            'category_id' => 1,
            'real_price' => 100,
            'promo_price' => 0,
            'is_unique' => false,
            'commands' => ['give {player} minecraft:diamond 1'],
            'contents' => [['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 1]],
        ];
    }
}
