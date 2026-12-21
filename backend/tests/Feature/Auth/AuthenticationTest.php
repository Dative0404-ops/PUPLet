<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_sign_in(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        $this->fromSpa()
            ->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'Password!2345',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', 'student');

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_email_is_matched_case_insensitively(): void
    {
        $user = User::factory()->create([
            'email' => 'juan@pup.edu.ph',
            'password' => 'Password!2345',
        ]);

        $this->fromSpa()
            ->postJson('/api/auth/login', [
                'email' => 'JUAN@PUP.EDU.PH',
                'password' => 'Password!2345',
            ])
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        $this->fromSpa()
            ->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'not-the-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_a_suspended_user_cannot_sign_in(): void
    {
        $user = User::factory()->suspended()->create(['password' => 'Password!2345']);

        $this->fromSpa()
            ->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'Password!2345',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_sign_in_is_rate_limited_per_account(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        foreach (range(1, 5) as $ignored) {
            $this->fromSpa()
                ->postJson('/api/auth/login', [
                    'email' => $user->email,
                    'password' => 'wrong-password',
                ])
                ->assertUnprocessable();
        }

        // A correct password does not get a free pass once the limit is spent.
        $this->fromSpa()
            ->postJson('/api/auth/login', [
                'email' => $user->email,
                'password' => 'Password!2345',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertGuest();
    }

    public function test_a_signed_in_user_can_sign_out(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        // `auth:sanctum` repoints the default guard at `sanctum` for the rest of
        // the process, and that guard memoizes the user it resolved. The guard
        // that actually owns the SPA session — and the one logout must clear —
        // is `web`, so assert against it explicitly.
        $this->assertGuest('web');
    }

    public function test_a_guest_cannot_sign_out(): void
    {
        $this->fromSpa()->postJson('/api/auth/logout')->assertUnauthorized();
    }
}
