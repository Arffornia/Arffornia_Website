<?php

namespace App\Payments;

use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\MoneyLedgerEntry;
use App\Models\Payment;
use App\Models\PendingReward;
use App\Models\User;
use App\Paths\PathCatalogue;
use App\Rewards\RewardGrants;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Event;
use Throwable;

/**
 * Stripe Checkout purchases (spec 027 "Payments with Stripe"). One fulfilment function, called by the webhook and by
 * the return page, safe to run several times and at the same time: it reads the Session from Stripe, fulfils only a
 * paid Session, and is idempotent on the Session id under a lock on the payment row. Refunds and disputes take the
 * Arffs back through the ledger (the balance may go negative, which locks the shop, never the game).
 */
class Payments
{
    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly Wallet $wallet,
        private readonly Wardrobe $wardrobe,
        private readonly RewardGrants $grants,
        private readonly PathCatalogue $kits,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('payments.enabled') && (string) config('services.stripe.secret') !== '';
    }

    /** @return array<string, array<string, mixed>> */
    public function products(): array
    {
        return config('payments.products');
    }

    /**
     * The products on sale now: a pack with a cosmetic the game does not draw waits.
     *
     * @return array<string, array<string, mixed>>
     */
    public function productsForSale(): array
    {
        return array_filter($this->products(), fn (array $product) => Cosmetic::areAllDrawnInGame($product['cosmetics'] ?? []));
    }

    /**
     * Checks the rules, writes the `created` payment and opens a Checkout Session. Returns the Stripe page URL.
     *
     * @throws PaymentRefused
     */
    public function startCheckout(User $user, string $productKey, bool $waiver, string $locale): string
    {
        if (! $this->enabled()) {
            throw new PaymentRefused('disabled');
        }
        $product = $this->productsForSale()[$productKey] ?? null;
        if ($product === null) {
            throw new PaymentRefused('unknown_product');
        }
        if (! $waiver) {
            throw new PaymentRefused('waiver_required');
        }
        if ((string) $user->uuid === '') {
            throw new PaymentRefused('no_minecraft_account');
        }

        $payment = DB::transaction(function () use ($user, $productKey, $product) {
            // The per-user lock makes the cap check and the new row one step (spec 027 anti-abuse, cap bypass).
            $buyer = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($this->wardrobe->isShopLocked($buyer)) {
                throw new PaymentRefused('shop_locked');
            }
            if ($product['type'] === 'supporter' && $this->hasSupporterPack($buyer)) {
                throw new PaymentRefused('supporter_owned');
            }
            if ($this->spentThisMonth($buyer) + $product['price_cents'] > (int) config('payments.monthly_cap_cents')) {
                throw new PaymentRefused('monthly_cap');
            }

            return Payment::create([
                'user_id' => $buyer->id,
                'product' => $productKey,
                'amount_cents' => $product['price_cents'],
                'currency' => config('payments.currency'),
                'arffs' => $product['arffs'],
                'status' => Payment::STATUS_CREATED,
                'withdrawal_waiver_at' => now(),
            ]);
        });

        try {
            $session = $this->stripe->createCheckoutSession($this->sessionParams($payment, $product, $locale), "checkout:{$payment->id}");
        } catch (Throwable $e) {
            // A failed call must not hold the monthly cap for the session lifetime.
            $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();
            report($e);

            throw new PaymentRefused('unavailable');
        }
        $payment->forceFill(['stripe_checkout_session_id' => $session['id']])->save();
        if (empty($session['url'])) {
            $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();

            throw new PaymentRefused('unavailable');
        }

        return (string) $session['url'];
    }

    /** Sum the cap counts: paid and disputed payments of the calendar month, and sessions still open. */
    public function spentThisMonth(User $user): int
    {
        $monthStart = CarbonImmutable::now((string) config('payments.cap_timezone'))->startOfMonth()->utc();
        $openSince = now()->subMinutes((int) config('payments.session_minutes') + 5);

        return (int) Payment::where('user_id', $user->id)
            ->where('created_at', '>=', $monthStart)
            ->where(fn ($q) => $q->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_DISPUTED, Payment::STATUS_REVIEW])
                ->orWhere(fn ($q) => $q->where('status', Payment::STATUS_CREATED)->where('created_at', '>=', $openSince)))
            ->sum('amount_cents');
    }

    /**
     * Fulfils the payment of a Checkout Session if Stripe says it is paid. Safe to call from the webhook and the return
     * page at once. `$forUser` restricts it to the buyer (return page).
     */
    public function fulfil(string $sessionId, ?User $forUser = null): ?Payment
    {
        $payment = Payment::where('stripe_checkout_session_id', $sessionId)->first();
        if ($payment === null || ($forUser !== null && $payment->user_id !== $forUser->id)) {
            return null;
        }
        if ($payment->fulfilled_at !== null || $payment->status === Payment::STATUS_REVIEW) {
            return $payment;
        }

        $session = $this->stripe->retrieveCheckoutSession($sessionId);
        if (($session['payment_status'] ?? 'unpaid') === 'unpaid') {
            return $payment;
        }
        if ((int) ($session['amount_total'] ?? -1) !== $payment->amount_cents
            || strtolower((string) ($session['currency'] ?? '')) !== $payment->currency
            || (string) ($session['metadata']['payment_id'] ?? '') !== (string) $payment->id) {
            // Paid but not deliverable as is (another currency or a Price that differs from config): kept for an admin.
            $held = Payment::whereKey($payment->id)->whereNull('fulfilled_at')->where('status', '!=', Payment::STATUS_REVIEW)
                ->update(['status' => Payment::STATUS_REVIEW, 'stripe_payment_intent_id' => $session['payment_intent'] ?? null, 'updated_at' => now()]);
            if ($held > 0) {
                Log::critical('Stripe session does not match its payment; nothing was delivered', ['payment' => $payment->id, 'session' => $sessionId]);
            }

            return $payment->fresh() ?? $payment;
        }

        return DB::transaction(function () use ($payment, $session) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->fulfilled_at !== null) {
                return $locked;
            }
            if ($locked->user === null) {
                // Paid after the buyer's account was deleted: nobody to deliver to, so an admin refunds it.
                $locked->forceFill(['status' => Payment::STATUS_REVIEW, 'stripe_payment_intent_id' => $session['payment_intent'] ?? null])->save();
                Log::critical('Stripe payment of a deleted account; nothing was delivered', ['payment' => $locked->id]);

                return $locked;
            }
            $product = $this->products()[$locked->product];
            $reward = $this->grants->queue(
                $locked->user,
                $this->contents($product),
                $product['type'] === 'supporter' ? PendingReward::SOURCE_SUPPORTER : PendingReward::SOURCE_PURCHASE,
                "payment:{$locked->id}",
                ['en' => __('payments.products.'.$locked->product, [], 'en'), 'fr' => __('payments.products.'.$locked->product, [], 'fr')],
            );
            $locked->forceFill([
                'status' => $locked->status === Payment::STATUS_CREATED || $locked->status === Payment::STATUS_EXPIRED ? Payment::STATUS_PAID : $locked->status,
                'stripe_payment_intent_id' => $session['payment_intent'] ?? null,
                'tos_accepted' => ($session['consent']['terms_of_service'] ?? null) === 'accepted',
                'pending_reward_id' => $reward->id,
                'fulfilled_at' => now(),
            ])->save();

            return $locked;
        });
    }

    /** Verified webhook event; each event id is handled once. */
    public function handle(Event $event): void
    {
        if (DB::table('stripe_events')->where('id', $event->id)->exists()) {
            return;
        }

        try {
            $this->dispatch($event);
        } catch (ForeignEvent) {
            // Recorded and ignored: retrying would never find a payment.
        }

        DB::table('stripe_events')->insertOrIgnore(['id' => $event->id, 'type' => $event->type, 'processed_at' => now()]);
    }

    private function dispatch(Event $event): void
    {
        $object = $event->data->object->toArray();
        match ($event->type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->fulfil((string) $object['id']),
            'checkout.session.async_payment_failed' => $this->closeSession((string) $object['id'], Payment::STATUS_FAILED),
            'checkout.session.expired' => $this->closeSession((string) $object['id'], Payment::STATUS_EXPIRED),
            'charge.refunded' => $this->refunded($object),
            'charge.dispute.created' => $this->disputed($object),
            'charge.dispute.closed' => $this->disputeClosed($object),
            default => null,
        };
    }

    /** Admin refund through the Refunds API; the `charge.refunded` webhook applies it, wherever the refund was made. */
    public function refund(Payment $payment): string
    {
        // A payment held for review was never delivered: refunding it is how an admin settles it.
        if ($payment->stripe_payment_intent_id === null || ($payment->fulfilled_at === null && $payment->status !== Payment::STATUS_REVIEW)) {
            throw new PaymentRefused('not_refundable');
        }

        return $this->stripe->refund($payment->stripe_payment_intent_id, "refund:{$payment->id}");
    }

    public function hasSupporterPack(User $user): bool
    {
        return Payment::where('user_id', $user->id)
            ->where('product', 'supporter')
            ->where(fn ($q) => $q->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_DISPUTED, Payment::STATUS_REVIEW])
                ->orWhere(fn ($q) => $q->where('status', Payment::STATUS_CREATED)->where('created_at', '>=', now()->subMinutes((int) config('payments.session_minutes') + 5))))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function sessionParams(Payment $payment, array $product, string $locale): array
    {
        $lineItem = $product['stripe_price']
            ? ['price' => $product['stripe_price'], 'quantity' => 1]
            : ['quantity' => 1, 'price_data' => array_filter([
                'currency' => $payment->currency,
                'unit_amount' => $payment->amount_cents,
                'tax_behavior' => 'inclusive',
                'product_data' => array_filter([
                    'name' => __('payments.products.'.$payment->product, [], $locale),
                    'tax_code' => config('payments.tax_code') ?: null,
                ]),
            ])];

        return [
            'mode' => 'payment',
            'line_items' => [$lineItem],
            'client_reference_id' => (string) $payment->user_id,
            'metadata' => ['payment_id' => (string) $payment->id],
            'payment_intent_data' => ['metadata' => ['payment_id' => (string) $payment->id]],
            'success_url' => route('shop.checkout.return').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('shop.arffs'),
            'consent_collection' => ['terms_of_service' => 'required'],
            'locale' => $locale === 'fr' ? 'fr' : 'en',
            // Prices are fixed in euros (spec 027); a converted amount would not match the payment row.
            'adaptive_pricing' => ['enabled' => false],
            'expires_at' => now()->addMinutes((int) config('payments.session_minutes'))->getTimestamp(),
        ];
    }

    /**
     * @param  array<string, mixed>  $product
     * @return list<array<string, mixed>>
     */
    private function contents(array $product): array
    {
        $contents = [['type' => 'currency', 'amount' => (int) $product['arffs']]];
        foreach ($product['cosmetics'] ?? [] as $key) {
            $contents[] = ['type' => 'cosmetic', 'key' => $key];
        }
        if (isset($product['kit'])) {
            $contents = [...$contents, ...$this->kits->kit($product['kit'])['contents']];
        }

        return $contents;
    }

    private function closeSession(string $sessionId, string $status): void
    {
        Payment::where('stripe_checkout_session_id', $sessionId)->where('status', Payment::STATUS_CREATED)->whereNull('fulfilled_at')
            ->update(['status' => $status, 'updated_at' => now()]);
    }

    /**
     * The fulfilled payment of a PaymentIntent. Events are not ordered: a refund or dispute can come before the
     * fulfilment stored the intent, so the event is left unprocessed and Stripe sends it again later.
     *
     * @throws EventNotReady
     */
    private function readyPayment(?string $intent): Payment
    {
        $payment = $intent === null ? null : Payment::where('stripe_payment_intent_id', $intent)->first();
        if ($payment === null && $intent !== null) {
            // Not stored yet, or not ours: the PaymentIntent carries our payment id when we created it.
            $ours = $this->stripe->paymentIdOfIntent($intent);
            if ($ours === null || ! Payment::whereKey($ours)->exists()) {
                throw new ForeignEvent("PaymentIntent {$intent} is not an Arffornia payment.");
            }
        }
        if ($intent === null) {
            throw new ForeignEvent('Charge without a PaymentIntent.');
        }
        if ($payment?->status === Payment::STATUS_REVIEW) {
            return $payment;
        }
        if ($payment === null || $payment->fulfilled_at === null) {
            throw new EventNotReady("No fulfilled payment for {$intent}.");
        }

        return $payment;
    }

    /** @param array<string, mixed> $charge */
    private function refunded(array $charge): void
    {
        $payment = $this->readyPayment($charge['payment_intent'] ?? null);

        DB::transaction(function () use ($payment, $charge) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $refunded = min((int) ($charge['amount_refunded'] ?? 0), $locked->amount_cents);
            if ($refunded <= $locked->amount_refunded_cents) {
                return;
            }
            $full = $refunded >= $locked->amount_cents;
            if ($locked->status === Payment::STATUS_REVIEW) {
                // Nothing was delivered, so nothing is taken back; a full refund settles the review.
                $locked->forceFill(['amount_refunded_cents' => $refunded, 'refunded_at' => now(),
                    'status' => $full ? Payment::STATUS_REFUNDED : Payment::STATUS_REVIEW])->save();

                return;
            }
            $locked->forceFill([
                'amount_refunded_cents' => $refunded,
                'status' => $full && $locked->status !== Payment::STATUS_DISPUTED ? Payment::STATUS_REFUNDED : $locked->status,
                'refunded_at' => now(),
            ])->save();

            // During a dispute the whole pack is already held back: a refund only records its amount.
            $this->holdBack($locked, intdiv($locked->arffs * $refunded, $locked->amount_cents), Wallet::REASON_REFUND, "refund:{$locked->id}:{$refunded}", onlyMore: true);
            if ($full) {
                $this->revokeCosmetics($locked, 'refund');
            }
        });
    }

    /** @param array<string, mixed> $dispute */
    private function disputed(array $dispute): void
    {
        $payment = $this->readyPayment($dispute['payment_intent'] ?? null);

        DB::transaction(function () use ($payment, $dispute) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            // Events are not ordered: a `created` that arrives after the close, or carries a closed status, changes nothing.
            if ($locked->status === Payment::STATUS_REVIEW) {
                $locked->forceFill(['disputed_at' => now()])->save();

                return;
            }
            $closed = in_array($dispute['status'] ?? null, ['won', 'lost', 'warning_closed'], true);
            if ($closed || ($locked->closed_dispute_id !== null && $locked->closed_dispute_id === ($dispute['id'] ?? null))) {
                return;
            }
            $locked->forceFill(['status' => Payment::STATUS_DISPUTED, 'disputed_at' => now()])->save();
            $this->holdBack($locked, $locked->arffs, Wallet::REASON_CHARGEBACK, "chargeback:{$locked->id}:".($dispute['id'] ?? ''));
            $this->revokeCosmetics($locked, 'chargeback');
            User::whereKey($locked->user_id)->update(['shop_locked_at' => now()]);
        });
    }

    /**
     * A dispute won, or an inquiry closed with a warning (no money moved), gives back what it took and unlocks the
     * shop. A lost one keeps the Arffs taken back and the shop locked until an admin unlocks it (terms of sale).
     *
     * @param  array<string, mixed>  $dispute
     */
    private function disputeClosed(array $dispute): void
    {
        if (! in_array($dispute['status'] ?? null, ['won', 'warning_closed'], true)) {
            return;
        }
        $payment = $this->readyPayment($dispute['payment_intent'] ?? null);

        DB::transaction(function () use ($payment, $dispute) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['closed_dispute_id' => $dispute['id'] ?? null])->save();
            if ($locked->status !== Payment::STATUS_DISPUTED) {
                return;
            }
            $refundShare = intdiv($locked->arffs * $locked->amount_refunded_cents, $locked->amount_cents);
            $locked->forceFill(['status' => $locked->amount_refunded_cents >= $locked->amount_cents ? Payment::STATUS_REFUNDED : Payment::STATUS_PAID])->save();
            $this->holdBack($locked, $refundShare, Wallet::REASON_CHARGEBACK_REVERSED, "chargeback_reversed:{$locked->id}:".($dispute['id'] ?? ''));
            if ($locked->amount_refunded_cents < $locked->amount_cents) {
                $this->restoreCosmetics($locked);
            }
            $stillDisputed = Payment::where('user_id', $locked->user_id)->where('status', Payment::STATUS_DISPUTED)->exists();
            if (! $stillDisputed) {
                User::whereKey($locked->user_id)->update(['shop_locked_at' => null]);
            }
        });
    }

    /**
     * Moves the Arffs held back for a payment to `$target` (0 to the pack's Arffs): a debit when more must be taken,
     * a credit when a won dispute gives some back. Each payment's refund, chargeback and reversal rows share its ref,
     * so a refund followed by a dispute never takes the same Arffs twice.
     */
    private function holdBack(Payment $payment, int $target, string $reason, string $key, bool $onlyMore = false): void
    {
        if ($payment->user_id === null) {
            return;
        }
        $heldBack = -(int) MoneyLedgerEntry::where('user_id', $payment->user_id)
            ->where('ref', $payment->ledgerRef())
            ->whereIn('reason', [Wallet::REASON_REFUND, Wallet::REASON_CHARGEBACK, Wallet::REASON_CHARGEBACK_REVERSED])
            ->sum('delta');
        $user = User::findOrFail($payment->user_id);
        $delta = $target - $heldBack;
        if ($onlyMore && $delta < 0) {
            return;
        }

        if ($delta > 0) {
            $this->wallet->debit($user, $delta, $reason, $key, $payment->ledgerRef());
        } elseif ($delta < 0) {
            $this->wallet->credit($user, -$delta, $reason, $key, $payment->ledgerRef());
        }
    }

    private function revokeCosmetics(Payment $payment, string $reason): void
    {
        if ($payment->pending_reward_id === null || $payment->user_id === null) {
            return;
        }
        $user = User::findOrFail($payment->user_id);
        foreach ($this->products()[$payment->product]['cosmetics'] ?? [] as $key) {
            $this->wardrobe->revokeFrom($user, $key, "pending_reward:{$payment->pending_reward_id}", $reason);
        }
    }

    private function restoreCosmetics(Payment $payment): void
    {
        if ($payment->user_id === null) {
            return;
        }
        $user = User::findOrFail($payment->user_id);
        foreach ($this->products()[$payment->product]['cosmetics'] ?? [] as $key) {
            $this->wardrobe->grant($user, $key, PendingReward::SOURCE_SUPPORTER, "pending_reward:{$payment->pending_reward_id}");
        }
    }
}
