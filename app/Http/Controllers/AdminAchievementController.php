<?php

namespace App\Http\Controllers;

use App\Achievements\AchievementAudit;
use App\Achievements\AchievementCatalogue;
use App\Achievements\AchievementDocument;
use App\Achievements\BackfillService;
use App\Achievements\BadgeService;
use App\Achievements\RarityService;
use App\Achievements\UnlockService;
use App\Models\Achievement;
use App\Models\User;
use App\Models\UserAchievement;
use App\Progression\Finding;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Achievement admin (spec 024 Admin tools): the catalogue editor with lint and preview, publish and retire, dry run
 * and backfill, grant and revoke by player, event results, stats and the audit log. Web pages and the admin API share
 * the services.
 */
class AdminAchievementController extends Controller
{
    public function __construct(
        private readonly AchievementCatalogue $catalogue,
        private readonly UnlockService $unlocks,
        private readonly BackfillService $backfill,
        private readonly BadgeService $badges,
        private readonly RarityService $rarity,
    ) {}

    public function index(): View
    {
        $holders = UserAchievement::query()->active()->groupBy('achievement_id')->selectRaw('achievement_id, COUNT(DISTINCT user_id) as players')->pluck('players', 'achievement_id');

        return view('admin.achievements.index', [
            'achievements' => Achievement::orderBy('status')->orderBy('id')->get(),
            'holders' => $holders,
            'version' => $this->catalogue->version(),
            'audit' => DB::table('achievement_audit')->leftJoin('users', 'users.id', '=', 'achievement_audit.user_id')
                ->orderByDesc('achievement_audit.id')->limit(15)->get(['achievement_audit.*', 'users.name as player']),
            'paused' => User::whereNotNull('achievements_paused_at')->get(),
        ]);
    }

    public function create(): View
    {
        $template = json_decode((string) file_get_contents(resource_path('achievements/catalogue.json')), true)['achievements'][1];
        $template['id'] = 'arffornia:new_achievement';
        unset($template['status']);

        return $this->form(null, $template);
    }

    public function edit(Achievement $achievement): View
    {
        return $this->form($achievement, $achievement->document);
    }

