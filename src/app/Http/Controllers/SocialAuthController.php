<?php

namespace App\Http\Controllers;

use App\Mail\ConfirmSocialLoginMailable;
use App\Models\User;
use App\Services\MailService;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialUser;

class SocialAuthController extends Controller
{
    public function __construct(private readonly MailService $mailService)
    {
    }

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        $this->ensureConfigured($provider);
        $request->session()->forget(['social_pending', 'social_login_user']);
        $request->session()->put('social_provider', $provider);
        $request->session()->put('social_language', $request->query('lang') === 'cs' ? 'cs' : 'en');

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $this->ensureConfigured($provider);
        if ($request->session()->pull('social_provider') !== $provider || $request->has('error')) {
            return $this->failure();
        }

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (InvalidStateException | GuzzleException $e) {
            Log::warning('Social sign-in failed', ['provider' => $provider, 'error' => get_class($e)]);
            return $this->failure();
        }

        $id = $socialUser->getId();
        if (!is_string($id) || $id === '' || strlen($id) > 1024) {
            return $this->failure();
        }

        $identity = DB::table('social_identities')
            ->where('provider', $provider)
            ->where('provider_user_hash', hash('sha256', $id))
            ->first();

        if ($identity) {
            return $this->finish($request, User::find($identity->user_id));
        }

        $email = $provider === 'microsoft'
            ? ($socialUser->getRaw()['mail'] ?? $socialUser->getEmail())
            : $socialUser->getEmail();
        if (!is_string($email) || Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255'],
        ])->fails()) {
            return $this->failure();
        }

        $email = mb_strtolower($email);
        $name = trim((string) $socialUser->getName());
        $pending = [
            'provider' => $provider,
            'provider_user_hash' => hash('sha256', $id),
            'email' => $email,
            'name' => mb_substr($name !== '' ? $name : $email, 0, 255),
            'language' => $request->session()->get('social_language') === 'cs' ? 'cs' : 'en',
        ];

        if ($this->hasAuthoritativeEmail($provider, $socialUser, $email)) {
            return $this->finish($request, $this->linkUser($pending));
        }

        $token = bin2hex(random_bytes(32));
        $pending['token_hash'] = hash('sha256', $token);
        $pending['expires_at'] = now()->addMinutes(15)->timestamp;
        $request->session()->regenerate(true);
        $request->session()->put('social_pending', $pending);
        $url = rtrim(config('app.url'), '/') . '/auth/social/confirm?token=' . $token;
        $language = $request->session()->pull('social_language', 'en');
        if (!$this->mailService->send($email, $pending['name'], new ConfirmSocialLoginMailable(
            ucfirst($provider), $url, $language
        ))) {
            $request->session()->forget('social_pending');
            return $this->failure();
        }

        return redirect('/login?social=confirm');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('social_pending');
        $token = $request->query('token');
        if (!is_array($pending) || !is_string($token)
            || ($pending['expires_at'] ?? 0) < now()->timestamp
            || !hash_equals($pending['token_hash'], hash('sha256', $token))) {
            return $this->failure();
        }

        $request->session()->forget('social_pending');
        return $this->finish($request, $this->linkUser($pending));
    }

    public function complete(Request $request): JsonResponse
    {
        $pending = $request->session()->pull('social_login_user');
        if (!is_array($pending) || ($pending['expires_at'] ?? 0) < now()->timestamp) {
            return response()->json(['message' => 'Social sign-in expired.'], 401);
        }

        $user = User::find($pending['id']);
        if (!$user || $user->is_deactivated) {
            return response()->json(['message' => 'Social sign-in is unavailable.'], 403);
        }

        return response()->json([
            'user' => $user->append(['is_location_owner', 'is_season_owner']),
            'is_default_admin_active' => User::whereKey(1)->where('is_deactivated', false)->exists(),
            'token' => $user->createToken('auth_token')->plainTextToken,
        ])->header('Cache-Control', 'no-store');
    }

    private function ensureConfigured(string $provider): void
    {
        abort_unless(in_array($provider, ['google', 'microsoft', 'seznam'], true)
            && filled(config("services.$provider.client_id"))
            && filled(config("services.$provider.client_secret")), 404);
    }

    private function hasAuthoritativeEmail(string $provider, SocialUser $user, string $email): bool
    {
        $raw = $user->getRaw();
        $domain = substr(strrchr($email, '@'), 1);

        return $provider === 'google'
            && ($raw['email_verified'] ?? false) === true
            && ($domain === 'gmail.com' || (isset($raw['hd']) && strtolower($raw['hd']) === $domain));
    }

    private function linkUser(array $pending): ?User
    {
        return DB::transaction(function () use ($pending) {
            $identity = DB::table('social_identities')->where('provider', $pending['provider'])
                ->where('provider_user_hash', $pending['provider_user_hash'])->first();
            if ($identity) {
                return User::find($identity->user_id);
            }

            $matches = User::whereRaw('LOWER(email) = ?', [$pending['email']])->limit(2)->get();
            if ($matches->count() > 1) {
                Log::warning('Social sign-in cannot match an ambiguous email address');
                return null;
            }

            $user = $matches->first();
            if ($user?->is_deactivated) {
                return null;
            }
            if (!$user) {
                $user = new User([
                    'name' => $pending['name'],
                    'email' => $pending['email'],
                    'language' => $pending['language'],
                ]);
                $user->password = null;
                $user->is_admin = !User::exists();
            }
            if (!$user->isEmailVerified()) {
                $user->email_verified_at = now();
                $user->email_verification_token = null;
            }
            $user->save();
            DB::table('social_identities')->insert([
                'user_id' => $user->id,
                'provider' => $pending['provider'],
                'provider_user_hash' => $pending['provider_user_hash'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $user;
        });
    }

    private function finish(Request $request, ?User $user): RedirectResponse
    {
        if (!$user || $user->is_deactivated) {
            return $this->failure();
        }
        $request->session()->regenerate(true);
        $request->session()->put('social_login_user', [
            'id' => $user->id,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        return redirect('/social-callback')->header('Cache-Control', 'no-store');
    }

    private function failure(): RedirectResponse
    {
        return redirect('/login?social=failed')->header('Cache-Control', 'no-store');
    }
}
