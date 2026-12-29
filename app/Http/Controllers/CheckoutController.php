<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\User;
use App\Payments\PaymentRefused;
use App\Payments\Payments;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\View\View;

/** Arff packs and the supporter pack, bought through Stripe Checkout (spec 027). Prices are public. */
class CheckoutController extends Controller
{
    public function __construct(private readonly Payments $payments) {}

    public function packs(Request $request): View
    {
        abort_unless($this->payments->enabled(), 404);

        $user = $request->user();

        return view('pages.shop_arffs', [
            'products' => $this->payments->productsForSale(),
            'capCents' => (int) config('payments.monthly_cap_cents'),
            'purchases' => $user instanceof User
                ? Payment::where('user_id', $user->id)->whereNotIn('status', [Payment::STATUS_CREATED, Payment::STATUS_EXPIRED])->latest('id')->get()
                : collect(),
        ]);
    }

    public function start(Request $request, string $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $url = $this->payments->startCheckout($user, $product, $request->boolean('waiver'), App::getLocale());
        } catch (PaymentRefused $e) {
            Toast::error($this->refusal($e->reason));

            return $this->backToShop();
        }

        return redirect()->away($url);
    }

    /** Stripe's success page: runs the same fulfilment as the webhook, so the Arffs show at once. */
    public function return(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $sessionId = (string) $request->query('session_id', '');
        $payment = preg_match('/^cs_[A-Za-z0-9_]{1,250}$/', $sessionId) ? $this->payments->fulfil($sessionId, $user) : null;

        if ($payment?->fulfilled_at !== null) {
            Toast::reward(__('payments.toast.paid', ['arffs' => number_format($payment->arffs)]));
        } else {
            Toast::info(__('payments.toast.pending'));
        }

        return $this->backToShop();
    }

    /** The packs page does not exist while payments are off, and a payment can still come back then. */
    private function backToShop(): RedirectResponse
    {
        return $this->payments->enabled() ? redirect()->route('shop.arffs') : redirect('/shop');
    }

    private function refusal(string $reason): string
    {
        return match ($reason) {
            'disabled' => __('payments.refused.disabled'),
            'unknown_product' => __('payments.refused.unknown_product'),
            'waiver_required' => __('payments.refused.waiver_required'),
            'no_minecraft_account' => __('payments.refused.no_minecraft_account'),
            'shop_locked' => __('payments.refused.shop_locked'),
            'supporter_owned' => __('payments.refused.supporter_owned'),
            'unavailable' => __('payments.refused.unavailable'),
            default => __('payments.refused.monthly_cap'),
        };
    }
}