    private function form(?Achievement $achievement, array $document): View
    {
        return view('admin.achievements.form', [
            'achievement' => $achievement,
            'json' => old('document', json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'findings' => $this->catalogue->lint($document),
        ]);
    }

    public function show(Achievement $achievement): View
    {
        $doc = $achievement->doc();
        $levels = [];
        foreach ($doc->levels() as $level) {
            $unlocks = UserAchievement::where(['achievement_id' => $achievement->id, 'level' => $level['level']])->active()->with('user')->get();
            $days = $unlocks->map(fn (UserAchievement $u) => $u->user?->created_at === null ? null : $u->user->created_at->diffInDays($u->unlocked_at))->filter(fn ($d) => $d !== null)->sort()->values();
            $levels[] = [...$level, 'holders' => $unlocks->count(), 'share' => $this->rarity->share($achievement->id, $level['level']),
                'median_days' => $days->isEmpty() ? null : $days[intdiv($days->count(), 2)],
                'last_30_days' => $unlocks->filter(fn (UserAchievement $u) => $u->unlocked_at->gt(now()->subDays(30)))->count()];
        }

        return view('admin.achievements.show', [
            'achievement' => $achievement,
            'doc' => $doc,
            'card' => $this->badges->card($doc),
            'levels' => $levels,
            'holders' => UserAchievement::where('achievement_id', $achievement->id)->with('user')->orderByDesc('unlocked_at')->limit(50)->get(),
            'backfillable' => BackfillService::supports($doc),
            'dryRun' => session('dry_run'),
            'audit' => DB::table('achievement_audit')->leftJoin('users', 'users.id', '=', 'achievement_audit.user_id')
                ->where('achievement_id', $achievement->id)->orderByDesc('achievement_audit.id')->limit(20)->get(['achievement_audit.*', 'users.name as player']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $result = $this->catalogue->save($this->decode($request), $request->user()->name);

        Toast::success(__('achievements_admin.flash.saved'));

        return redirect()->route('admin.achievements.edit', $result['achievement']);
    }

    public function update(Request $request, Achievement $achievement): RedirectResponse
    {
        $this->catalogue->save($this->decode($request), $request->user()->name, $achievement->id);

        Toast::success(__('achievements_admin.flash.saved'));

        return redirect()->route('admin.achievements.edit', $achievement);
    }

    /** Lint and preview of the editor's current text, without saving. */
    public function preview(Request $request): JsonResponse
    {
        $document = json_decode((string) $request->input('document'), true);
        if (! is_array($document)) {
            return response()->json(['findings' => [new Finding('error', 'json', '/', 'not JSON', ['detail' => json_last_error_msg()])], 'cards' => []]);
        }
        $findings = $this->catalogue->lint($document);
        $cards = [];
        if (! array_filter($findings, fn (Finding $f) => $f->code === 'schema')) {
            $doc = new AchievementDocument($document);
            foreach (['en', 'fr'] as $locale) {
                foreach ($doc->levels() as $level) {
                    $cards[] = ['locale' => $locale, 'html' => view('components.badge', ['badge' => [...$this->badges->card($doc, [$level['level'] => now()], null, $locale), 'masked' => false], 'size' => 'md'])->render(),
                        'name' => $doc->name($locale, $doc->hasLevels() ? $level['level'] : null), 'description' => $doc->description($locale, $level['level']), 'tier' => $level['tier']];
                }
            }
        }

        return response()->json(['findings' => array_map(fn (Finding $f) => [...$f->jsonSerialize(), 'text' => self::findingText($f)], $findings), 'cards' => $cards]);
    }

    public static function findingText(Finding $finding): string
    {
        $key = 'achievements_admin.lint.'.$finding->code;

        return Lang::has($key) ? __($key, $finding->params) : $finding->message;
    }

    public function publish(Request $request, Achievement $achievement): RedirectResponse
    {
        $this->catalogue->publish($achievement, $request->user()->name);

        Toast::success(__('achievements_admin.flash.published', ['version' => $this->catalogue->version()]));

        return back();
    }

    public function retire(Request $request, Achievement $achievement): RedirectResponse
    {
        $this->catalogue->retire($achievement, $request->user()->name);

        Toast::success(__('achievements_admin.flash.retired'));

        return back();
    }

    public function backfill(Request $request, Achievement $achievement): RedirectResponse
    {
        $dry = $request->boolean('dry_run');
        if ($dry) {
            $candidates = $this->backfill->candidates($achievement->doc());

            return back()->with('dry_run', ['players' => count(array_unique(array_map(fn ($c) => $c['user']->id, $candidates))), 'levels' => count($candidates),
                'names' => array_slice(array_values(array_unique(array_map(fn ($c) => $c['user']->name, $candidates))), 0, 20)]);
        }
        abort_unless($achievement->status === Achievement::PUBLISHED, Response::HTTP_CONFLICT);
        $result = $this->backfill->run($achievement->doc(), $request->user()->name);

        Toast::success(__('achievements_admin.flash.backfilled', $result));

        return back();
    }

    public function grant(Request $request, Achievement $achievement): RedirectResponse
    {
        [$user, $level, $reason] = $this->playerAction($request, $achievement);
        $granted = $this->unlocks->grantUpTo($user, $achievement->doc(), $level, UserAchievement::SOURCE_ADMIN, now(), null, $request->user()->name, $reason);

        Toast::success(trans_choice('achievements_admin.flash.granted', $granted, ['count' => $granted, 'player' => $user->name]));

        return back();
    }

    public function revoke(Request $request, Achievement $achievement): RedirectResponse
    {
        [$user, $level, $reason] = $this->playerAction($request, $achievement);
        $revoked = $this->unlocks->revoke($user, $achievement->id, $level, $reason, $request->user()->name);

        if ($revoked) {
            Toast::success(__('achievements_admin.flash.revoked', ['player' => $user->name]));
        } else {
            Toast::warning(__('achievements_admin.flash.nothing_to_revoke', ['player' => $user->name]));
        }

        return back();
    }

    public function eventsView(): View
    {
        return view('admin.achievements.events', [
            'options' => collect($this->catalogue->published())->filter(fn ($doc) => in_array($doc->source(), ['admin', 'web'], true))
                ->mapWithKeys(fn ($doc) => [$doc->id() => $doc->name()])->all(),
        ]);
    }

    public function events(Request $request): RedirectResponse
    {
        $result = $this->eventResults($request);
        Toast::success(trans_choice('achievements_admin.flash.granted_many', $result['granted'], ['count' => $result['granted']]));
        if ($result['unknown'] !== []) {
            Toast::error(__('achievements_admin.flash.unknown_players', ['names' => implode(', ', $result['unknown'])]));
        }

        return back();
    }

    public function unpause(Request $request, User $user): RedirectResponse
    {
        $user->forceFill(['achievements_paused_at' => null])->save();
        AchievementAudit::log('unpause', null, null, $user->id, $request->user()->name);

        Toast::success(__('achievements_admin.flash.unpaused', ['player' => $user->name]));

        return back();
    }

    // ---- admin API (spec 024 API table)

    public function storeJson(Request $request): JsonResponse
    {
        $result = $this->catalogue->save($this->decodeJson($request), $request->user()->name);

        return response()->json(['id' => $result['achievement']->id, 'status' => $result['achievement']->status, 'findings' => $result['findings']], Response::HTTP_CREATED);
    }

    public function updateJson(Request $request, Achievement $achievement): JsonResponse
    {
        $result = $this->catalogue->save($this->decodeJson($request), $request->user()->name, $achievement->id);

        return response()->json(['id' => $achievement->id, 'status' => $result['achievement']->status, 'version' => $result['achievement']->version, 'findings' => $result['findings']]);
    }

    public function publishJson(Request $request, Achievement $achievement): JsonResponse
    {
        $this->catalogue->publish($achievement, $request->user()->name);

        return response()->json(['id' => $achievement->id, 'status' => $achievement->status, 'catalogue_version' => $this->catalogue->version()]);
    }

    public function grantJson(Request $request, Achievement $achievement): JsonResponse
    {
        [$user, $level, $reason] = $this->playerAction($request, $achievement);

        return response()->json(['granted' => $this->unlocks->grantUpTo($user, $achievement->doc(), $level, UserAchievement::SOURCE_ADMIN, now(), null, $request->user()->name, $reason)]);
    }

    public function revokeJson(Request $request, Achievement $achievement): JsonResponse
    {
        [$user, $level, $reason] = $this->playerAction($request, $achievement);

        return response()->json(['revoked' => $this->unlocks->revoke($user, $achievement->id, $level, $reason, $request->user()->name)]);
    }

    public function eventsJson(Request $request): JsonResponse
    {
        return response()->json($this->eventResults($request));
    }

    /** @return array{granted: int, unknown: list<string>} */
    private function eventResults(Request $request): array
    {
        $validated = $request->validate([
            'participation' => ['nullable', 'string', 'required_without:winner'],
            'winner' => ['nullable', 'string'],
            'participants' => ['nullable'],
            'winners' => ['nullable'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $names = fn ($value) => array_values(array_filter(array_map('trim', is_array($value) ? $value : preg_split('/[\s,;]+/', (string) $value))));
        $doc = function (?string $id) {
            if ($id === null || $id === '') {
                return null;
            }
            $doc = $this->catalogue->document($id);
            if ($doc === null || ($doc->data['status'] ?? null) !== Achievement::PUBLISHED) {
                throw ValidationException::withMessages(['participation' => __('achievements_admin.errors.unknown_achievement', ['id' => $id])]);
            }

            return $doc;
        };

        return $this->unlocks->eventResults($doc($validated['participation'] ?? null), $doc($validated['winner'] ?? null),
            $names($validated['participants'] ?? []), $names($validated['winners'] ?? []), $request->user()->name, $validated['reason']);
    }

    /** @return array{0: User, 1: int, 2: string} */
    private function playerAction(Request $request, Achievement $achievement): array
    {
        if ($achievement->status === Achievement::DRAFT) {
            throw ValidationException::withMessages(['player' => __('achievements_admin.errors.draft')]);
        }
        $validated = $request->validate([
            'player' => ['required', 'string', 'max:48'],
            'level' => ['nullable', 'integer', 'min:1', 'max:'.count($achievement->doc()->levels())],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $user = User::where('name', $validated['player'])->orWhere('uuid', $validated['player'])->first();
        if ($user === null) {
            throw ValidationException::withMessages(['player' => __('achievements_admin.errors.unknown_player', ['name' => $validated['player']])]);
        }

        return [$user, (int) ($validated['level'] ?? count($achievement->doc()->levels())), $validated['reason']];
    }

    private function decode(Request $request): array
    {
        $document = json_decode((string) $request->validate(['document' => ['required', 'string', 'max:20000']])['document'], true);
        if (! is_array($document)) {
            throw ValidationException::withMessages(['document' => __('achievements_admin.errors.json')]);
        }

        return $document;
    }

    private function decodeJson(Request $request): array
    {
        $document = $request->input('document', $request->all());
        if (! is_array($document)) {
            throw ValidationException::withMessages(['document' => __('achievements_admin.errors.json')]);
        }

        return $document;
    }
}
