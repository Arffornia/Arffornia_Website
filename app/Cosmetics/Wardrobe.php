<?php

namespace App\Cosmetics;

use App\Economy\InsufficientArffs;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\PendingReward;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Cosmetic ownership and loadout (spec 027). `cosmetic_entitlements` is the source of truth; grants come through the
 * reward ledger (`cosmetic` entries) or an Arff purchase, both under a lock on the player's row.
 */
class Wardrobe
{
    public const UNDO_WINDOW_HOURS = 24;

    private const REVOKED_BY_UNDO = 'undo';

    public function __construct(private readonly Wallet $wallet) {}

    /**
     * Gives a cosmetic; a revoked one is given back. Owning it already changes nothing, except that a purchase still
     * open to undo is refunded and becomes the earned item, so the player never pays for what they earned.
     */
    public function grant(User $user, string $key, string $source, ?string $sourceRef = null): CosmeticEntitlement
    {
        return DB::transaction(function () use ($user, $key, $source, $sourceRef) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $owned = $this->entitlement($user, $key);
            if ($owned !== null && $owned->revoked_at === null) {
                if ($this->isUndoable($owned)) {
                    $this->refundPurchase($locked, $owned);
                    $owned->forceFill(['source' => $source, 'source_ref' => $sourceRef, 'price_paid' => null])->save();
                } elseif ($owned->source === PendingReward::SOURCE_SUPPORTER && $source !== PendingReward::SOURCE_SUPPORTER) {
                    // Earned for free too: a refund of the paid pack must not take it.
                    $owned->forceFill(['source' => $source, 'source_ref' => $sourceRef])->save();
                }

                return $owned;
            }

            return $this->write($owned, $user, $key, ['source' => $source, 'source_ref' => $sourceRef, 'price_paid' => null]);
        });
    }

    /** Takes a cosmetic back (refund, dispute, admin) and unequips it. The row stays as history. */
    public function revoke(User $user, string $key, string $reason): bool
    {
        return DB::transaction(function () use ($user, $key, $reason) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $owned = $this->entitlement($user, $key);
            if ($owned === null || $owned->revoked_at !== null) {
                return false;
            }
            $owned->forceFill(['revoked_at' => now(), 'revoke_reason' => $reason])->save();
            DB::table('cosmetic_loadouts')->where('user_id', $user->id)->where('cosmetic_key', $key)->delete();

            return true;
        });
    }

    /** Takes back only the copy a given grant gave (a paid supporter item), not one earned another way. */
    public function revokeFrom(User $user, string $key, string $sourceRef, string $reason): bool
    {
        $owned = $this->entitlement($user, $key);
        if ($owned === null || $owned->source_ref !== $sourceRef) {
            return false;
        }

        return $this->revoke($user, $key, $reason);
    }

    /**
     * Buys a cosmetic with Arffs: the debit, the entitlement and the ledger row in one transaction. Refused when the
     * shop is locked (negative balance), the cosmetic is not for sale or already owned, or the balance is too low.
     * With the offer the player confirmed, repeating the order returns the same purchase, and an order that no longer
     * matches (older purchase, other price) is refused.
     */
    public function buy(User $user, string $key, ?PurchaseOffer $offer = null): CosmeticEntitlement
    {
        return DB::transaction(function () use ($user, $key, $offer) {
            $buyer = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $owned = $this->entitlement($buyer, $key);
            $isOwned = $owned !== null && $owned->revoked_at === null;
            if ($offer !== null && $isOwned && $owned->source === CosmeticEntitlement::SOURCE_SHOP && $owned->purchase_count === $offer->purchase) {
                return $owned;
            }
            if ($this->isShopLocked($buyer)) {
                throw new CosmeticRefused('shop_locked', 403);
            }
            $cosmetic = Cosmetic::find($key);
            if ($cosmetic === null || ! $cosmetic->isForSale()) {
                throw new CosmeticRefused('not_for_sale', 404);
            }
            if ($isOwned) {
                throw new CosmeticRefused('already_owned');
            }

            $purchase = $this->nextPurchase($buyer, $key);
            if ($offer !== null && $offer->purchase !== $purchase) {
                throw new CosmeticRefused('offer_used');
            }
            if ($offer !== null && $offer->price !== (int) $cosmetic->price) {
                throw new CosmeticRefused('price_changed');
            }
            try {
                $debit = $this->wallet->debit($buyer, (int) $cosmetic->price, Wallet::REASON_COSMETIC_BUY, "cosmetic_buy:{$buyer->id}:{$key}:{$purchase}", $key);
            } catch (InsufficientArffs) {
                throw new CosmeticRefused('insufficient');
            }
            if ($debit->replayed) {
                throw new LogicException("Purchase {$purchase} of {$key} was already charged.");
            }

            return $this->write($owned, $buyer, $key, [
                'source' => CosmeticEntitlement::SOURCE_SHOP,
                'source_ref' => null,
                'price_paid' => (int) $cosmetic->price,
                'purchase_count' => $purchase,
            ]);
        });
    }

    /** What buying this cosmetic now would cost the player, to confirm and send back to `buy`. */
    public function offer(User $user, Cosmetic $cosmetic): PurchaseOffer
    {
        return new PurchaseOffer((int) $cosmetic->price, $this->nextPurchase($user, $cosmetic->key));
    }

    /**
     * Spec 027 Refunds: within 24 hours of an Arff purchase, never equipped, once per item. The Arffs paid come back.
     * With the purchase the player confirmed, repeating the request answers the balance and changes nothing.
     */
    public function undo(User $user, string $key, ?int $purchase = null): int
    {
        return DB::transaction(function () use ($user, $key, $purchase) {
            $buyer = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $owned = $this->entitlement($buyer, $key);
            if ($purchase !== null && $owned !== null && $owned->purchase_count !== $purchase) {
                throw new CosmeticRefused('not_undoable');
            }
            if ($purchase !== null && $owned?->revoked_at !== null && $owned->revoke_reason === self::REVOKED_BY_UNDO) {
                return $this->wallet->balance($buyer);
            }
            if ($owned === null || $owned->revoked_at !== null || $owned->source !== CosmeticEntitlement::SOURCE_SHOP || $owned->price_paid === null) {
                throw new CosmeticRefused('not_undoable', 404);
            }
            if (! $this->isUndoable($owned)) {
                throw new CosmeticRefused('not_undoable');
            }

            $this->refundPurchase($buyer, $owned);
            $owned->forceFill(['revoked_at' => now(), 'revoke_reason' => self::REVOKED_BY_UNDO])->save();

            return $this->wallet->balance($buyer);
        });
    }

    /**
     * Equips a cosmetic the player owns in its slot, or clears the slot with a null key.
     *
     * @return array<string, string> the loadout after the change
     */
    public function equip(User $user, string $slot, ?string $key): array
    {
        if (! in_array($slot, Cosmetic::PLAYER_SLOTS, true)) {
            throw new CosmeticRefused('unknown_slot', 422);
        }

        DB::transaction(function () use ($user, $slot, $key) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($key === null) {
                DB::table('cosmetic_loadouts')->where('user_id', $user->id)->where('slot', $slot)->delete();

                return;
            }

            $owned = $this->entitlement($user, $key);
            if ($owned === null || $owned->revoked_at !== null) {
                throw new CosmeticRefused('not_owned', 403);
            }
            if (Cosmetic::whereKey($key)->value('slot') !== $slot) {
                throw new CosmeticRefused('wrong_slot', 422);
            }

            DB::table('cosmetic_loadouts')->upsert(
                [['user_id' => $user->id, 'slot' => $slot, 'cosmetic_key' => $key, 'updated_at' => now()]],
                ['user_id', 'slot'],
                ['cosmetic_key', 'updated_at'],
            );
            if ($owned->first_equipped_at === null) {
                $owned->forceFill(['first_equipped_at' => now()])->save();
            }
        });

        return $this->loadout($user);
    }

    /** @return array<string, string> slot => key */
    public function loadout(User $user): array
    {
        return DB::table('cosmetic_loadouts')->where('user_id', $user->id)->orderBy('slot')->pluck('cosmetic_key', 'slot')->all();
    }

    /** @return Collection<int, CosmeticEntitlement> */
    public function owned(User $user): Collection
    {
        return CosmeticEntitlement::where('user_id', $user->id)->whereNull('revoked_at')->orderBy('granted_at')->orderBy('id')->get();
    }

    /** Spec 027: a negative balance (after a refund or dispute) or an open dispute locks the shop, never the game. */
    public function isShopLocked(User $user): bool
    {
        return (int) $user->money < 0 || $user->getAttribute('shop_locked_at') !== null;
    }

    /** Spec 027 Refunds: whether the purchase can still be undone. Wearing the cosmetic once ends it. */
    public function isUndoable(CosmeticEntitlement $owned): bool
    {
        return $owned->revoked_at === null
            && $owned->source === CosmeticEntitlement::SOURCE_SHOP
            && $owned->price_paid !== null
            && $owned->undone_at === null
            && $owned->first_equipped_at === null
            && $owned->granted_at->gte(now()->subHours(self::UNDO_WINDOW_HOURS));
    }

    /** The last moment the purchase can be undone, or null when it no longer can. */
    public function undoableUntil(CosmeticEntitlement $owned): ?Carbon
    {
        return $this->isUndoable($owned) ? $owned->granted_at->copy()->addHours(self::UNDO_WINDOW_HOURS) : null;
    }

    /** Gives the Arffs of the current purchase back and uses up its undo. */
    private function refundPurchase(User $buyer, CosmeticEntitlement $owned): void
    {
        $credit = $this->wallet->credit($buyer, (int) $owned->price_paid, Wallet::REASON_COSMETIC_UNDO,
            "cosmetic_undo:{$buyer->id}:{$owned->cosmetic_key}:{$owned->purchase_count}", $owned->cosmetic_key);
        if ($credit->replayed) {
            throw new LogicException("Purchase {$owned->purchase_count} of {$owned->cosmetic_key} was already refunded.");
        }
        $owned->forceFill(['undone_at' => now()])->save();
    }

    /** The player's row for this cosmetic, revoked or not. */
    public function entitlement(User $user, string $key): ?CosmeticEntitlement
    {
        return CosmeticEntitlement::where('user_id', $user->id)->where('cosmetic_key', $key)->first();
    }

    /** Counted in the ledger, not on the entitlement: `players:reset` erases entitlements, and a number must never come back. */
    private function nextPurchase(User $user, string $key): int
    {
        return $this->wallet->countEntries($user, Wallet::REASON_COSMETIC_BUY, $key) + 1;
    }

    /** @param array<string, mixed> $attributes */
    private function write(?CosmeticEntitlement $owned, User $user, string $key, array $attributes): CosmeticEntitlement
    {
        $entitlement = $owned ?? new CosmeticEntitlement(['user_id' => $user->id, 'cosmetic_key' => $key]);
        $entitlement->forceFill($attributes + [
            'granted_at' => now(),
            'revoked_at' => null,
            'revoke_reason' => null,
            'first_equipped_at' => null,
        ])->save();

        return $entitlement;
    }
}
