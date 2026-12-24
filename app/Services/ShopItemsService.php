<?php

namespace App\Services;

use App\Content\PackVisibility;
use App\Economy\Wallet;
use App\Models\PendingReward;
use App\Models\ShopItem;
use App\Models\User;
use App\Models\UserSale;
use App\Repositories\ShopItemsRepository;
use App\Rewards\LegacyCommandConverter;
use App\Rewards\RewardCatalog;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShopItemsService
{
    public function __construct(private readonly ShopItemsRepository $repository, private readonly Wallet $wallet, private readonly PackVisibility $visibility) {}

    /**
     * Get size best seller
     *
     * @param [type] $size
     * @return Collection<User>
     */
    public function getBestSellers($size)
    {
        $size = min(25, max(0, $size));
        $bestSellers = $this->repository->getBestSellers($size);

        foreach ($bestSellers as &$item) {
            $item->img_url = url($item->img_url);
        }

        return $bestSellers->map->inLocale();
    }

    /**
     * get size newest shop items
     *
     * @param [type] $size
     * @return Collection<ShopItem>
     */
    public function getNewest($size)
    {
        $size = min(25, max(0, $size));
        $newest = $this->repository->getNewest($size);

        foreach ($newest as &$item) {
            $item->img_url = url($item->img_url);
        }

        return $newest->map->inLocale();
    }

    /**
     * Get size discounts
     *
     * @param [type] $size
     * @return Collection<ShopItem>
     */
    public function getDiscounts($size)
    {
        $size = min(25, max(0, $size));
        $sales = $this->repository->getDiscounts($size);

        foreach ($sales as &$item) {
            $item->img_url = url($item->img_url);
        }

        return $sales->map->inLocale();
    }

    /**
     * Get a single shop item by ID
     */
    public function getItemById(int $id): ?ShopItem
    {
        $item = $this->repository->findItemById($id);

        if ($item) {
            $item->img_url = url($item->img_url);
        }

        return $item?->inLocale();
    }

    /**
     * Handles the purchase of an item by a user.
     */
    public function purchaseItem(User $user, ShopItem $item): array
    {
        try {
            $contents = RewardCatalog::validate($item->contents);
        } catch (ValidationException) {
            return ['success' => false, 'message' => __('messages.shop.not_deliverable')];
        }
        if (! $this->visibility->showsShopItem($item)) {
            return ['success' => false, 'message' => __('messages.shop.not_deliverable')];
        }
        // Arffs are never sold for Arffs (spec 027); a shop row with a currency entry is a configuration mistake.
        if (in_array('currency', array_column($contents, 'type'), true)) {
            return ['success' => false, 'message' => __('messages.shop.not_deliverable')];
        }

        $price = $item->promo_price > 0 ? $item->promo_price : $item->real_price;

        try {
            // Balance and ownership are checked and updated while holding a lock on the
            // buyer's row, so concurrent purchases by the same user are serialized.
            $failure = DB::transaction(function () use ($user, $item, $price, $contents) {
                /** @var User $buyer */
                $buyer = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                if ($item->is_unique) {
                    $isAlreadyOwned = UserSale::where('user_id', $buyer->id)
                        ->where('shop_item_id', $item->id)
                        ->exists();

                    if ($isAlreadyOwned) {
                        return __('messages.shop.already_owned');
                    }
                }

                if ($buyer->money < $price) {
                    return __('messages.shop.not_enough_money');
                }

                $sale = UserSale::create([
                    'user_id' => $buyer->id,
                    'shop_item_id' => $item->id,
                ]);
                $this->wallet->debit($buyer, (int) $price, Wallet::REASON_SHOP, "shop:sale:{$sale->id}", "shop_item:{$item->id}");

                PendingReward::create([
                    'user_id' => $buyer->id,
                    'shop_item_id' => $item->id,
                    'contents' => $contents,
                    'commands' => $item->commands ?? LegacyCommandConverter::toLegacyCommands($contents),
                    'status' => PendingReward::STATUS_PENDING,
                    'source' => PendingReward::SOURCE_SHOP,
                    'announce' => true,
                    'label' => ['en' => $item->localized('name', 'en'), 'fr' => $item->localized('name', 'fr')],
                ]);

                return null;
            });
        } catch (Exception $e) {
            report($e);

            return ['success' => false, 'message' => __('messages.shop.transaction_error')];
        }

        if ($failure !== null) {
            return ['success' => false, 'message' => $failure];
        }

        // Keep the caller's model in sync with the database
        $user->refresh();

        return ['success' => true, 'message' => __('messages.shop.purchased', ['item' => $item->localized('name')])];
    }

    /**
     * Only the player-facing text; prices and contents are edited elsewhere. Blank English is stored as ''
     * (NOT NULL column) and falls back to French.
     *
     * @param  array<string, string|null>  $data
     */
    public function saveText(ShopItem $item, array $data): void
    {
        $item->fill([
            'name' => $data['name'] ?? '',
            'name_fr' => $data['name_fr'] ?? null,
            'description' => $data['description'] ?? '',
            'description_fr' => $data['description_fr'] ?? null,
        ])->save();
    }
}
