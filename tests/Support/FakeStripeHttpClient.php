<?php

namespace Tests\Support;

use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

/** Stands in for Stripe's API at the SDK's HTTP client: records each call and answers from canned objects. */
final class FakeStripeHttpClient implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}> */
    public array $requests = [];

    /** @var array<string, array<string, mixed>> Checkout Sessions by id, as GET returns them */
    public array $sessions = [];

    /** When set, creating a Checkout Session fails as a Stripe outage would. */
    public bool $failSessions = false;

    private int $next = 0;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];
        $path = (string) parse_url($absUrl, PHP_URL_PATH);

        if ($method === 'post' && $path === '/v1/checkout/sessions' && $this->failSessions) {
            return $this->answer(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']], 500);
        }
        if ($method === 'post' && $path === '/v1/checkout/sessions') {
            $id = 'cs_test_'.(++$this->next);
            $this->sessions[$id] = ['id' => $id, 'object' => 'checkout.session', 'payment_status' => 'unpaid', 'status' => 'open',
                'amount_total' => $params['line_items'][0]['price_data']['unit_amount'] ?? 0, 'currency' => 'eur',
                'metadata' => $params['metadata'], 'payment_intent' => null, 'url' => "https://checkout.stripe.com/c/pay/{$id}"];

            return $this->answer($this->sessions[$id]);
        }
        if ($method === 'get' && preg_match('#^/v1/checkout/sessions/(cs_[A-Za-z0-9_]+)$#', $path, $m)) {
            return isset($this->sessions[$m[1]])
                ? $this->answer($this->sessions[$m[1]])
                : $this->answer(['error' => ['type' => 'invalid_request_error', 'message' => 'No such session']], 404);
        }
        if ($method === 'get' && preg_match('#^/v1/payment_intents/(pi_[A-Za-z0-9_]+)$#', $path, $m)) {
            foreach ($this->sessions as $session) {
                if ($session['payment_intent'] === $m[1]) {
                    return $this->answer(['id' => $m[1], 'object' => 'payment_intent', 'metadata' => $session['metadata']]);
                }
            }

            return $this->answer(['id' => $m[1], 'object' => 'payment_intent', 'metadata' => []]);
        }
        if ($method === 'post' && $path === '/v1/refunds') {
            return $this->answer(['id' => 're_test_'.(++$this->next), 'object' => 'refund', 'payment_intent' => $params['payment_intent']]);
        }

        return $this->answer(['error' => ['type' => 'invalid_request_error', 'message' => "Unexpected {$method} {$path}"]], 400);
    }

    /** Marks a session paid, as Stripe would after the buyer pays. */
    public function pay(string $sessionId, string $paymentIntent = 'pi_test_1'): void
    {
        $this->sessions[$sessionId] = array_merge($this->sessions[$sessionId], [
            'payment_status' => 'paid', 'status' => 'complete', 'payment_intent' => $paymentIntent,
            'consent' => ['terms_of_service' => 'accepted'],
        ]);
    }

    /** @return list<string> the Idempotency-Key header of every POST */
    public function idempotencyKeys(): array
    {
        $keys = [];
        foreach ($this->requests as $request) {
            foreach ($request['headers'] as $header) {
                if (stripos($header, 'Idempotency-Key:') === 0) {
                    $keys[] = trim(substr($header, strlen('Idempotency-Key:')));
                }
            }
        }

        return $keys;
    }

    /** @param array<string, mixed> $body */
    private function answer(array $body, int $status = 200): array
    {
        return [json_encode($body), $status, new CaseInsensitiveArray(['request-id' => 'req_test'])];
    }
}
