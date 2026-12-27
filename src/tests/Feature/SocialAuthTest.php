<?php

namespace Tests\Feature;

use App\Mail\ConfirmSocialLoginMailable;
use App\Models\User;
use App\Services\MailService;
use App\Socialite\SeznamProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;

class SocialAuthTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__ . '/../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $this->mockConsoleOutput = false;

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['google', 'microsoft', 'seznam'] as $provider) {
            config(["services.$provider.client_id" => 'test-id', "services.$provider.client_secret" => 'test-secret']);
        }
    }

    public function test_google_creates_a_passwordless_user_and_completes_only_once(): void
    {
        Socialite::fake('google', SocialUser::fake([
            'id' => 'google-123', 'name' => 'New User', 'email' => 'new@gmail.com', 'email_verified' => true,
        ]));

        $this->withSession(['social_provider' => 'google'])
            ->get('/auth/google/callback')->assertRedirect('/social-callback');
        $user = User::where('email', 'new@gmail.com')->firstOrFail();
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->is_admin);
        $this->assertDatabaseHas('social_identities', ['provider' => 'google', 'user_id' => $user->id]);
        $this->postJson('/auth/social/complete')->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonStructure(['token']);
        $this->postJson('/auth/social/complete')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'new@gmail.com', 'password' => 'password'])->assertUnauthorized();
    }

    public function test_verified_google_email_matches_existing_user_without_changing_password_or_roles(): void
    {
        $user = User::create(['name' => 'Existing', 'email' => 'Existing@Gmail.com', 'password' => 'password']);
        $user->forceFill(['is_admin' => true])->save();
        $password = $user->password;
        Socialite::fake('google', SocialUser::fake([
            'id' => 'google-existing', 'email' => 'existing@gmail.com', 'email_verified' => true,
        ]));

        $this->withSession(['social_provider' => 'google'])->get('/auth/google/callback')->assertRedirect('/social-callback');
        $this->postJson('/auth/social/complete')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->assertSame($password, $user->fresh()->password);
        $this->assertTrue($user->fresh()->is_admin);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['existing@gmail.com'])->count());
    }

    public function test_unverified_provider_requires_same_browser_confirmation_then_links_identity(): void
    {
        $user = User::create(['name' => 'Existing', 'email' => 'person@example.test', 'password' => 'password']);
        $mail = new class extends MailService {
            public ?ConfirmSocialLoginMailable $message = null;
            public function send(string $recipientEmail, string $recipientName, Mailable $mailable): bool
            {
                $this->message = $mailable;
                return true;
            }
        };
        $this->app->instance(MailService::class, $mail);
        Socialite::fake('microsoft', SocialUser::fake([
            'id' => 'ms-123', 'email' => 'person@example.test',
        ]));

        $this->withSession(['social_provider' => 'microsoft', 'social_language' => 'cs'])
            ->get('/auth/microsoft/callback')->assertRedirect('/login?social=confirm');
        $this->assertInstanceOf(ConfirmSocialLoginMailable::class, $mail->message);
        $this->assertSame('cs', $mail->message->language);
        $this->assertDatabaseCount('social_identities', 0);
        $this->postJson('/auth/social/complete')->assertUnauthorized();
        parse_str(parse_url($mail->message->confirmationUrl, PHP_URL_QUERY), $query);
        $this->get('/auth/social/confirm?token=wrong')->assertRedirect('/login?social=failed');
        $this->get('/auth/social/confirm?token=' . $query['token'])->assertRedirect('/social-callback');
        $this->postJson('/auth/social/complete')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->get('/auth/social/confirm?token=' . $query['token'])->assertRedirect('/login?social=failed');

        Socialite::fake('microsoft', SocialUser::fake([
            'id' => 'ms-123', 'email' => 'changed@example.test',
        ]));
        $this->withSession(['social_provider' => 'microsoft'])
            ->get('/auth/microsoft/callback')->assertRedirect('/social-callback');
        $this->postJson('/auth/social/complete')->assertOk()->assertJsonPath('user.id', $user->id);
        $this->assertDatabaseCount('social_identities', 1);
    }

    public function test_untrusted_email_needs_confirmation_and_expired_confirmation_cannot_link(): void
    {
        $mail = new class extends MailService {
            public ?ConfirmSocialLoginMailable $message = null;
            public function send(string $recipientEmail, string $recipientName, Mailable $mailable): bool
            {
                $this->message = $mailable;
                return true;
            }
        };
        $this->app->instance(MailService::class, $mail);
        Socialite::fake('google', SocialUser::fake([
            'id' => 'google-external', 'email' => 'external@example.test', 'email_verified' => true,
        ]));
        $this->withSession(['social_provider' => 'google'])->get('/auth/google/callback')
            ->assertRedirect('/login?social=confirm');
        parse_str(parse_url($mail->message->confirmationUrl, PHP_URL_QUERY), $query);
        $this->travel(16)->minutes();
        $this->get('/auth/social/confirm?token=' . $query['token'])->assertRedirect('/login?social=failed');
        $this->assertDatabaseMissing('users', ['email' => 'external@example.test']);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_deactivated_user_and_invalid_oauth_state_cannot_sign_in(): void
    {
        $user = User::create(['name' => 'Disabled', 'email' => 'disabled@gmail.com', 'password' => 'password']);
        $user->forceFill(['is_deactivated' => true])->save();
        Socialite::fake('google', SocialUser::fake([
            'id' => 'disabled-id', 'email' => 'disabled@gmail.com', 'email_verified' => true,
        ]));
        $this->withSession(['social_provider' => 'google'])->get('/auth/google/callback')->assertRedirect('/login?social=failed');
        $this->assertDatabaseCount('social_identities', 0);
        $this->postJson('/auth/social/complete')->assertUnauthorized();
    }

    public function test_real_provider_rejects_bad_state_and_unknown_provider_is_unavailable(): void
    {
        $this->withSession(['social_provider' => 'google', 'state' => 'correct'])
            ->get('/auth/google/callback?state=incorrect&code=unused')->assertRedirect('/login?social=failed');
        $this->get('/auth/unknown/redirect')->assertNotFound();
        $this->assertSame(0, DB::table('social_identities')->count());
    }

    public function test_real_providers_redirect_with_oauth_state_and_the_expected_scopes(): void
    {
        foreach ([
            'google' => ['accounts.google.com', 'email'],
            'microsoft' => ['login.microsoftonline.com', 'User.Read'],
            'seznam' => ['login.seznam.cz', 'identity'],
        ] as $provider => [$host, $scope]) {
            $response = $this->get("/auth/$provider/redirect");
            $response->assertRedirect();
            $url = $response->headers->get('Location');
            $this->assertSame($host, parse_url($url, PHP_URL_HOST));
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            $this->assertNotEmpty($query['state']);
            $this->assertStringContainsString($scope, $query['scope']);
            $this->assertStringEndsWith("/auth/$provider/callback", $query['redirect_uri']);
        }
    }

    public function test_seznam_confirmation_creates_a_passwordless_user(): void
    {
        $mail = new class extends MailService {
            public ?ConfirmSocialLoginMailable $message = null;
            public function send(string $recipientEmail, string $recipientName, Mailable $mailable): bool
            {
                $this->message = $mailable;
                return true;
            }
        };
        $this->app->instance(MailService::class, $mail);
        Socialite::fake('seznam', SocialUser::fake([
            'id' => 'seznam-123', 'name' => 'New Grower', 'email' => 'new@example.test',
        ]));
        $this->withSession(['social_provider' => 'seznam', 'social_language' => 'cs'])->get('/auth/seznam/callback')
            ->assertRedirect('/login?social=confirm');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
        parse_str(parse_url($mail->message->confirmationUrl, PHP_URL_QUERY), $query);
        $this->get('/auth/social/confirm?token=' . $query['token'])->assertRedirect('/social-callback');
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('cs', $user->language);
        $this->postJson('/auth/social/complete')->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_seznam_provider_exchanges_code_and_maps_identity(): void
    {
        $request = Request::create('/auth/seznam/callback?state=valid&code=code');
        $session = $this->app['session.store'];
        $session->start();
        $session->put('state', 'valid');
        $request->setLaravelSession($session);
        $handler = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'provider-token'])),
            new Response(200, [], json_encode([
                'oauth_user_id' => 'seznam-id', 'email' => 'grower@example.test',
                'firstname' => 'First', 'lastname' => 'Last',
            ])),
        ]);
        $provider = new SeznamProvider($request, 'client', 'secret', 'https://example.test/auth/seznam/callback');
        $provider->setHttpClient(new Client(['handler' => HandlerStack::create($handler)]));
        $user = $provider->user();
        $this->assertSame('seznam-id', $user->getId());
        $this->assertSame('grower@example.test', $user->getEmail());
        $this->assertSame('First Last', $user->getName());
    }

    public function test_confirmation_email_failure_cannot_create_or_link_an_account(): void
    {
        $this->app->instance(MailService::class, new class extends MailService {
            public function send(string $recipientEmail, string $recipientName, Mailable $mailable): bool
            {
                return false;
            }
        });
        Socialite::fake('seznam', SocialUser::fake(['id' => 'seznam-123', 'email' => 'new@example.test']));
        $this->withSession(['social_provider' => 'seznam'])->get('/auth/seznam/callback')
            ->assertRedirect('/login?social=failed');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
        $this->assertDatabaseCount('social_identities', 0);
    }

    public function test_previously_linked_deactivated_user_cannot_sign_in(): void
    {
        $user = User::create(['name' => 'Disabled', 'email' => 'disabled@example.test', 'password' => 'password']);
        $user->forceFill(['is_deactivated' => true])->save();
        DB::table('social_identities')->insert([
            'user_id' => $user->id, 'provider' => 'microsoft',
            'provider_user_hash' => hash('sha256', 'ms-disabled'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Socialite::fake('microsoft', SocialUser::fake(['id' => 'ms-disabled']));
        $this->withSession(['social_provider' => 'microsoft'])->get('/auth/microsoft/callback')
            ->assertRedirect('/login?social=failed');
        $this->postJson('/auth/social/complete')->assertUnauthorized();
    }
}
