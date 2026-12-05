<?php

namespace Database\Seeders;

use App\Models\LauncherImage;
use App\Models\Milestone;
use App\Models\MilestoneClosure;
use App\Models\MilestoneRequirement;
use App\Models\MilestoneUnlock;
use App\Models\MilestoneUser;
use App\Models\News;
use App\Models\Recipe;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // $this->call(SvcUserSeeder::class);

        Stage::factory(3)->create();

        Milestone::create([
            'name' => 'Mekanism Factory Tier 1',
            'description' => 'Basic of meka',
            'stage_id' => 1,
            'reward_progress_points' => 20,
            'icon_type' => 'tech',
            'x' => 1,
            'y' => 2,
        ]);

        Milestone::create([
            'name' => 'Mekanism Factory Tier 2',
            'description' => 'Basic of meka',
            'stage_id' => 2,
            'reward_progress_points' => 200,
            'icon_type' => 'tech',
            'x' => 3,
            'y' => 1,
        ]);

        Milestone::create([
            'name' => 'Mekanism Factory Tier 3',
            'description' => 'Basic of meka',
            'stage_id' => 3,
            'reward_progress_points' => 2000,
            'icon_type' => 'tech',
            'x' => 3,
            'y' => 3,
        ]);

        Milestone::create([
            'name' => 'Mekanism Pipe Tier 1',
            'description' => 'Basic of meka',
            'stage_id' => 2,
            'reward_progress_points' => 20,
            'icon_type' => 'pipe',
            'x' => 1,
            'y' => 7,
        ]);

        Milestone::create([
            'name' => 'Mekanism Pipe Tier 2',
            'description' => 'Basic of meka',
            'stage_id' => 3,
            'reward_progress_points' => 200,
            'icon_type' => 'pipe',
            'x' => 3,
            'y' => 6,

        ]);

        Milestone::create([
            'name' => 'Botania Tier 1',
            'description' => 'Basic of bota',
            'stage_id' => 1,
            'reward_progress_points' => 20,
            'icon_type' => 'magic',
            'x' => 3,
            'y' => 8,

        ]);

        Milestone::create([
            'name' => 'Botania Tier 2',
            'description' => 'Basic of bota',
            'stage_id' => 2,
            'reward_progress_points' => 200,
            'icon_type' => 'magic',
            'x' => 6,
            'y' => 6,

        ]);

        MilestoneClosure::create([
            'milestone_id' => 1,
            'descendant_id' => 2,
        ]);

        MilestoneClosure::create([
            'milestone_id' => 2,
            'descendant_id' => 3,
        ]);

        MilestoneClosure::create([
            'milestone_id' => 1,
            'descendant_id' => 4,
        ]);

        MilestoneClosure::create([
            'milestone_id' => 4,
            'descendant_id' => 5,
        ]);

        MilestoneClosure::create([
            'milestone_id' => 6,
            'descendant_id' => 7,
        ]);

        MilestoneClosure::create([
            'milestone_id' => 3,
            'descendant_id' => 7,
        ]);

        User::factory(10)->create();
        Vote::factory(25)->create();

        for ($i = 0; $i < 10; $i++) {
            MilestoneUser::factory()->create();
        }

        MilestoneUnlock::create([
            'milestone_id' => 1,
            'item_id' => 'minecraft:oak_planks',
            'display_name' => 'Oak Planks',
            'recipes_to_ban' => ['minecraft:crafting_table'],
            'shop_price' => 10,
            'image_path' => 'minecraft_oak_planks.png',
        ]);

        MilestoneRequirement::create([
            'milestone_id' => 1,
            'item_id' => 'minecraft:oak_log',
            'display_name' => 'Oak Log',
            'image_path' => 'minecraft_oak_log.png',
            'amount' => 10,
        ]);

        MilestoneRequirement::create([
            'milestone_id' => 2,
            'item_id' => 'minecraft:iron_ore',
            'display_name' => 'Iron Ore',
            'image_path' => 'minecraft_iron_ore.png',
            'amount' => 64,
        ]);

        MilestoneUnlock::create([
            'milestone_id' => 1,
            'item_id' => 'minecraft:oak_slab',
            'display_name' => 'Oak Slab',
            'recipes_to_ban' => ['minecraft:oak_slab'],
            'shop_price' => 5,
            'image_path' => 'minecraft_oak_slab.png',
        ]);

        MilestoneUnlock::create([
            'milestone_id' => 2,
            'item_id' => 'minecraft:iron_ingot',
            'display_name' => 'Iron Ingot',
            'recipes_to_ban' => ['minecraft:iron_ingot'],
            'shop_price' => 42,
            'image_path' => 'minecraft_iron_ingot.png',
        ]);

        $alloyRecipes = [
            ['bronze_ingot', [['tag' => 'c:ingots/copper', 'count' => 3], ['tag' => 'c:ingots/tin', 'count' => 1]], 'mekanism:ingot_bronze', 'Bronze Ingot', 4],
            ['brass_ingot', [['tag' => 'c:ingots/copper', 'count' => 1], ['tag' => 'c:ingots/zinc', 'count' => 1]], 'create:brass_ingot', 'Brass Ingot', 2],
            ['constantan_ingot', [['tag' => 'c:ingots/copper', 'count' => 1], ['tag' => 'c:ingots/nickel', 'count' => 1]], 'immersiveengineering:ingot_constantan', 'Constantan Ingot', 2],
            ['electrum_ingot', [['tag' => 'c:ingots/gold', 'count' => 1], ['tag' => 'c:ingots/silver', 'count' => 1]], 'immersiveengineering:ingot_electrum', 'Electrum Ingot', 2],
        ];
        foreach ($alloyRecipes as [$name, $ingredients, $resultItem, $displayName, $count]) {
            $alloyUnlock = MilestoneUnlock::create([
                'milestone_id' => 2,
                'item_id' => $resultItem,
                'display_name' => $displayName,
                'recipes_to_ban' => [],
            ]);
            Recipe::create([
                'milestone_unlock_id' => $alloyUnlock->id,
                'type' => "arffornia:alloy_furnace/{$name}",
                'machine' => 'arffornia:alloy_furnace',
                'ingredients' => $ingredients,
                'result' => [['item' => $resultItem, 'count' => $count]],
                'energy' => 2000,
                'time' => 200,
            ]);
        }

        News::create([
            'title' => 'A wonderful article 1!',
            'title_fr' => 'Un magnifique article 1 !',
            'content' => '<h1>Hi, I am the heading of article 1</h1><p>And I am paragraph 1</p><p>And I am paragraph 2</p>',
            'content_fr' => "<h1>Salut je suis un titre de l'article 1</h1><p>Et moi je suis le paragraphe 1</p><p>Et moi je suis le paragraphe 2</p>",
            'imgUrl' => 'images/screenshots1920x1080/caveBg1920x1080.jpg',
        ]);
        News::create([
            'title' => 'Another wonderful article 2!',
            'title_fr' => 'Un autre magnifique article 2 !',
            'content' => '<h1>Hi, I am the heading of article 2</h1><p>And I am paragraph 1</p><p>And I am paragraph 2</p>',
            'content_fr' => "<h1>Salut je suis un titre de l'article 2</h1><p>Et moi je suis le paragraphe 1</p><p>Et moi je suis le paragraphe 2</p>",
            'imgUrl' => 'images/screenshots1920x1080/Cherry-blossomBg1920x1080.png',
        ]);
        News::create([
            'title' => 'A very long title to see how it looks 3',
            'title_fr' => 'Un tres long titre pour voir ce que ca fait 3',
            'content' => '<h1>Hi, I am the heading of article 3</h1><p>And I am paragraph 1</p><p>And I am paragraph 2</p>',
            'content_fr' => "<h1>Salut je suis un titre de l'article 3</h1><p>Et moi je suis le paragraphe 1</p><p>Et moi je suis le paragraphe 2</p>",
            'imgUrl' => 'images/screenshots1920x1080/caveBg1920x1080.jpg',
        ]);
        News::create([
            'title' => 'I am short 4',
            'title_fr' => 'je suis short 4',
            'content' => '<h1>Hi, I am the heading of article 4</h1><p>And I am paragraph 1</p><p>And I am paragraph 2</p>',
            'content_fr' => "<h1>Salut je suis un titre de l'article 4</h1><p>Et moi je suis le paragraphe 1</p><p>Et moi je suis le paragraphe 2</p>",
            'imgUrl' => 'images/screenshots1920x1080/Cherry-blossomBg1920x1080.png',
        ]);

        LauncherImage::create([
            'path' => 'images/screenshots1920x1080/caveBg1920x1080.jpg',
            'in_prod' => true,
        ]);

        LauncherImage::create([
            'path' => 'images/screenshots1920x1080/Cherry-blossomBg1920x1080.png',
            'in_prod' => false,
        ]);

        ShopItem::create([
            'name' => 'AE2 Kit',
            'name_fr' => 'Kit AE2',
            'description' => 'Make your brain great again !',
            'description_fr' => 'Rends sa grandeur à ton cerveau !',
            'img_url' => 'images/shop_items/ae2_icon.png',
            'category_id' => 0,
            'real_price' => 1250,
            'promo_price' => 0,
            'commands' => [
                'give {player} minecraft:iron_ingot 64',
                'give {player} minecraft:gold_ingot 32',
                'give {player} minecraft:diamond 8',
                'give {player} minecraft:quartz 64',
            ],
            'contents' => [
                ['type' => 'item', 'item' => 'minecraft:iron_ingot', 'count' => 64],
                ['type' => 'item', 'item' => 'minecraft:gold_ingot', 'count' => 32],
                ['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 8],
                ['type' => 'item', 'item' => 'minecraft:quartz', 'count' => 64],
            ],
        ]);

        ShopItem::create([
            'name' => 'Meka Kit',
            'name_fr' => 'Kit Meka',
            'description' => "Let's unlock the nuclear power !",
            'description_fr' => "Débloque l'énergie nucléaire !",
            'img_url' => 'images/shop_items/meka_icon.png',
            'category_id' => 0,
            'real_price' => 1250,
            'promo_price' => 0,
            'commands' => [
                'give {player} minecraft:iron_block 16',
                'give {player} minecraft:redstone_block 32',
                'give {player} minecraft:netherite_ingot 2',
                'xp add {player} 500 levels',
            ],
            'contents' => [
                ['type' => 'item', 'item' => 'minecraft:iron_block', 'count' => 16],
                ['type' => 'item', 'item' => 'minecraft:redstone_block', 'count' => 32],
                ['type' => 'item', 'item' => 'minecraft:netherite_ingot', 'count' => 2],
            ],
        ]);

        ShopItem::create([
            'name' => 'Kitten Pet',
            'name_fr' => 'Chaton de compagnie',
            'description' => 'Let this kawaii kitten seduce you.',
            'description_fr' => 'Laisse ce chaton kawaii te séduire.',
            'img_url' => 'images/shop_items/kitten_pet.png',
            'category_id' => 0,
            'real_price' => 500,
            'promo_price' => 0,
            'commands' => [
                'lp user {player} permission set cosmetic.pet.kitten true',
                'say {player} a adopté un adorable chaton !',
            ],
            'contents' => [
                ['type' => 'permission', 'node' => 'cosmetic.pet.kitten', 'value' => true],
            ],
        ]);

        ShopItem::create([
            'name' => 'Dragon Pet',
            'name_fr' => 'Dragon de compagnie',
            'description' => "Who says a pet dragon isn't impressive ?",
            'description_fr' => "Qui a dit qu'un dragon de compagnie n'impressionnait pas ?",
            'img_url' => 'images/shop_items/dragon_pet.png',
            'category_id' => 0,
            'real_price' => 750,
            'promo_price' => 0,
            'commands' => [
                'lp user {player} permission set cosmetic.pet.dragon true',
                'say {player} est maintenant accompagné d\'un puissant dragon !',
            ],
            'contents' => [
                ['type' => 'permission', 'node' => 'cosmetic.pet.dragon', 'value' => true],
            ],
        ]);

        ShopItem::create([
            'name' => 'Dinosaur Pet',
            'name_fr' => 'Dinosaure de compagnie',
            'description' => 'The last of his species !',
            'description_fr' => 'Le dernier de son espèce !',
            'img_url' => 'images/shop_items/dinosaur_pet.png',
            'category_id' => 0,
            'real_price' => 750,
            'promo_price' => 0,
            'commands' => [
                'lp user {player} permission set cosmetic.pet.dinosaur true',
                'say Attention ! {player} a ramené un dinosaure à la vie !',
            ],
            'contents' => [
                ['type' => 'permission', 'node' => 'cosmetic.pet.dinosaur', 'value' => true],
            ],
        ]);

        // ? Note: To generation a hash from plainText:
        // ? php artisan tinker
        // ? bcrypt('admin');
        User::create([
            'name' => 'svc_ftbu',
            'uuid' => '$2y$12$5LS4/QVEvKVPBZZ09QsSyeJD.DRlxou/F0tt7CdmY8zTZyWJPn9yS',
            'money' => 0,
            'progress_point' => 0,
            'stage_id' => 0,
            'day_streak' => 0,
            'grade' => '',
            'role' => 'svc',
        ]);
    }
}
