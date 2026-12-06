<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Progression\ProgressionVisibility;
use App\Services\UserService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProgressionViewController extends Controller
{
    public function __construct(
        private UserService $userService,
    ) {}

    public function catalogView(Request $request): View
    {
        return $this->render($request, auth()->user());
    }

    public function playerView(Request $request, string $playerName): View
    {
        $user = $this->userService->getUserByName($playerName);
        abort_if($user === null, 404);

        return $this->render($request, $user);
    }

    private function render(Request $request, ?User $player): View
    {
        $mode = config('progression.source');
        $fixture = asset('progression-fixture');
        $embed = self::embedTheme($request);

        return view('pages.progression', [
            'embed' => $embed,
            'playerName' => $player?->name,
            'mode' => $mode,
            'privacy' => ProgressionVisibility::switchFor($player, auth()->user()),
            'statsUrl' => $this->statsUrl($player),
            'config' => [
                'mode' => $mode,
                'modelUrl' => $mode === 'api' ? url('/api/progression/model') : "{$fixture}/model.json",
                'iconsUrl' => $mode === 'api' ? url('/icons/manifest.json') : "{$fixture}/icons.json",
                'stateUrl' => match (true) {
                    $player === null => null,
                    $mode === 'api' => url("/api/players/{$player->uuid}/progression/state"),
                    default => "{$fixture}/state-demo.json",
                },
                'iconBase' => $mode === 'api' ? url('/icons/128').'/' : "{$fixture}/icons/",
                'locale' => app()->getLocale() === 'fr' ? 'fr' : 'en',
                'title' => $player?->name,
                'messages' => [
                    'private' => __('progression.private'),
                    'no_model' => __('progression.no_model'),
                    'next_title' => __('progression.next_title'),
                    'next_empty' => __('progression.next_empty'),
                ],
                'searchButton' => $embed !== null,
                'notice' => match (true) {
                    $embed !== null => null,
                    auth()->guest() => ['text' => __('progression.login_hint'), 'action' => ['label' => __('progression.login_cta'), 'href' => route('login')]],
                    $mode === 'fixture' => ['text' => __('progression.preview')],
                    default => null,
                },
            ],
        ]);
    }

    /**
     * `?embed=launcher&theme=dark|light`: the launcher shows this page in its own window, without the
     * site header and footer, in the launcher's theme. Null when the page is not embedded.
     */
    private static function embedTheme(Request $request): ?string
    {
        if ($request->query('embed') !== 'launcher') {
            return null;
        }

        return $request->query('theme') === 'light' ? 'light' : 'dark';
    }

    /** Hidden where the stats page would answer 404, so the link never leads to one. */
    private function statsUrl(?User $player): ?string
    {
        $progression = $player?->activeProgression;
        if ($progression === null || ! app(ProgressionVisibility::class)->canSee($progression)) {
            return null;
        }

        return route('progression.player.stats', ['playerName' => $player->name]);
    }
}
