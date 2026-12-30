<?php

use App\Http\Controllers\AdminAchievementController;
use App\Http\Controllers\AdminContentController;
use App\Http\Controllers\AdminContractController;
use App\Http\Controllers\AdminJournalController;
use App\Http\Controllers\AdminPanelManager;
use App\Http\Controllers\AdminTutorialFunnelController;
use App\Http\Controllers\BadgeController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\CosmeticController;
use App\Http\Controllers\CosmeticPurchaseController;
use App\Http\Controllers\CrashReportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\PlayerGraphController;
use App\Http\Controllers\PlayerReportController;
use App\Http\Controllers\ProblemReportController;
use App\Http\Controllers\ProgressionEditorController;
use App\Http\Controllers\ProgressionEmbedController;
use App\Http\Controllers\ProgressionStatsController;
use App\Http\Controllers\ProgressionViewController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopItemsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\WardrobeController;
use App\Http\Controllers\WikiController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Language switcher (EN/FR), stores the choice in a cookie
Route::post('/locale', [LocaleController::class, 'switch'])->name('locale.switch');

// Home
Route::get('/', [HomeController::class, 'homeView']);

// Mod catalogue of the pack (resources/mods.json)
Route::get('/mods', [HomeController::class, 'modsView'])->name('mods');

// Profile
Route::get('/profile', [UserController::class, 'ownProfileView'])->middleware('auth');
Route::get('/profile/{playerName}', [UserController::class, 'profileViewByName']);
Route::get('/profile/uuid/{playerUuid}', [UserController::class, 'profileViewByUuid']);

// rules
Route::get('/reglement', function () {
    return view('pages.reglement');
});

// Legal pages (text in lang/{en,fr}/legal.php). Bump the date when the text changes.
Route::view('/legal', 'pages.legal', ['page' => 'notice', 'updated' => '2026-10-31'])->name('legal.notice');
Route::view('/privacy', 'pages.legal', ['page' => 'privacy', 'updated' => '2026-12-29'])->name('legal.privacy');
Route::view('/terms', 'pages.legal', ['page' => 'terms', 'updated' => '2026-10-31'])->name('legal.terms');

// First visit: invitation, launcher, first start (text in lang/{en,fr}/play.php)
Route::get('/play', [PlayController::class, 'show'])->name('play');

// Player FAQ (text in lang/{en,fr}/faq.php)
Route::view('/faq', 'pages.faq')->name('faq');

// Guide wiki (spec 021), the same Markdown as the in-game guide
Route::get('wiki/{path?}', [WikiController::class, 'show'])->where('path', '[a-z0-9_/-]+')->name('wiki');

// Old links to the page the progression viewer replaced
Route::redirect('stages', '/progression');
Route::get('stages/{playerUuid}', [PlayerGraphController::class, 'redirect']);

// Progression graph viewer (spec 018 item 3)
Route::get('progression', [ProgressionViewController::class, 'catalogView'])->name('progression');
Route::get('progression/{playerName}', [ProgressionViewController::class, 'playerView'])->name('progression.player');
Route::get('progression/{playerName}/stats', [ProgressionStatsController::class, 'playerView'])->name('progression.player.stats');
Route::get('progression/{playerName}/team', [ProgressionStatsController::class, 'teamView'])->name('progression.player.team');
// The same viewer in the game's embedded browser (spec 018 D2 a), without site chrome
Route::get('embed/progression', [ProgressionEmbedController::class, 'page'])->name('embed.progression');

// Badges (spec 024)
Route::get('badges', [BadgeController::class, 'catalogueView'])->name('badges');
Route::get('badges/scoreboard', [BadgeController::class, 'scoreboardView'])->name('badges.scoreboard');
Route::get('badges/{id}', [BadgeController::class, 'badgeView'])->where('id', '[a-z0-9_.-]+:[a-z0-9_.-]+')->name('badges.show');

// Weekly contract (spec 033)
Route::get('contract', [ContractController::class, 'show'])->middleware('feature:contracts')->name('contract');

// News
Route::get('news', [NewsController::class, 'allNewsView']);
Route::get('news/{newsId}', [NewsController::class, 'newsView'])->whereNumber('newsId');

