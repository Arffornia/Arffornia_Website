<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Collection;

use Arffornia\MinecraftOauth\MinecraftOauth;
use Arffornia\MinecraftOauth\Exceptions\MinecraftOauthException;
use GuzzleHttp\Exception\GuzzleException;

class UserService
{
    private UserRepository $repository;

    public function __construct(UserRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Format the player uuid
     *
     * @param string $uuid
     * @return string
     */
    public function getCleanPlayerUuid(string $uuid)
    {
        return str_replace('-', '', $uuid);
    }

    /**
     * Get user by name
     *
     * @param  string  $name
     * @return User
     */
    public function getUserByName(string $name)
    {
        return $this->repository->getUserByName($name);
    }

    /** @return array<string, string> */
    public function uuidsByNameInProgression(int $progressionId): array
    {
        return $this->repository->uuidsByNameInProgression($progressionId);
    }

    /**
     * Get user by uuid
     *
     * @param  string  $uuid
     * @return User|null
     */
    public function getUserByUuid(string $uuid)
    {
        return $this->repository->getUserByUuid($uuid);
    }

    /**
     * Get size top voters
     *
     * @param integer $size
     * @return Collection<User>
     */
    public function getTopVoters(int $size)
    {
        $size = min(max(0, $size), 25);
        return $this->repository->getTopVoters($size);
    }

    /**
     * Get size user by progress points
     *
     * @param integer $size
     * @return Collection<User>
     */
    public function getTopUsersByPoint(int $size)
    {
        $size = min(max(0, $size), 25);
        return $this->repository->getTopUsersByPoint($size);
    }

    /**
     * Create a new user, and return it
     *
     * @param string $name
     * @param string $uuid
     * @return User
     */
    public function createUser(string $name, string $uuid)
    {
        return $this->repository->createUser($name, $uuid);
    }

    /**
     * Session key holding the OAuth `state` value of the pending Microsoft login.
     */
    public const OAUTH_STATE_SESSION_KEY = 'ms_oauth_state';

    /**
     * Generate the Microsoft login redirect URL.
     *
     * A random `state` value is stored in the session and must come back unchanged
     * on the callback (see isValidOAuthState).
     *
     * @return string
     */
    public function getMsAuthRedirectUrl()
    {
        $state = Str::random(40);
        session()->put(self::OAUTH_STATE_SESSION_KEY, $state);

        $query = http_build_query([
            'client_id' => config('app.azure.oauth.client.id'),
            'response_type' => 'code',
            'redirect_uri' => config('app.azure.oauth.redirect_uri'),
            'scope' => 'XboxLive.signin offline_access',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return "https://login.live.com/oauth20_authorize.srf?$query";
    }

    /**
     * Check the `state` returned by Microsoft against the one stored in the session.
     * The stored value is consumed, so a state can only be used once.
     *
     * @param mixed $state
     * @return bool
     */
    public function isValidOAuthState($state): bool
    {
        $expected = session()->pull(self::OAUTH_STATE_SESSION_KEY);

        return is_string($expected) && is_string($state) && hash_equals($expected, $state);
    }

    /**
     * Get an User with MS OAuth UI Flow
     *
     * @param string $code Authorization code returned by Microsoft
     * @return User
     *
     * @throws MinecraftOauthException
     * @throws GuzzleException
     */
    public function getUserFromMsAuthCallback(string $code)
    {
        $clientId = config('app.azure.oauth.client.id');
        $redirectUri = config('app.azure.oauth.redirect_uri');
        $clientSecret = urlencode(config('app.azure.oauth.client.secret'));

        // The library writes the code into a form body without encoding it.
        $profile = app(MinecraftOauth::class)->fetchProfileWithOAuthUI(
            $clientId,
            $clientSecret,
            urlencode($code),
            $redirectUri,
        );

        $user = $this->getUserFromMCProfile($profile);

        // Login
        auth()->login($user);

        return $user;
    }

    /**
     * Get an User with a MS access token
     *
     * @param mixed $access_token
     * @return User
     *
     * @throws MinecraftOauthException
     */
    public function getUserWithAccessToken($access_token)
    {
        $profile = app(MinecraftOauth::class)->fetchProfileWithAccessToken(
            $access_token
        );

        return $this->getUserFromMCProfile($profile);
    }

    private function getUserFromMCProfile($profile)
    {

        $cleanUuid = $this->getCleanPlayerUuid($profile->uuid());
        $user = $this->getUserByUuid($cleanUuid);

        if (!$user) {
            // register new player
            $user =  $this->repository->createUser($profile->username(), $cleanUuid);
        }

        if ($user->name !== $profile->username()) {
            $user->name = $profile->username();
            $user->save();
        }

        return $user;
    }

    /** Whether the player appears on the home page podiums and streak board; returns the stored value. */
    public function setShowInRankings(User $user, bool $show): bool
    {
        $user->forceFill(['show_in_rankings' => $show])->save();
        \Illuminate\Support\Facades\Cache::forget(HomeService::RANKINGS_CACHE_KEY);

        return $user->show_in_rankings;
    }

    public function setShowOnline(User $user, bool $show): bool
    {
        $user->forceFill(['show_online' => $show])->save();

        return $user->show_online;
    }
}
