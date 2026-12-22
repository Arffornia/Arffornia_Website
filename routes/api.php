<?php

use App\Http\Controllers\AchievementApiController;
use App\Http\Controllers\AdminAchievementController;
use App\Http\Controllers\AdminPanelManager;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\ContractApiController;
use App\Http\Controllers\CosmeticController;
use App\Http\Controllers\CrashReportController;
use App\Http\Controllers\GameMilestoneEditController;
use App\Http\Controllers\LauncherController;
use App\Http\Controllers\MilestoneDetailsController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PathController;
use App\Http\Controllers\PaymentApiController;
use App\Http\Controllers\PlayerGraphController;
use App\Http\Controllers\PlaytimeController;
use App\Http\Controllers\ProblemReportController;
use App\Http\Controllers\ProgressionController;
use App\Http\Controllers\ProgressionDraftController;
use App\Http\Controllers\ProgressionEmbedController;
use App\Http\Controllers\ProgressionItemNamesController;
use App\Http\Controllers\ProgressionModelController;
use App\Http\Controllers\ProgressionStateController;
use App\Http\Controllers\ProgressionStatsController;
use App\Http\Controllers\RecapController;
use App\Http\Controllers\RecipeDatapackController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\ShopItemsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TutorialEventController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::get('best_player_point/{size}', [UserController::class, 'bestPlayerByPointJson']);
Route::get('best_player_vote/{size}', [VoteController::class, 'bestPlayerByVoteJson']);
Route::get('best_player_vote/all-time/{size}', [VoteController::class, 'bestPlayerByVoteAllTimeJson']);

Route::get('profile/{playerName}', [UserController::class, 'playerProfile']);
Route::get('profile/uuid/{playerUuid}/', [UserController::class, 'playerProfileByUuid']);
Route::get('profile/{playerName}/overview', [UserController::class, 'playerOverview']);

// Still read by the mod (target name sync, Space Elevator, /progression admin commands); the site no longer uses them.
Route::get('stages/player/get/{playerUuid}', [PlayerGraphController::class, 'show']);
Route::get('milestone/get/{milestone}', [MilestoneDetailsController::class, 'show']);

Route::get('progression/datapack', [RecipeDatapackController::class, 'show'])->middleware('throttle:recipe-datapack');
Route::get('progression/model', [ProgressionModelController::class, 'show']);
Route::get('progression/item-names', ProgressionItemNamesController::class);
Route::get('progression/{progression}', [ProgressionController::class, 'getProgressionById'])->whereNumber('progression');

// Progression model and state (spec 017)
Route::get('progressions/{progression}/state', [ProgressionStateController::class, 'show'])->whereNumber('progression');
Route::get('players/{playerUuid}/progression/state', [ProgressionStateController::class, 'showForPlayer']);
Route::get('progressions/{progression}/stats', [ProgressionStatsController::class, 'show'])->whereNumber('progression');
Route::get('embed/progression/state', [ProgressionEmbedController::class, 'state'])->middleware('throttle:progression-embed');
Route::put('progressions/{progression}/visibility', [ProgressionStateController::class, 'visibility'])->whereNumber('progression')->middleware('auth:sanctum');

Route::get('news/latest', [NewsController::class, 'latestJson']);
Route::get('news/latest/{size}', [NewsController::class, 'latestForLauncherJson'])->whereNumber('size');

Route::get('launcherImages', [LauncherController::class, 'getLauncherImages']);

// Shop
Route::get('shop/bestSallers/{size}', [ShopItemsController::class, 'bestSellersJson']);
Route::get('shop/newest/{size}', [ShopItemsController::class, 'newestJson']);
Route::get('shop/sales/{size}', [ShopItemsController::class, 'salesJson']);
Route::get('shop/item/{item}', [ShopItemsController::class, 'itemDetailsJson']);

// Badges (spec 024), public; private walls are left out
Route::get('badges', [BadgeController::class, 'catalogueJson']);
Route::get('badges/scoreboard', [BadgeController::class, 'scoreboardJson']);
Route::get('badges/{id}', [BadgeController::class, 'badgeJson'])->where('id', '[a-z0-9_.-]+:[a-z0-9_.-]+');
Route::get('players/{playerUuid}/badges', [BadgeController::class, 'playerBadgesJson']);
Route::put('players/me/badges/showcase', [BadgeController::class, 'updateShowcase'])->middleware('auth:sanctum');

// Get auth token routes:
Route::post('/auth/token/session', [UserController::class, 'getAuthTokenBySession'])->middleware(['auth:sanctum', 'throttle:session-token']);
Route::post('/auth/token/ms', [UserController::class, 'getAuthTokenByMSAuth'])->middleware('throttle:auth-token');
Route::post('/auth/token/svc', [UserController::class, 'getAuthTokenBySvcCredentials'])->middleware('throttle:auth-token');

// Arffs wallet (spec 027): the owner, an admin or the game server reads it; only the game server earns
Route::get('players/{playerUuid}/wallet', [WalletController::class, 'show'])->where('playerUuid', WalletController::UUID_PATTERN)->middleware('auth:sanctum');

