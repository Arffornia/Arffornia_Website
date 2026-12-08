<?php

namespace App\Http\Controllers;

use App\Economy\InsufficientArffs;
use App\Economy\PlayerAccess;
use App\Economy\Wallet;
use App\Models\MoneyLedgerEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/** Arffs balance and ledger (spec 027): read by the game server and the owner, earned through the game server only. */
class WalletController extends Controller
{
    public const UUID_PATTERN = '[0-9a-f]{32}';

    private const KEY_RULES = ['required', 'string', 'regex:/^[A-Za-z0-9_:.-]{8,100}$/'];

    public function __construct(private readonly Wallet $wallet) {}

    public function show(Request $request, string $playerUuid): JsonResponse
    {
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        if (! PlayerAccess::canRead($request->user(), $player)) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        return response()->json([
            'balance' => $this->wallet->balance($player),
            'entries' => $this->wallet->history($player, (int) config('economy.history_size'))
                ->map(fn (MoneyLedgerEntry $e) => [
                    'id' => $e->id,
                    'delta' => $e->delta,
                    'reason' => $e->reason,
                    'created_at' => $e->created_at->toIso8601String(),
                ])->values(),
        ]);
    }

    /**
     * Game server only. `login` once a day, `market` with the number of items delivered (capped per day). The
     * amount comes from config; a repeated `idempotency_key` is answered with the first result.
     */
    public function earn(Request $request, string $playerUuid): JsonResponse
    {
        // Spec 027 anti-abuse: earn calls come from the game server only, not from admins.
        if (! PlayerAccess::isGameServer($request->user())) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $data = $request->validate([
            'source' => ['required', 'string', Rule::in(['login', 'market'])],
            'count' => ['required_if:source,market', 'integer', 'min:1', 'max:'.(int) config('economy.earn.market.max_items_per_call')],
            'idempotency_key' => self::KEY_RULES,
        ]);

        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }

        if ($data['source'] === 'login') {
            $day = CarbonImmutable::now((string) config('rewards.streak.timezone'))->format('Y-m-d');
            $result = $this->wallet->credit($player, (int) config('economy.earn.login'), Wallet::REASON_LOGIN, "login:{$player->uuid}:{$day}");
        } else {
            $arffs = intdiv((int) $data['count'], (int) config('economy.earn.market.items_per_arff'));
            $key = "market:{$player->uuid}:{$data['idempotency_key']}";
            $result = $arffs > 0
                ? $this->wallet->creditCapped($player, $arffs, Wallet::REASON_MARKET, $key, (int) config('economy.earn.market.daily_cap'))
                : null;
        }

        return response()->json([
            'granted' => $result === null ? 0 : $result->entry->delta,
            'replayed' => $result !== null && $result->replayed,
            'balance' => $this->wallet->balance($player),
        ]);
    }

    /** Admin grant or correction by a signed-in admin, logged with their id and a reason (spec 027 anti-abuse). */
    public function adminGrant(Request $request, string $playerUuid): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof User) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $max = (int) config('economy.admin_grant_max');
        $data = $request->validate([
            'amount' => ['required', 'integer', 'not_in:0', 'min:-'.$max, 'max:'.$max],
            'note' => ['required', 'string', 'min:3', 'max:255'],
            'idempotency_key' => self::KEY_RULES,
        ]);

        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }

        $actorId = $admin->id;
        $key = "admin:{$player->uuid}:{$data['idempotency_key']}";
        $amount = (int) $data['amount'];

        try {
            $result = $amount > 0
                ? $this->wallet->credit($player, $amount, Wallet::REASON_ADMIN, $key, null, $actorId, $data['note'])
                : $this->wallet->debit($player, -$amount, Wallet::REASON_ADMIN, $key, null, $actorId, $data['note']);
        } catch (InsufficientArffs) {
            return response()->json(['message' => __('api.wallet.insufficient')], Response::HTTP_CONFLICT);
        } catch (LogicException) {
            return response()->json(['message' => __('api.wallet.key_reused')], Response::HTTP_CONFLICT);
        }

        return response()->json(['replayed' => $result->replayed, 'balance' => $result->balance]);
    }
}
