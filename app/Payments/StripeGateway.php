<?php

namespace App\Payments;

use RuntimeException;
use Stripe\StripeClient;

/**
 * The few Stripe API calls the website makes, through the official SDK. Every POST carries an idempotency key, so a
 * retry replays Stripe's first answer.
 */
class StripeGateway
{
    private ?StripeClient $client = null;

    /**
     * @param  array<string, mixed>  $params
     * @return array{id: string, url: string|null}
     */
    public function createCheckoutSession(array $params, string $idempotencyKey): array
    {
        $session = $this->client()->checkout->sessions->create($params, ['idempotency_key' => $idempotencyKey]);

        return ['id' => $session->id, 'url' => $session->url];
    }

    /** @return array<string, mixed> the Session as Stripe holds it now */
    public function retrieveCheckoutSession(string $id): array
    {
        return $this->client()->checkout->sessions->retrieve($id)->toArray();
    }

    /** The `payment_id` metadata the website put on a PaymentIntent, or null for a charge it did not create. */
    public function paymentIdOfIntent(string $paymentIntentId): ?string
    {
        $id = $this->client()->paymentIntents->retrieve($paymentIntentId)->metadata['payment_id'] ?? null;

        return $id === null ? null : (string) $id;
    }

    public function refund(string $paymentIntentId, string $idempotencyKey): string
    {
        return $this->client()->refunds->create(['payment_intent' => $paymentIntentId], ['idempotency_key' => $idempotencyKey])->id;
    }

    private function client(): StripeClient
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new RuntimeException('STRIPE_SECRET is not set.');
        }

        return $this->client ??= new StripeClient(['api_key' => $secret, 'max_network_retries' => 2]);
    }
}
