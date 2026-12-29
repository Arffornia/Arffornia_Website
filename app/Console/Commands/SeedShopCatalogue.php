<?php

namespace App\Console\Commands;

use App\Models\ShopItem;
use Illuminate\Console\Command;

/** Creates the items of resources/shop/catalogue.json once each, by slug: one that exists keeps its text and price. */
class SeedShopCatalogue extends Command
{
    protected $signature = 'shop:seed-catalogue
        {--path= : catalogue file, resources/shop/catalogue.json by default}
        {--allow-production : Allow running when APP_ENV is production}';

    protected $description = 'Create the missing shop items of resources/shop/catalogue.json; existing ones are left alone';

    public function handle(): int
    {
        if ($this->laravel->environment('production') && ! $this->option('allow-production')) {
            $this->error('Refusing to fill the shop in production without --allow-production: opening the shop is a human decision.');

            return self::FAILURE;
        }

        $catalogue = json_decode((string) file_get_contents($this->option('path') ?: resource_path('shop/catalogue.json')), true, flags: JSON_THROW_ON_ERROR);
        $now = now();

        foreach ($catalogue['items'] as $position => $entry) {
            if (ShopItem::where('slug', $entry['slug'])->exists()) {
                $this->line("kept {$entry['slug']}");

                continue;
            }

            $item = (new ShopItem)->forceFill([
                'slug' => $entry['slug'],
                'name' => $entry['name'],
                'name_fr' => $entry['name_fr'],
                'description' => $entry['description'],
                'description_fr' => $entry['description_fr'],
                'img_url' => '/icons/128/'.str_replace(':', '/', $entry['contents'][0]['item']).'.png',
                'category_id' => 1,
                'real_price' => $entry['price'],
                'promo_price' => 0,
                'is_unique' => false,
                'contents' => $entry['contents'],
                // The shop lists the newest first: this keeps the order of the file.
                'created_at' => $now->copy()->subSeconds($position),
            ]);
            $item->save();
            $this->line("created {$entry['slug']} (#{$item->id})");
        }

        return self::SUCCESS;
    }
}
