<?php

namespace App\Services;

use App\Achievements\WebEvaluator;
use App\Models\PendingReward;
use App\Models\User;
use App\Repositories\VoteRepository;
use App\Rewards\LegacyCommandConverter;
use App\Rewards\RewardCatalog;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VoteService
{
    private VoteRepository $voteRepository;

    public function __construct(VoteRepository $voteRepository)
    {
        $this->voteRepository = $voteRepository;
    }

    /**
     * Verify a vote and grant rewards if successful.
     *
     * @param User $user
     * @param string $siteKey
     * @param Request $request
     * @return array ['success' => bool, 'message' => string]
     */
    public function verifyAndReward(User $user, string $siteKey, Request $request): array
    {
        $siteConfig = config("voting.sites.{$siteKey}");
        if (!$siteConfig) {
            return ['success' => false, 'message' => __('messages.vote.unknown_site')];
        }

        // 1. Internal Cooldown Check
        $lastVote = $this->voteRepository->findLastVote($user, $siteKey);
        if ($lastVote) {
            $cooldownEndsAt = $lastVote->created_at->addHours($siteConfig['cooldown_hours']);
            if (Carbon::now()->isBefore($cooldownEndsAt)) {
                $timeLeft = Carbon::now()->diffForHumans($cooldownEndsAt, syntax: CarbonInterface::DIFF_ABSOLUTE);
                return ['success' => false, 'message' => __('messages.vote.cooldown', ['time' => $timeLeft])];
            }
        }

        // 2. External API Verification using the site-specific verifier
        $verifierClass = $siteConfig['verifier_class'];
        if (!class_exists($verifierClass)) {
            Log::error("Vote Verifier class not found: {$verifierClass}");
            return ['success' => false, 'message' => __('messages.vote.server_error')];
        }
        /** @var VoteVerifierInterface $verifier */
        $verifier = app($verifierClass);

        if (!$verifier->verify($user, $request)) {
            return ['success' => false, 'message' => __('messages.vote.not_confirmed')];
        }

        // 3. Record Vote and Grant Reward
        $this->voteRepository->recordVote($user, $siteKey, $request->ip());
        $this->grantReward($user);

        return ['success' => true, 'message' => __('messages.vote.thanks')];
    }

    /**
     * Records a vote from a trusted source (like NuVotifier) and grants a reward.
     *
     * @param User $user The user who voted.
     * @param string $serviceName The name of the voting service (e.g., "Top-Serveurs").
     * @param string|null $ipAddress The IP address of the voter, if available.
     * @param string|null $idempotencyKey Replays of the same key return success without a second vote or reward.
     * @return array ['success' => bool, 'message' => string]
     */
    public function recordTrustedVoteAndReward(User $user, string $serviceName, ?string $ipAddress, ?string $idempotencyKey = null): array
    {
        try {
            DB::transaction(function () use ($user, $serviceName, $ipAddress, $idempotencyKey) {
                $this->voteRepository->recordVote($user, $serviceName, $ipAddress, $idempotencyKey);
                $this->grantReward($user);
            });
        } catch (UniqueConstraintViolationException) {
            Log::info("Ignored duplicate trusted vote for user {$user->name} (idempotency key {$idempotencyKey})");

            return ['success' => true, 'message' => __('api.vote.recorded')];
        }

        Log::info("Recorded trusted vote for user {$user->name} from service {$serviceName}");

        return ['success' => true, 'message' => __('api.vote.recorded')];
    }

    /**
     * Get the top voters for the current month.
     *
     * @param int $size
     * @return Collection
     */
    public function getCurrentMonthTopVoters(int $size): Collection
    {
        return $this->voteRepository->getTopVoters($size, Carbon::now()->startOfMonth());
    }

    /**
     * Get the top voters of all time.
     *
     * @param int $size
     * @return Collection
     */
    public function getAllTimeTopVoters(int $size): Collection
    {
        return $this->voteRepository->getTopVoters($size);
    }

    /**
     * Create a pending reward for the user.
     */
    private function grantReward(User $user): void
    {
        $contents = RewardCatalog::validate(config('rewards.vote'));
        PendingReward::create([
            'user_id' => $user->id,
            'contents' => $contents,
            'commands' => LegacyCommandConverter::toLegacyCommands($contents),
            'status' => PendingReward::STATUS_PENDING,
            'source' => PendingReward::SOURCE_VOTE,
        ]);
        DB::afterCommit(fn () => WebEvaluator::evaluateSafely($user, 'vote_cast'));
    }
}
