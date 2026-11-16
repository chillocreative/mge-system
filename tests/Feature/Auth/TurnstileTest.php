<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cloudflare Turnstile gates the public sign-in / sign-up endpoints. The token is checked
 * with Cloudflare before the controller (and so before credentials) runs, and anything
 * other than an explicit "success" is refused.
 */
class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const PASSWORD = 'Str0ng-Passw0rd!x';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'turnstile.enabled' => null,
            'turnstile.site_key' => 'test-site-key',
            'turnstile.secret_key' => 'test-secret-key',
        ]);
    }

    private function user(): User
    {
        return User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'turnstile-'.uniqid().'@mge-eng.com',
            'password' => bcrypt(self::PASSWORD),
            'status' => 'active',
        ]);
    }

    private function cloudflareSays(bool $success, array $errorCodes = []): void
    {
        Http::fake([self::VERIFY_URL => Http::response(['success' => $success, 'error-codes' => $errorCodes])]);
    }

    public function test_login_without_a_token_is_refused_before_credentials_are_checked(): void
    {
        Http::fake();
        $user = $this->user();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-on-purpose'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('turnstile')
            // Credentials were never looked at, so no "incorrect credentials" answer leaks out.
            ->assertJsonMissingValidationErrors('email');

        Http::assertNothingSent();
    }

    public function test_the_token_secret_and_visitor_ip_are_sent_to_cloudflare_and_a_pass_reaches_the_credential_check(): void
    {
        $this->cloudflareSays(true);
        $user = $this->user();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-on-purpose', 'cf-turnstile-response' => 'good-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email')
            ->assertJsonMissingValidationErrors('turnstile');

        Http::assertSent(fn (Request $request) => $request->url() === self::VERIFY_URL
            && $request['secret'] === 'test-secret-key'
            && $request['response'] === 'good-token'
            && $request['remoteip'] === '203.0.113.9');
    }

    public function test_native_app_token_login_succeeds_with_a_valid_token(): void
    {
        $this->cloudflareSays(true);
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD, 'cf-turnstile-response' => 'good-token'])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_a_token_cloudflare_rejects_is_refused(): void
    {
        $this->cloudflareSays(false, ['invalid-input-response']);
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD, 'cf-turnstile-response' => 'forged'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('turnstile');
    }

    public function test_a_token_that_was_already_used_is_refused(): void
    {
        $this->cloudflareSays(false, ['timeout-or-duplicate']);
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD, 'cf-turnstile-response' => 'used-token'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The security check failed or expired. Please try again.');
    }

    public function test_an_oversized_token_is_refused_without_calling_cloudflare(): void
    {
        Http::fake();

        $this->postJson('/api/login', ['email' => 'a@b.co', 'password' => 'x', 'cf-turnstile-response' => str_repeat('a', 2049)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('turnstile');

        Http::assertNothingSent();
    }

    public function test_it_fails_closed_and_logs_when_cloudflare_cannot_be_reached(): void
    {
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD, 'cf-turnstile-response' => 'good-token'])
            ->assertStatus(503)
            ->assertJsonPath('success', false);

        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'Turnstile siteverify request failed'))->once();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_it_fails_closed_when_cloudflare_answers_with_a_server_error(): void
    {
        Http::fake([self::VERIFY_URL => Http::response('Bad gateway', 502)]);

        $this->postJson('/api/login', ['email' => 'a@b.co', 'password' => 'x', 'cf-turnstile-response' => 'good-token'])
            ->assertStatus(503);
    }

    public function test_it_fails_closed_when_cloudflare_answers_with_something_unexpected(): void
    {
        Http::fake([self::VERIFY_URL => Http::response('<html>not json</html>', 200)]);

        $this->postJson('/api/login', ['email' => 'a@b.co', 'password' => 'x', 'cf-turnstile-response' => 'good-token'])
            ->assertStatus(503);
    }

    public function test_a_wrong_secret_key_is_reported_as_unavailable_not_as_a_failed_visitor(): void
    {
        Log::spy();
        $this->cloudflareSays(false, ['invalid-input-secret']);

        $this->postJson('/api/login', ['email' => 'a@b.co', 'password' => 'x', 'cf-turnstile-response' => 'good-token'])
            ->assertStatus(503);

        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'invalid-input-secret'))->once();
    }

    /** @return array<string, array{0: string, 1: array<string, string>}> */
    public static function protectedEndpoints(): array
    {
        return [
            'web login' => ['/api/login', ['email' => 'a@b.co', 'password' => 'x']],
            'web register' => ['/api/register', ['full_name' => 'New Person', 'email' => 'new@mge-eng.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]],
            'forgot password' => ['/api/forgot-password', ['email' => 'a@b.co']],
            'native login' => ['/api/auth/login', ['email' => 'a@b.co', 'password' => 'x']],
            'native register' => ['/api/auth/register', ['full_name' => 'New Person', 'email' => 'new@mge-eng.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]],
        ];
    }

    #[DataProvider('protectedEndpoints')]
    public function test_every_public_entry_point_requires_a_token(string $uri, array $payload): void
    {
        Http::fake();

        $this->postJson($uri, $payload)->assertUnprocessable()->assertJsonValidationErrors('turnstile');

        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_and_forgot_password_go_through_with_a_valid_token(): void
    {
        $this->cloudflareSays(true);

        $this->postJson('/api/register', ['full_name' => 'New Person', 'email' => 'new@mge-eng.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'cf-turnstile-response' => 'good-token'])
            ->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'new@mge-eng.com']);

        $this->postJson('/api/forgot-password', ['email' => 'new@mge-eng.com', 'cf-turnstile-response' => 'good-token'])
            ->assertOk();
    }

    public function test_password_reset_with_the_emailed_token_is_not_gated(): void
    {
        Http::fake();

        $this->postJson('/api/reset-password', ['email' => 'a@b.co', 'token' => 'x', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertJsonMissingValidationErrors('turnstile');

        Http::assertNothingSent();
    }

    public function test_nothing_is_checked_while_no_keys_are_configured(): void
    {
        Http::fake();
        config(['turnstile.enabled' => null, 'turnstile.secret_key' => null, 'turnstile.site_key' => null]);
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_it_can_be_switched_off_on_purpose_even_with_keys_present(): void
    {
        Http::fake();
        config(['turnstile.enabled' => false]);
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_switched_on_without_a_secret_key_refuses_everything(): void
    {
        Log::spy();
        Http::fake();
        config(['turnstile.enabled' => true, 'turnstile.secret_key' => null]);
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD, 'cf-turnstile-response' => 'good-token'])
            ->assertStatus(503);

        Http::assertNothingSent();
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'TURNSTILE_SECRET_KEY'))->once();
    }

    /** @return array<string, array{0: mixed, 1: ?string, 2: bool}> */
    public static function enabledMatrix(): array
    {
        return [
            'unset flag, secret present' => [null, 'secret', true],
            'unset flag, no secret' => [null, null, false],
            'unset flag, blank secret' => [null, '', false],
            'off, secret present' => [false, 'secret', false],
            'on, no secret' => [true, null, true],
            'on, secret present' => [true, 'secret', true],
            '"false" string' => ['false', 'secret', false],
            '"true" string' => ['true', null, true],
        ];
    }

    #[DataProvider('enabledMatrix')]
    public function test_the_check_is_active_exactly_when_it_should_be(mixed $flag, ?string $secret, bool $expected): void
    {
        config(['turnstile.enabled' => $flag, 'turnstile.secret_key' => $secret]);

        $this->assertSame($expected, app(TurnstileVerifier::class)->enabled());
    }

    public function test_the_page_carries_the_public_site_key_and_never_the_secret(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertSee('<meta name="turnstile-site-key" content="test-site-key">', false)
            ->assertDontSee('test-secret-key');
    }

    public function test_the_page_has_no_widget_key_while_the_check_is_off(): void
    {
        $this->withoutVite();
        config(['turnstile.enabled' => false]);

        $this->get('/login')->assertOk()->assertDontSee('turnstile-site-key');
    }
}
