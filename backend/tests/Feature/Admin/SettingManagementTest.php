<?php

namespace Tests\Feature\Admin;

use App\Models\AiUsageLog;
use App\Models\Question;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SettingManagementTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Reading and writing the registry
    |--------------------------------------------------------------------------
    */

    public function test_an_admin_can_read_the_registry(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'registration.enabled')
            ->assertJsonPath('data.0.value', true)
            ->assertJsonFragment(['key' => 'exam.default_passing_percentage', 'value' => 75]);
    }

    public function test_a_student_cannot_read_the_registry(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/settings')->assertForbidden();
    }

    public function test_a_guest_cannot_reach_the_registry(): void
    {
        $this->fromSpa()->getJson('/api/admin/settings')->assertUnauthorized();
        $this->fromSpa()->patchJson('/api/admin/settings', ['registration.enabled' => false])->assertUnauthorized();
    }

    public function test_an_admin_can_change_a_setting(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson('/api/admin/settings', ['exam.default_passing_percentage' => 60])
            ->assertOk()
            ->assertJsonFragment(['key' => 'exam.default_passing_percentage', 'value' => 60]);

        $this->assertSame(60, app(SettingService::class)->get('exam.default_passing_percentage'));
        $this->assertDatabaseHas('settings', [
            'key' => 'exam.default_passing_percentage',
            'value' => '60',
        ]);
    }

    public function test_a_value_is_validated_against_its_declared_type(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson('/api/admin/settings', ['exam.default_passing_percentage' => 150])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exam.default_passing_percentage');
    }

    public function test_an_unknown_key_is_ignored_rather_than_written(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson('/api/admin/settings', ['bogus.key' => 'whatever'])
            ->assertOk();

        $this->assertDatabaseMissing('settings', ['key' => 'bogus.key']);
    }

    /*
    |--------------------------------------------------------------------------
    | The settings the platform actually obeys
    |--------------------------------------------------------------------------
    */

    public function test_registration_is_refused_when_the_toggle_is_off(): void
    {
        Notification::fake();
        app(SettingService::class)->put(['registration.enabled' => false]);

        $this->fromSpa()
            ->postJson('/api/auth/register', [
                'name' => 'Juan Dela Cruz',
                'email' => 'juan@pup.edu.ph',
                'password' => 'Password!2345',
                'password_confirmation' => 'Password!2345',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'juan@pup.edu.ph']);
    }

    public function test_registration_is_open_by_default(): void
    {
        Notification::fake();

        $this->fromSpa()
            ->postJson('/api/auth/register', [
                'name' => 'Juan Dela Cruz',
                'email' => 'juan@pup.edu.ph',
                'password' => 'Password!2345',
                'password_confirmation' => 'Password!2345',
            ])
            ->assertCreated();
    }

    public function test_the_default_pass_mark_applies_to_a_new_practice_blueprint(): void
    {
        $student = User::factory()->create();
        app(SettingService::class)->put(['exam.default_passing_percentage' => 60]);

        $this->fromSpa()
            ->actingAs($student)
            ->postJson('/api/exams', [
                'title' => 'My drill',
                'question_count' => 10,
            ])
            ->assertCreated()
            ->assertJsonPath('data.passing_percentage', 60);
    }

    public function test_ai_calls_are_refused_once_the_monthly_cap_is_reached(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();

        app(SettingService::class)->put(['ai.monthly_cost_cap_usd' => 1.00]);
        AiUsageLog::factory()->create(['cost_usd' => 2.00]);

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/questions/{$question->id}/verifications")
            ->assertStatus(429);

        Queue::assertNothingPushed();
    }

    public function test_ai_calls_proceed_while_under_the_cap(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $question = Question::factory()->create();

        app(SettingService::class)->put(['ai.monthly_cost_cap_usd' => 5.00]);
        AiUsageLog::factory()->create(['cost_usd' => 0.50]);

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/questions/{$question->id}/verifications")
            ->assertStatus(202);
    }
}
