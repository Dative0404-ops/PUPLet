<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reset_link_is_emailed_to_a_known_address(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('status', 'We have emailed your password reset link.');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_an_unknown_address_is_reported_as_a_validation_error(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@pup.edu.ph'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        Notification::assertNothingSent();
    }

    public function test_the_reset_link_points_at_the_spa(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use ($user): bool {
                $url = $notification->toMail($user)->actionUrl;
                $query = [];
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                $this->assertStringStartsWith((string) config('app.frontend_url').'/reset-password?', $url);
                $this->assertSame($user->email, $query['email'] ?? null);
                $this->assertNotEmpty($query['token'] ?? null);

                return true;
            },
        );
    }

    public function test_a_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword!2345',
            'password_confirmation' => 'NewPassword!2345',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword!2345', $user->fresh()->password));
    }

    public function test_an_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/auth/reset-password', [
            'token' => 'not-a-real-token',
            'email' => $user->email,
            'password' => 'NewPassword!2345',
            'password_confirmation' => 'NewPassword!2345',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        // `throttle` in config/auth.php makes the first four attempts hit the
        // broker's own "Please wait before retrying." — the route limiter is
        // what eventually answers 429.
        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/auth/forgot-password', ['email' => $user->email]);
        }

        $this->postJson('/api/auth/forgot-password', ['email' => $user->email])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_reset_password_is_rate_limited(): void
    {
        $user = User::factory()->create();

        $payload = [
            'token' => 'not-a-real-token',
            'email' => $user->email,
            'password' => 'NewPassword!2345',
            'password_confirmation' => 'NewPassword!2345',
        ];

        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/auth/reset-password', $payload)->assertUnprocessable();
        }

        $this->postJson('/api/auth/reset-password', $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }
}