// Player paths (spec 027): public catalogue and state; the owner or the game server picks; the game server reports
Route::get('paths', [PathController::class, 'index']);
Route::get('players/{playerUuid}/paths', [PathController::class, 'show'])->where('playerUuid', WalletController::UUID_PATTERN);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('paths/quests', [PathController::class, 'quests'])->middleware('anyRole:reward_service');
    Route::post('players/{playerUuid}/paths/active', [PathController::class, 'choose'])->where('playerUuid', WalletController::UUID_PATTERN);
    Route::post('players/{playerUuid}/paths/xp', [PathController::class, 'xp'])->where('playerUuid', WalletController::UUID_PATTERN);
    Route::post('players/{playerUuid}/paths/tutorial', [PathController::class, 'tutorial'])->where('playerUuid', WalletController::UUID_PATTERN);
});

// Stripe payments (spec 027): the webhook is checked by its signature, not by a token
Route::post('payments/stripe/webhook', [PaymentApiController::class, 'webhook'])->withoutMiddleware('throttle:api');
Route::get('me/purchases', [PaymentApiController::class, 'purchases'])->middleware('auth:sanctum');

// Cosmetics (spec 027): public catalogue; ownership and loadout for the owner, an admin or the game server
Route::get('cosmetics', [CosmeticController::class, 'catalogue']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('players/{playerUuid}/cosmetics', [CosmeticController::class, 'player'])->where('playerUuid', WalletController::UUID_PATTERN);
    Route::put('players/{playerUuid}/cosmetics/loadout', [CosmeticController::class, 'equip'])->where('playerUuid', WalletController::UUID_PATTERN);
    Route::post('shop/cosmetics/{key}/buy', [CosmeticController::class, 'buy'])->where('key', CosmeticController::KEY_PATTERN)->middleware('throttle:shop-buy');
    Route::post('shop/cosmetics/{key}/undo', [CosmeticController::class, 'undo'])->where('key', CosmeticController::KEY_PATTERN)->middleware('throttle:shop-buy');
});

// Orbital contract (spec 033, docs/api/contracts.md): public counts; only the game server delivers
Route::get('contracts/current', [ContractApiController::class, 'current'])->middleware('feature:contracts');
Route::post('contracts/deliveries', [ContractApiController::class, 'deliveries'])->middleware(['feature:contracts', 'auth:sanctum']);

// "While you were away" (spec 033, docs/api/recap.md): the owner, an admin or the game server
Route::get('players/{playerUuid}/recap', [RecapController::class, 'show'])->where('playerUuid', WalletController::UUID_PATTERN)->middleware(['feature:recap', 'auth:sanctum']);

Route::post('/crash-reports', [CrashReportController::class, 'store'])->middleware(['auth:sanctum', 'throttle:crash-report']);

// Problems reported from inside the game (docs/api/problem-reports.md): only the game server sends them
Route::post('/problem-reports', [ProblemReportController::class, 'store'])->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'anyRole:admin'])->group(function () {
    // Progression draft and publish (spec 017); one working draft for now, addressed as "current"
    Route::get('progression/drafts/current', [ProgressionModelController::class, 'draft']);
    Route::put('progression/drafts/current', [ProgressionModelController::class, 'replaceDraft']);
    Route::post('progression/drafts/current/validate', [ProgressionModelController::class, 'validateDraft']);
    Route::post('progression/drafts/current/publish', [ProgressionModelController::class, 'publish']);
    Route::get('stats/progression', [ProgressionStateController::class, 'stats']);

    // Admin editor drafts (spec 019), separate from the table draft above
    Route::post('progression/drafts', [ProgressionDraftController::class, 'open']);
    Route::get('progression/drafts/{draft}', [ProgressionDraftController::class, 'show'])->whereNumber('draft');
    Route::post('progression/drafts/{draft}/actions', [ProgressionDraftController::class, 'act'])->whereNumber('draft');
    Route::put('progression/drafts/{draft}/document', [ProgressionDraftController::class, 'import'])->whereNumber('draft');
    Route::get('progression/drafts/{draft}/document', [ProgressionDraftController::class, 'export'])->whereNumber('draft');
    Route::post('progression/drafts/{draft}/discard', [ProgressionDraftController::class, 'discard'])->whereNumber('draft');
    Route::post('progression/drafts/{draft}/undo', [ProgressionDraftController::class, 'undo'])->whereNumber('draft');
    Route::post('progression/drafts/{draft}/redo', [ProgressionDraftController::class, 'redo'])->whereNumber('draft');
    Route::get('progression/drafts/{draft}/history', [ProgressionDraftController::class, 'history'])->whereNumber('draft');
    Route::post('progression/drafts/{draft}/validate', [ProgressionDraftController::class, 'validateDraft'])->whereNumber('draft');
    Route::get('progression/drafts/{draft}/diff', [ProgressionDraftController::class, 'diff'])->whereNumber('draft');
    Route::post('progression/drafts/{draft}/publish', [ProgressionDraftController::class, 'publish'])->whereNumber('draft');

    // Launcher images Management
    Route::put('launcherImages/{image}/toggle-prod', [AdminPanelManager::class, 'toggleProdStatus']);

    // Achievement editor (spec 024)
    Route::post('admin/achievements', [AdminAchievementController::class, 'storeJson']);
    Route::put('admin/achievements/{achievement}', [AdminAchievementController::class, 'updateJson']);
    Route::post('admin/achievements/{achievement}/publish', [AdminAchievementController::class, 'publishJson']);
    Route::post('admin/achievements/{achievement}/grant', [AdminAchievementController::class, 'grantJson']);
    Route::post('admin/achievements/{achievement}/revoke', [AdminAchievementController::class, 'revokeJson']);
    Route::post('admin/events/results', [AdminAchievementController::class, 'eventsJson']);

    Route::post('admin/players/{playerUuid}/wallet/grant', [WalletController::class, 'adminGrant'])->where('playerUuid', WalletController::UUID_PATTERN);
    Route::post('admin/payments/{payment}/refund', [PaymentApiController::class, 'refund'])->whereNumber('payment');
    Route::post('admin/players/{playerUuid}/paths/xp', [PathController::class, 'adminXp'])->where('playerUuid', WalletController::UUID_PATTERN);
});

