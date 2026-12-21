<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_update_their_name_and_keep_their_email(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->patchJson('/api/profile', ['name' => 'Juan P. Dela Cruz', 'email' => $user->email])
            ->assertOk()
            ->assertJsonPath('data.name', 'Juan P. Dela Cruz')
            ->assertJsonPath('data.email', $user->email);

        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_changing_the_email_requires_verification_again(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->patchJson('/api/profile', ['name' => $user->name, 'email' => 'juan.nueva@pup.edu.ph'])
            ->assertOk()
            ->assertJsonPath('data.email', 'juan.nueva@pup.edu.ph')
            ->assertJsonPath('data.email_verified_at', null);

        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_the_email_must_not_belong_to_another_account(): void
    {
        $other = User::factory()->create(['email' => 'taken@pup.edu.ph']);
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->patchJson('/api/profile', ['name' => $user->name, 'email' => $other->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_the_role_cannot_be_changed_through_the_profile_endpoint(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->patchJson('/api/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'admin',
            ])
            ->assertOk();

        $this->assertFalse($user->fresh()->isAdmin());
    }

    public function test_a_guest_cannot_update_a_profile(): void
    {
        $this->fromSpa()
            ->patchJson('/api/profile', ['name' => 'Nobody', 'email' => 'nobody@pup.edu.ph'])
            ->assertUnauthorized();
    }
}
