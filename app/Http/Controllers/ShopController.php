<?php

namespace App\Http\Controllers;

use App\Content\PackVisibility;
use App\Models\ShopItem;
use App\Rewards\CrateCatalog;
use App\Services\ShopItemsService;
use Illuminate\Contracts\View\View;

class ShopController extends Controller
{
    private ShopItemsService $shopItemsService;

    public function __construct(ShopItemsService $shopItemsService, private readonly CrateCatalog $crates, private readonly PackVisibility $visibility)
    {
        $this->shopItemsService = $shopItemsService;
    }

    /**
     * Load the shop view
     */
    public function shopView(): View
    {
        return $this->loadShop();
    }

    /**
     * Load the shop view with a specific item pre-selected.
     */
    public function shopItemView(ShopItem $item): View
    {
        abort_unless($this->visibility->showsShopItem($item), 404);

        return $this->loadShop($item->id);
    }

    /**
     * Helper to load the shop view with optional initial item.
     */
    private function loadShop(?int $initialItemId = null): View
    {
        $newestItems = $this->shopItemsService->getNewest(6);

        return view(
            'pages.shop',
            [
                'hasItems' => $newestItems->isNotEmpty(),
                'newestItems' => $newestItems,
                'saleItems' => $this->shopItemsService->getDiscounts(6),
                'bestSellerItems' => $this->shopItemsService->getBestSellers(6),
                'initialItemId' => $initialItemId,
                'crates' => $this->crates->all(),
            ]
        );
    }
}
