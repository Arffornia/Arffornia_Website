<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\User;
use App\Payments\EventNotReady;
use App\Payments\PaymentRefused;
use App\Payments\Payments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/** Stripe webhook, purchase history and admin refunds (spec 027). */
class PaymentApiController extends Controller
{
    public function __construct(private readonly Payments $payments) {}

    /**
     * No auth and no CSRF: the raw body is checked against the `Stripe-Signature` header and the endpoint secret
     * (timestamps older than 5 minutes are refused by the SDK). Duplicates are dropped by event id.
     */
    public function webhook(Request $request): JsonResponse
    {
        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '') {
            return response()->json(['message' => __('api.not_found')], Response::HTTP_NOT_FOUND);
        }

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response()->json(['message' => __('api.payments.bad_signature')], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->payments->handle($event);
        } catch (EventNotReady $e) {
            Log::info('Stripe event not ready, Stripe will retry', ['event' => $event->id, 'type' => $event->type, 'reason' => $e->getMessage()]);

            return response()->json(['received' => false], Response::HTTP_CONFLICT);
        }

        return response()->json(['received' => true]);
    }

    /** The owner's real-money purchases (Minecraft Usage Guidelines: a purchase history for anyone who paid). */
    public function purchases(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'purchases' => Payment::where('user_id', $user->id)
                ->whereNotIn('status', [Payment::STATUS_CREATED, Payment::STATUS_EXPIRED])
                ->latest('id')->get()
                ->map(fn (Payment $p) => [
                    'id' => $p->id,
                    'product' => $p->product,
                    'amount_cents' => $p->amount_cents,
                    'currency' => $p->currency,
                    'arffs' => $p->arffs,
                    'status' => $p->status,
                    'amount_refunded_cents' => $p->amount_refunded_cents,
                    'created_at' => $p->created_at->toIso8601String(),
                    'fulfilled_at' => $p->fulfilled_at?->toIso8601String(),
                    'refunded_at' => $p->refunded_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    /** Admin (signed in): refund through Stripe; the `charge.refunded` webhook takes the Arffs back. */
    public function refund(Request $request, Payment $payment): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof User) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        try {
            $refundId = $this->payments->refund($payment);
        } catch (PaymentRefused) {
            return response()->json(['message' => __('api.payments.not_refundable')], Response::HTTP_CONFLICT);
        } catch (ApiErrorException $e) {
            Log::warning('Stripe refused a refund', ['payment' => $payment->id, 'admin' => $admin->id, 'stripe_code' => $e->getStripeCode()]);

            return response()->json(['message' => __('api.payments.not_refundable')], Response::HTTP_BAD_GATEWAY);
        }
        Log::info('Admin refund requested', ['payment' => $payment->id, 'admin' => $admin->id, 'refund' => $refundId]);

        return response()->json(['refund' => $refundId], Response::HTTP_ACCEPTED);
    }
}
