<?php

namespace App\Repositories;

use App\Content\PackVisibility;
use App\Models\ShopItem;
use Illuminate\Database\Eloquent\Collection;

class ShopItemsRepository
{
    public function __construct(private readonly PackVisibility $visibility) {}

    /**
     * Get best seller
     *
     * @return Collection<ShopItem>
     */
    public function getBestSellers(int $size)
    {
        return ShopItem::withCount('userSales')
            ->orderByDesc('user_sales_count')
            ->get()
            ->filter($this->visibility->showsShopItem(...))
            ->take($size)
            ->values();
    }

    /**
     * Get size newest items
     *
     * @return Collection<ShopItem>
     */
    public function getNewest(int $size)
    {
        return ShopItem::latest()
            ->get()
            ->filter($this->visibility->showsShopItem(...))
            ->take($size)
            ->values();
    }

    /**
     * Get size discounts items
     *
     * @return Collection<ShopItem>
     */
    public function getDiscounts(int $size)
    {
        return ShopItem::where('promo_price', '>', 0)
            ->whereColumn('promo_price', '<', 'real_price')
            ->orderByRaw('(real_price - promo_price) / real_price DESC')
            ->get()
            ->filter($this->visibility->showsShopItem(...))
            ->take($size)
            ->values();
    }

    /**
     * Find a single shop item by its ID.
     */
    public function findItemById(int $id): ?ShopItem
    {
        return ShopItem::find($id);
    }
}