Route::middleware(['auth:sanctum', 'anyRole:nuvotifier_service'])->group(function () {
    Route::post('/vote/nuvotifier', [VoteController::class, 'handleNuvotifierVote']);
});

Route::middleware(['auth:sanctum', 'anyRole:admin,reward_service'])->group(function () {
    Route::get('/rewards/pending', [RewardController::class, 'pending']);
    Route::post('/rewards/{reward}/claim', [RewardController::class, 'claim'])->where('reward', '[0-9]{1,18}');
    Route::post('/rewards/day-streak', [RewardController::class, 'dayStreak']);
    Route::get('/players/{uuid}/rewards/streak', [RewardController::class, 'streak']);
    Route::post('players/{playerUuid}/wallet/earn', [WalletController::class, 'earn'])->where('playerUuid', WalletController::UUID_PATTERN);
});

Route::middleware(['auth:sanctum', 'anyRole:admin,team_editor'])->group(function () {
    Route::put('/teams/player/sync', [TeamController::class, 'playerSync']);
    Route::post('/teams/player/join', [TeamController::class, 'playerJoin']);
    Route::post('/teams/player/leave', [TeamController::class, 'playerLeave']);
    Route::post('/teams/disband', [TeamController::class, 'disband']);
});

Route::middleware(['auth:sanctum', 'anyRole:admin,progression_editor'])->group(function () {
    Route::post('/progression/remove', [ProgressionController::class, 'removeMilestone']);
    // Refused unless config('progression.allow_reset') is on (staging only).
    Route::post('/progression/reset', [ProgressionController::class, 'resetProgression']);
    Route::post('/progression/list', [ProgressionController::class, 'listMilestones']);

    Route::post('/progression/set-target', [ProgressionController::class, 'setTargetMilestone'])->middleware('throttle:target-change');
    Route::post('progression/embed-tokens', [ProgressionEmbedController::class, 'issue']);

    Route::post('milestones/{milestone}/add-unlock-from-game', [GameMilestoneEditController::class, 'storeUnlock']);

    Route::post('milestones/{milestone}/set-requirements', [GameMilestoneEditController::class, 'setRequirements']);

    Route::post('/milestone-items/move', [GameMilestoneEditController::class, 'moveItem']);

    Route::post('progressions/{progression}/events', [ProgressionStateController::class, 'events'])->whereNumber('progression');
    Route::post('players/playtime', [PlaytimeController::class, 'store']);

    // Achievements of the game server (spec 024): the Minecraft service account holds progression_editor
    Route::get('achievements/catalogue', [AchievementApiController::class, 'catalogue']);
    Route::post('achievements/unlocks', [AchievementApiController::class, 'unlocks']);
    Route::post('achievements/progress', [AchievementApiController::class, 'progress']);
    Route::get('achievements/notices/{playerUuid}', [AchievementApiController::class, 'notices']);
    Route::post('achievements/notices/{playerUuid}/ack', [AchievementApiController::class, 'acknowledge']);
    Route::get('achievements/players/{playerUuid}', [AchievementApiController::class, 'record']);
    Route::post('achievements/admin/grant', [AchievementApiController::class, 'grant']);
    Route::post('achievements/admin/revoke', [AchievementApiController::class, 'revoke']);

    // Tutorial funnel events of the game server's outbox (spec 023)
    Route::post('tutorial/events', [TutorialEventController::class, 'store']);
});

Route::middleware(['auth:sanctum', 'anyRole:admin,user_editor'])->group(function () {
    Route::post('/player/ensure-exists', [UserController::class, 'ensurePlayerExists']);
});
