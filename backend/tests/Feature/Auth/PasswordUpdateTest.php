<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_change_their_password(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        $this->fromSpa()
            ->actingAs($user)
            ->putJson('/api/profile/password', [
                'current_password' => 'Password!2345',
                'password' => 'NewPassword!2345',
                'password_confirmation' => 'NewPassword!2345',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'password-updated');

        $this->assertTrue(Hash::check('NewPassword!2345', $user->fresh()->password));
    }

    public function test_the_current_password_must_match(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        $this->fromSpa()
            ->actingAs($user)
            ->putJson('/api/profile/password', [
                'current_password' => 'not-the-password',
                'password' => 'NewPassword!2345',
                'password_confirmation' => 'NewPassword!2345',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('Password!2345', $user->fresh()->password));
    }

    public function test_the_new_password_must_differ_from_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'Password!2345']);

        $this->fromSpa()
            ->actingAs($user)
            ->putJson('/api/profile/password', [
                'current_password' => 'Password!2345',
                'password' => 'Password!2345',
                'password_confirmation' => 'Password!2345',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_a_guest_cannot_change_a_password(): void
    {
        $this->fromSpa()
            ->putJson('/api/profile/password', [
                'current_password' => 'Password!2345',
                'password' => 'NewPassword!2345',
                'password_confirmation' => 'NewPassword!2345',
            ])
            ->assertUnauthorized();
    }
}
