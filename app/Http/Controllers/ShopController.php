<?php

namespace App\Http\Controllers;

use App\Content\PackVisibility;
use App\Cosmetics\Showcase;
use App\Cosmetics\Wardrobe;
use App\Models\ShopItem;
use App\Rewards\CrateCatalog;
use App\Services\ShopItemsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class ShopController extends Controller
{
    private const ITEMS_SHOWN = 24;

    private ShopItemsService $shopItemsService;

    public function __construct(ShopItemsService $shopItemsService, private readonly CrateCatalog $crates, private readonly PackVisibility $visibility, private readonly Showcase $showcase, private readonly Wardrobe $wardrobe)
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
        $player = Auth::user();
        $newestItems = $this->shopItemsService->getNewest(self::ITEMS_SHOWN);

        return view(
            'pages.shop',
            [
                'hasItems' => $newestItems->isNotEmpty(),
                'newestItems' => $newestItems,
                'saleItems' => $this->shopItemsService->getDiscounts(6),
                // Every item counts as a best seller until one is sold: the list only means something after that.
                'bestSellerItems' => $this->shopItemsService->getBestSellers(6)->where('user_sales_count', '>', 0)->values(),
                'families' => $this->showcase->families(),
                'ownedKeys' => $player === null ? [] : $this->wardrobe->owned($player)->pluck('cosmetic_key')->all(),
                'moneyReport' => $this->moneyReport(),
                'initialItemId' => $initialItemId,
                'crates' => $this->crates->all(),
            ]
        );
    }

    /**
     * The owner's figures of config/shop.php: nothing until they set the month, then only the lines they filled.
     *
     * @return array{month: string, costs: array<string, int|float>, received: int|float|null}|null
     */
    private function moneyReport(): ?array
    {
        $report = config('shop.money_report');
        $costs = array_filter($report['costs'], fn ($amount) => $amount !== null);
        if ($report['month'] === null || $costs === []) {
            return null;
        }

        return ['month' => $report['month'], 'costs' => $costs, 'received' => $report['received']];
    }
}
