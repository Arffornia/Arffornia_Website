<?php

namespace App\Http\Controllers;

use App\Content\PackVisibility;
use App\Cosmetics\CosmeticRefused;
use App\Cosmetics\PurchaseOffer;
use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Http\Requests\BuyCosmeticRequest;
use App\Http\Requests\RefundCosmeticRequest;
use App\Models\Cosmetic;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The signed-in player buys a cosmetic with coins, or gets the coins back, after one confirmation page. */
class CosmeticPurchaseController extends Controller
{
    public function __construct(private readonly Wardrobe $wardrobe, private readonly Wallet $wallet, private readonly PackVisibility $visibility) {}

    public function confirmBuy(Request $request, string $key): View|RedirectResponse
    {
        $player = $request->user();
        $cosmetic = $this->onSale($key);
        if ($cosmetic === null) {
            return $this->withdrawn();
        }
        $owned = $this->wardrobe->entitlement($player, $key);
        if ($owned !== null && $owned->revoked_at === null) {
            Toast::info(__('api.cosmetic.already_owned'));

            return $this->toWardrobe($cosmetic);
        }

        return view('pages.cosmetic-buy', [
            'cosmetic' => $cosmetic,
            'offer' => $this->wardrobe->offer($player, $cosmetic),
            'balance' => $this->wallet->balance($player),
            'isLocked' => $this->wardrobe->isShopLocked($player),
            'isRefundUsed' => $owned?->undone_at !== null,
        ]);
    }

    public function buy(BuyCosmeticRequest $request, string $key): RedirectResponse
    {
        $cosmetic = $this->onSale($key);
        if ($cosmetic === null) {
            return $this->withdrawn();
        }

        try {
            $this->wardrobe->buy($request->user(), $key, new PurchaseOffer($request->integer('price'), $request->integer('purchase')));
        } catch (CosmeticRefused $e) {
            if ($e->reason === 'not_for_sale') {
                return $this->withdrawn();
            }
            Toast::error($e->playerMessage());

            return $e->reason === 'already_owned' ? $this->toWardrobe($cosmetic) : redirect()->route('shop.cosmetic', $key);
        }
        Toast::success(__('shop.buy.done', ['name' => $cosmetic->localizedName(), 'balance' => $this->coins($this->wallet->balance($request->user()))]));

        return $this->toWardrobe($cosmetic);
    }

    public function confirmRefund(Request $request, string $key): View|RedirectResponse
    {
        $player = $request->user();
        $owned = $this->wardrobe->entitlement($player, $key);
        $until = $owned === null ? null : $this->wardrobe->undoableUntil($owned);
        if ($owned === null || $until === null) {
            Toast::error(__('api.cosmetic.not_undoable'));

            return redirect()->route('wardrobe');
        }

        return view('pages.cosmetic-refund', [
            'cosmetic' => Cosmetic::findOrFail($key),
            'purchase' => $owned->purchase_count,
            'pricePaid' => (int) $owned->price_paid,
            'balance' => $this->wallet->balance($player),
            'until' => $until,
        ]);
    }

    public function refund(RefundCosmeticRequest $request, string $key): RedirectResponse
    {
        try {
            $balance = $this->wardrobe->undo($request->user(), $key, $request->integer('purchase'));
            Toast::success(__('wardrobe.refund.done', ['name' => Cosmetic::findOrFail($key)->localizedName(), 'balance' => $this->coins($balance)]));
        } catch (CosmeticRefused $e) {
            Toast::error($e->playerMessage());
        }

        return redirect()->route('wardrobe');
    }

    private function onSale(string $key): ?Cosmetic
    {
        $cosmetic = Cosmetic::find($key);

        return $cosmetic !== null && $cosmetic->isForSale() && $this->visibility->showsCosmetic($cosmetic) ? $cosmetic : null;
    }

    private function withdrawn(): RedirectResponse
    {
        Toast::error(__('shop.buy.withdrawn'));

        return redirect('/shop');
    }

    private function toWardrobe(Cosmetic $cosmetic): RedirectResponse
    {
        $section = in_array($cosmetic->slot, Cosmetic::PLAYER_SLOTS, true) ? $cosmetic->slot : 'team';

        return redirect()->to(route('wardrobe').'#slot-'.$section);
    }

    private function coins(int $amount): string
    {
        return __('shop.arffs', ['count' => number_format($amount, 0, __('common.number.decimal'), __('common.number.thousands'))]);
    }
}