// Shop
Route::get('shop', [ShopController::class, 'shopView']);
// Arff packs and supporter pack through Stripe Checkout (spec 027); before shop/{item}
Route::get('shop/arffs', [CheckoutController::class, 'packs'])->name('shop.arffs');
Route::post('shop/checkout/{product}', [CheckoutController::class, 'start'])->where('product', '[a-z_]{1,32}')->middleware(['auth', 'throttle:shop-buy'])->name('shop.checkout');
Route::get('shop/checkout/return', [CheckoutController::class, 'return'])->middleware(['auth', 'throttle:shop-buy'])->name('shop.checkout.return');
Route::get('shop/{item}', [ShopController::class, 'shopItemView'])->name('shop.item');
Route::post('shop/buy/{item}', [ShopItemsController::class, 'buyItemWeb'])->middleware(['auth', 'throttle:shop-buy'])->name('shop.buy');

// Vote
Route::get('/vote', [VoteController::class, 'showVotePage'])->name('vote.page');
Route::post('/vote/verify', [VoteController::class, 'verifyVote'])->middleware(['auth', 'throttle:vote-verify'])->name('vote.verify');

// Authentification
Route::get('/login/MS-Auth', [UserController::class, 'msAuth']);
Route::get('/login/connect', [UserController::class, 'msAuthCallback']);

Route::get('/login', [UserController::class, 'msAuth'])->name('login');

Route::middleware(['auth', 'anyRole:user'])->group(callback: function () {
    Route::get('/reports', [PlayerReportController::class, 'index'])->name('reports');
    Route::post('/profile/logout', [UserController::class, 'logoutUser']);
    Route::get('/wardrobe', [WardrobeController::class, 'show'])->name('wardrobe');
    Route::put('/wardrobe', [WardrobeController::class, 'update'])->middleware('throttle:wardrobe')->name('wardrobe.update');
    Route::get('/wardrobe/refund/{key}', [CosmeticPurchaseController::class, 'confirmRefund'])->where('key', CosmeticController::KEY_PATTERN)->name('wardrobe.refund');
    Route::post('/wardrobe/refund/{key}', [CosmeticPurchaseController::class, 'refund'])->where('key', CosmeticController::KEY_PATTERN)->middleware('throttle:shop-buy');
    Route::get('/shop/cosmetics/{key}', [CosmeticPurchaseController::class, 'confirmBuy'])->where('key', CosmeticController::KEY_PATTERN)->name('shop.cosmetic');
    Route::post('/shop/cosmetics/{key}', [CosmeticPurchaseController::class, 'buy'])->where('key', CosmeticController::KEY_PATTERN)->middleware('throttle:shop-buy')->name('shop.cosmetic.buy');
    Route::put('/profile/rankings', [UserController::class, 'updateRankings'])->name('profile.rankings');
    Route::put('/profile/online', [UserController::class, 'updateOnline'])->name('profile.online');
    Route::put('/profile/badges', [BadgeController::class, 'updateVisibility'])->name('profile.badges');
    Route::put('/profile/badges/showcase', [BadgeController::class, 'updateShowcase'])->name('profile.badges.showcase');
});

