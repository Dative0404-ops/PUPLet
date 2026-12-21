<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_can_register_and_is_signed_in(): void
    {
        Notification::fake();

        $this->fromSpa()
            ->postJson('/api/auth/register', [
                'name' => 'Juan Dela Cruz',
                'email' => 'Juan@PUP.edu.ph',
                'password' => 'Password!2345',
                'password_confirmation' => 'Password!2345',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'juan@pup.edu.ph')
            ->assertJsonPath('data.role', 'student')
            ->assertJsonPath('data.email_verified_at', null);

        $user = User::query()->where('email', 'juan@pup.edu.ph')->sole();

        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_requires_a_unique_email_and_a_confirmed_password(): void
    {
        $existing = User::factory()->create(['email' => 'taken@pup.edu.ph']);

        $this->fromSpa()
            ->postJson('/api/auth/register', [
                'name' => 'Juan',
                'email' => $existing->email,
                'password' => 'short',
                'password_confirmation' => 'different',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_role_and_suspended_at_cannot_be_mass_assigned_at_registration(): void
    {
        $this->fromSpa()
            ->postJson('/api/auth/register', [
                'name' => 'Mallory',
                'email' => 'mallory@pup.edu.ph',
                'password' => 'Password!2345',
                'password_confirmation' => 'Password!2345',
                'role' => 'admin',
                'suspended_at' => now()->toDateTimeString(),
            ])
            ->assertCreated();

        $user = User::query()->where('email', 'mallory@pup.edu.ph')->sole();

        $this->assertFalse($user->isAdmin());
        $this->assertFalse($user->isSuspended());
    }

    public function test_registration_is_rate_limited(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $attempt) {
            $this->fromSpa()
                ->postJson('/api/auth/register', [
                    'name' => "Spammer {$attempt}",
                    'email' => "spam{$attempt}@pup.edu.ph",
                    'password' => 'Password!2345',
                    'password_confirmation' => 'Password!2345',
                ])
                ->assertCreated();
        }

        $this->fromSpa()
            ->postJson('/api/auth/register', [
                'name' => 'Spammer 6',
                'email' => 'spam6@pup.edu.ph',
                'password' => 'Password!2345',
                'password_confirmation' => 'Password!2345',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }
}
