<?php

namespace App\Http\Controllers;

use App\Content\PackVisibility;
use App\Models\ShopItem;
use App\Services\ShopItemsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopItemsController extends Controller
{
    private ShopItemsService $shopItemsService;

    public function __construct(ShopItemsService $shopItemsService, private readonly PackVisibility $visibility)
    {
        $this->shopItemsService = $shopItemsService;
    }

    /**
     * Return the size best sallers
     *
     * @param  int  $size
     * @return Collection<ShopItem>
     */
    public function bestSellers($size)
    {
        return $this->shopItemsService->getBestSellers($size);
    }

    /**
     * Return the size best sellers as JSON
     *
     * @param  int  $size
     * @return JsonResponse
     */
    public function bestSellersJson($size)
    {
        $data = $this->bestSellers($size);

        return response()->json($data);
    }

    /**
     *  Return the size newest items
     *
     * @param  int  $size
     * @return Collection<ShopItem>
     */
    public function newest($size)
    {
        return $this->shopItemsService->getNewest($size);
    }

    /**
     * Return the size newest items as JSON
     *
     * @param  int  $size
     */
    public function newestJson($size): JsonResponse
    {
        $data = $this->newest($size);

        return response()->json($data);
    }

    /**
     * Return the size discounts items
     *
     * @param  int  $size
     * @return Collection<ShopItem>
     */
    public function sales($size)
    {
        return $this->shopItemsService->getDiscounts($size);
    }

    /**
     * Return the size discounts items as JSON
     *
     * @param  int  $size
     */
    public function salesJson($size): JsonResponse
    {
        $data = $this->sales($size);

        return response()->json($data);
    }

    /**
     * Return a single shop item as JSON
     */
    public function itemDetailsJson(ShopItem $item): JsonResponse
    {
        abort_unless($this->visibility->showsShopItem($item), 404);
        $item = $item->inLocale();
        $item->img_url = url($item->img_url);

        return response()->json($item);
    }

    /**
     * Handle the item purchase logic for web routes.
     */
    public function buyItemWeb(Request $request, ShopItem $item): JsonResponse
    {
        $user = $request->user();
        $result = $this->shopItemsService->purchaseItem($user, $item);

        return response()->json($result);
    }
}