// Admin
Route::middleware(['auth', 'anyRole:admin'])->group(callback: function () {
    Route::get('/admin', [AdminPanelManager::class, 'adminPanelView'])->name('adminPanel');
    Route::get('/admin/progression', [ProgressionEditorController::class, 'editorView'])->name('admin.progression');
    Route::get('/admin/progression/stats', [ProgressionStatsController::class, 'adminView'])->name('admin.progression.stats');
    Route::get('/admin/tutorials', [AdminTutorialFunnelController::class, 'show'])->name('admin.tutorials.funnel');

    Route::get('/admin/journal', AdminJournalController::class)->name('admin.journal');

    Route::get('/admin/launcherImages', [AdminPanelManager::class, 'launcherImagesView'])->name('launcherImages');
    Route::post('/admin/launcherImages', [AdminPanelManager::class, 'uploadNewLauncherImage'])->name('launcherImages.upload');

    Route::get('/admin/news', [AdminContentController::class, 'newsIndex'])->name('admin.news.index');
    Route::get('/admin/news/create', [AdminContentController::class, 'newsCreate'])->name('admin.news.create');
    Route::post('/admin/news', [AdminContentController::class, 'newsStore'])->name('admin.news.store');
    Route::get('/admin/news/{news}/edit', [AdminContentController::class, 'newsEdit'])->name('admin.news.edit');
    Route::put('/admin/news/{news}', [AdminContentController::class, 'newsUpdate'])->name('admin.news.update');
    Route::get('/admin/news/{news}/delete', [AdminContentController::class, 'newsConfirmDelete'])->name('admin.news.delete');
    Route::delete('/admin/news/{news}', [AdminContentController::class, 'newsDestroy'])->name('admin.news.destroy');
    Route::get('/admin/shop', [AdminContentController::class, 'shopIndex'])->name('admin.shop.index');
    Route::get('/admin/shop/{item}/edit', [AdminContentController::class, 'shopEdit'])->name('admin.shop.edit');
    Route::put('/admin/shop/{item}', [AdminContentController::class, 'shopUpdate'])->name('admin.shop.update');

    Route::get('/admin/crash-reports', [CrashReportController::class, 'adminIndex'])->name('admin.crash-reports.index');
    Route::get('/admin/crash-reports/{crashReport}', [CrashReportController::class, 'adminShow'])->whereNumber('crashReport')->name('admin.crash-reports.show');
    Route::put('/admin/crash-reports/{crashReport}/answer', [CrashReportController::class, 'answer'])->whereNumber('crashReport')->name('admin.crash-reports.answer');

    Route::prefix('admin/problem-reports')->name('admin.problem-reports.')->controller(ProblemReportController::class)->group(function () {
        Route::get('/', 'adminIndex')->name('index');
        Route::get('/{problemReport}', 'adminShow')->whereNumber('problemReport')->name('show');
        Route::get('/{problemReport}/screenshot', 'screenshot')->whereNumber('problemReport')->name('screenshot');
        Route::put('/{problemReport}/answer', 'answer')->whereNumber('problemReport')->name('answer');
        Route::delete('/{problemReport}', 'destroy')->whereNumber('problemReport')->name('destroy');
    });

    Route::prefix('admin/contracts')->name('admin.contracts.')->middleware('feature:contracts')->controller(AdminContractController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/next', 'plan')->name('plan');
        Route::post('/open', 'open')->name('open');
        Route::post('/close', 'close')->name('close');
    });

    Route::prefix('admin/achievements')->name('admin.achievements.')->controller(AdminAchievementController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/preview', 'preview')->name('preview');
        Route::get('/events', 'eventsView')->name('events');
        Route::post('/events', 'events')->name('events.store');
        Route::post('/players/{user}/unpause', 'unpause')->name('unpause');
        Route::get('/{achievement}', 'show')->name('show');
        Route::get('/{achievement}/edit', 'edit')->name('edit');
        Route::put('/{achievement}', 'update')->name('update');
        Route::post('/{achievement}/publish', 'publish')->name('publish');
        Route::post('/{achievement}/retire', 'retire')->name('retire');
        Route::post('/{achievement}/backfill', 'backfill')->name('backfill');
        Route::post('/{achievement}/grant', 'grant')->name('grant');
        Route::post('/{achievement}/revoke', 'revoke')->name('revoke');
    });
});

// Playwright only (e2e/serve.sh sets APP_ENV=testing and E2E_LOGIN=true): log in as a seeded user.
if (app()->environment('testing') && config('app.e2e_login')) {
    Route::get('/_e2e/login/{name}', function (string $name) {
        Auth::login(User::where('name', $name)->firstOrFail());
        request()->session()->regenerate();

        return redirect('/');
    })->where('name', 'E2E_[A-Za-z]+');

    Route::get('/_e2e/boom', function () {
        throw new RuntimeException('E2E secret failure detail');
    });

    // "Online" means seen in the last 7 minutes: the seed's timestamp is stale once the suite runs longer than that.
    Route::get('/_e2e/seen/{name}', function (string $name) {
        User::where('name', $name)->firstOrFail()->forceFill(['last_connexion' => now()])->save();

        return response()->noContent();
    })->where('name', 'E2E_[A-Za-z]+');
}
