<?php

namespace App\Http\Controllers;

use App\Achievements\BadgeService;
use App\Economy\PlayerAccess;
use App\Models\ServiceAccount;
use App\Models\User;
use App\Progression\ProgressionVisibility;
use App\Services\ProfileService;
use App\Services\RewardService;
use App\Services\UserService;
use App\Support\Toast;
use Arffornia\MinecraftOauth\Exceptions\MinecraftOauthException;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    private UserService $userService;

    public function __construct(UserService $userService, private readonly RewardService $rewardService)
    {
        $this->userService = $userService;
    }

    /**
     * Get player profile information
     *
     * @return JsonResponse
     */
    public function playerProfile(string $playerName)
    {
        $user = $this->userService->getUserByName($playerName);

        if ($user) {
            return response()->json([
                'name' => $user->name,
                'uuid' => $user->uuid,
                ...(PlayerAccess::canSeeOnProfile(auth('sanctum')->user(), $user) ? ['money' => $user->money] : []),
                'grade' => $user->grade,
                'day_streak' => $user->day_streak,
                'vote_count' => $user->getVoteCount(),
                'active_progression_id' => $user->active_progression_id,
            ]);
        }

        return response()->json(['error' => __('api.player.name_not_found')], Response::HTTP_NOT_FOUND);
    }

    /**
     * Get player profile information
     *
     * @return JsonResponse
     */
    public function playerProfileByUuid(string $playerUuid)
    {
        $user = $this->userService->getUserByUuid($playerUuid);

        if ($user) {
            return response()->json([
                'name' => $user->name,
                'uuid' => $user->uuid,
                ...(PlayerAccess::canSeeOnProfile(auth('sanctum')->user(), $user) ? ['money' => $user->money] : []),
                'grade' => $user->grade,
                'day_streak' => $user->day_streak,
                'vote_count' => $user->getVoteCount(),
                'active_progression_id' => $user->active_progression_id,
            ]);
        }

        return response()->json(['error' => __('api.player.name_not_found')], Response::HTTP_NOT_FOUND);
    }

    /**
     * The profile page as JSON (the launcher's profile): same blocks and privacy as the page, for the bearer of a
     * Sanctum token or a guest.
     */
    public function playerOverview(string $playerName): JsonResponse
    {
        $user = $this->userService->getUserByName($playerName);
        if (! $user) {
            return response()->json(['error' => __('api.player.name_not_found')], Response::HTTP_NOT_FOUND);
        }

        return response()->json(app(ProfileService::class)->overview($user, auth('sanctum')->user()));
    }

    /** "Appear in rankings" switch of the profile (components/privacy-switch), for the signed-in player. */
    public function updateRankings(Request $request): JsonResponse
    {
        $wanted = $request->validate(['public' => ['required', 'boolean']])['public'];

        return response()->json(['public' => $this->userService->setShowInRankings($request->user(), (bool) $wanted)]);
    }

    /** "Show when I'm online" switch of the profile, for the signed-in player. */
    public function updateOnline(Request $request): JsonResponse
    {
        $wanted = $request->validate(['public' => ['required', 'boolean']])['public'];

        return response()->json(['public' => $this->userService->setShowOnline($request->user(), (bool) $wanted)]);
    }

    /**
     * Log out the user and redirect the user to the home page
     *
     * @return void
     */
    public function logoutUser(Request $request)
    {
        auth()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Toast::info(__('messages.auth.logged_out'));

        return redirect('/');
    }

    /** The signed-in player's own page; the route asks a guest to sign in. */
    public function ownProfileView(Request $request): View
    {
        return $this->profileView($request->user());
    }

    private function profileView(?User $user): View
    {
        if (! $user) {
            abort(404, __('api.user.not_found'));
        }

        $viewer = auth()->user();

        return view('pages.users.profile', [
            'user' => $user,
            'profile' => app(ProfileService::class)->profile($user, $viewer),
            'privacy' => ProgressionVisibility::switchFor($user, $viewer),
            'rankings' => $viewer?->id === $user->id ? ['url' => route('profile.rankings'), 'public' => $user->show_in_rankings] : null,
            'online' => $viewer?->id === $user->id ? ['url' => route('profile.online'), 'public' => $user->show_online] : null,
            'badges' => app(BadgeService::class)->wall($user, $viewer),
            'badgesSwitch' => $viewer?->id === $user->id ? ['url' => route('profile.badges'), 'public' => $user->show_badges] : null,
        ]);
    }

    /**
     * Load the profile view of a specific player
     *
     * @param  string  $playerName
     * @return View
     */
    public function profileViewByName($playerName)
    {
        $user = $this->userService->getUserByName($playerName);

        return $this->profileView($user);
    }

    /**
     * Load the profile view of a specific player
     *
     * @param  int  $playerUuid
     * @return View
     */
    public function profileViewByUuid($playerUuid)
    {
        $user = $this->userService->getUserByUuid($playerUuid);

        return $this->profileView($user);
    }

    /**
     * Redirect the user to the MS auth
     *
     * @return RedirectResponse
     */
    public function msAuth()
    {
        return redirect()->away($this->userService->getMsAuthRedirectUrl());
    }

    /**
     * Login the User with the MS OAuth UI Flow
     *
     * @return RedirectResponse|View
     */
    public function msAuthCallback(Request $request)
    {
        if (! $this->userService->isValidOAuthState($request->query('state'))) {
            Log::warning('Microsoft OAuth callback with a missing or invalid state.');

            Toast::error(__('messages.auth.failed'));

            return redirect('/');
        }

        $code = $request->query('code');
        if ($request->has('error') || ! is_string($code) || $code === '') {
            Log::info('Microsoft OAuth callback without a code.', ['error' => $request->query('error')]);

            Toast::error(__('messages.auth.failed'));

            return redirect('/');
        }

        try {
            $user = $this->userService->getUserFromMsAuthCallback($code);
        } catch (MinecraftOauthException|GuzzleException $e) {
            Log::warning('Microsoft OAuth code exchange failed.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            Toast::error(__('messages.auth.failed'));

            return redirect('/');
        }

        Toast::success(__('messages.auth.welcome', ['name' => $user->name]));

        return redirect()->intended($user->last_connexion === null ? route('play') : '/');
    }

    /**
     * Get auth token using a Microsoft access_token
     *
     *
     * @return JsonResponse
     */
    public function getAuthTokenByMSAuth(Request $request)
    {
        $request->validate([
            'access_token' => 'required|string',
        ]);

        try {
            // Validate the access token and get Mojang user
            $user = $this->userService->getUserWithAccessToken($request->input('access_token'));

            if (! $user) {
                return response()->json(['message' => __('api.auth.not_authenticated')], 401);
            }

            $token = $this->genApiTokenWithUserScope($user);

            return response()->json(['token' => $token]);
        } catch (MinecraftOauthException) {
            return response()->json(['message' => __('api.auth.failed')], 401);
        }
    }

    /**
     * Get auth token using the current user session (laravel session)
     *
     *
     * @return JsonResponse
     */
    public function getAuthTokenBySession(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => __('api.auth.unauthenticated')], 401);
        }

        $token = $this->genApiTokenWithUserScope($user);

        return response()->json(['token' => $token]);
    }

    /**
     * Get auth token using service account credentials.
     */
    public function getAuthTokenBySvcCredentials(Request $request): JsonResponse
    {
        $request->validate([
            'client_id' => 'required|string|uuid',
            'client_secret' => 'required|string',
        ]);

        $serviceAccount = ServiceAccount::where('client_id', $request->input('client_id'))->first();

        if (! $serviceAccount || ! Hash::check($request->input('client_secret'), $serviceAccount->client_secret)) {
            return response()->json(['message' => __('api.auth.invalid_service_credentials')], 401);
        }

        $token = $serviceAccount->createToken(
            $serviceAccount->name,
            $serviceAccount->getRoles()
        )->plainTextToken;

        return response()->json(['token' => $token]);
    }

    /**
     * Generate the API token with User's scope
     */
    private function genApiTokenWithUserScope(User $user): string
    {
        return $user->createToken('api-token', $user->getRoles())->plainTextToken;
    }

    /**
     * Get size best player by points
     *
     * @param  int  $size
     * @return Collection<User>
     */
    public function bestPlayerByPoint($size): array
    {
        $topUsersByPoint = $this->userService->getTopUsersByPoint($size)
            ->map(function ($user) {
                return [
                    'name' => $user->name,
                    'uuid' => $user->uuid,
                    'value' => $user->progress_point,
                ];
            });

        return $topUsersByPoint->toArray();
    }

    /**
     * Get size best player by points as JSON
     *
     * @param  int  $size
     */
    public function bestPlayerByPointJson($size): JsonResponse
    {
        $data = $this->bestPlayerByPoint($size);

        return response()->json($data);
    }

    /**
     * Ensures a player exists in the database. If not, it creates them.
     * This is called by the Minecraft server on player join.
     */
    public function ensurePlayerExists(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'uuid' => 'required|string|size:32',
            'username' => 'required|string|max:16',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $data = $validator->validated();
        $cleanUuid = $this->userService->getCleanPlayerUuid($data['uuid']);

        $user = $this->userService->getUserByUuid($cleanUuid);
        $username = $data['username'];

        if ($user) {
            if ($user->name !== $username) {
                $user->name = $username;
                $user->save();

                return response()->json(['status' => 'updated']);
            }

            return response()->json(['status' => 'exists']);
        }

        try {
            $user = $this->userService->createUser($username, $cleanUuid);
            if (! $user->wasRecentlyCreated) {
                return response()->json(['status' => 'exists']);
            }
            Log::info('User created on first join: '.$username);

            return response()->json(['status' => 'created'], Response::HTTP_CREATED);
        } catch (\Exception $e) {
            Log::error("Failed to create user on first join for UUID {$cleanUuid}: ".$e->getMessage());

            return response()->json(['message' => __('api.user.create_failed')], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
