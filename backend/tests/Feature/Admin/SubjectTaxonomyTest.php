<?php

namespace Tests\Feature\Admin;

use App\Enums\SubjectCategory;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectTaxonomyTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_list_subjects_with_their_topics(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->genEd()->create(['code' => 'GENED-ENG', 'name' => 'English']);
        Topic::factory()->for($subject)->create(['name' => 'Grammar and Usage']);

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/subjects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'GENED-ENG')
            ->assertJsonPath('data.0.category', SubjectCategory::GenEd->value)
            ->assertJsonCount(1, 'data.0.topics')
            ->assertJsonPath('data.0.topics.0.name', 'Grammar and Usage');
    }

    public function test_a_student_cannot_list_the_taxonomy(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/subjects')->assertForbidden();
    }

    public function test_a_guest_cannot_list_the_taxonomy(): void
    {
        $this->fromSpa()->getJson('/api/admin/subjects')->assertUnauthorized();
    }
}
