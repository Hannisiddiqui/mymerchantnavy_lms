<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\Enrollment;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoubtsModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_doubts_meta_and_creation_and_reply_flow(): void
    {
        // 1. Create a student with an active enrolled course, subject, and chapter
        $student = User::factory()->create([
            'email' => 'teststudent_' . uniqid() . '@example.com',
            'name' => 'Aditya Verma',
            'is_preview' => true,
        ]);

        $course = Course::create([
            'title' => 'IMU-CET Comprehensive Course',
            'slug' => 'imu-cet-comprehensive-' . uniqid(),
            'is_active' => true,
        ]);

        Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'assigned_at' => now(),
            'purchase_date' => now(),
            'expires_at' => now()->addMonths(6),
        ]);

        $subject = Subject::create([
            'course_id' => $course->id,
            'title' => 'Physics',
        ]);

        $chapter = Chapter::create([
            'subject_id' => $subject->id,
            'title' => 'Kinematics & Dynamics',
            'position' => 1,
        ]);

        // 2. Test GET /api/v1/doubts/meta as authenticated student
        $response = $this->actingAs($student, 'sanctum')->getJson('/api/v1/doubts/meta');
        $response->assertStatus(200);
        $response->assertJsonPath('data.courses.0.id', $course->id);
        $response->assertJsonPath('data.courses.0.subjects.0.id', $subject->id);
        $response->assertJsonPath('data.courses.0.subjects.0.topics.0.id', $chapter->id);
        $response->assertJsonPath('data.courses.0.subjects.0.topics.0.formatted_name', '01 - Kinematics & Dynamics');

        // 3. Test POST /api/v1/doubts (raising a doubt)
        $createResponse = $this->actingAs($student, 'sanctum')->postJson('/api/v1/doubts', [
            'course_id' => $course->id,
            'subject_id' => $subject->id,
            'topic_id' => $chapter->id,
            'question_text' => 'Why does velocity remain constant in uniform motion?',
        ]);

        $createResponse->assertStatus(201);
        $doubtId = $createResponse->json('data.id');
        $this->assertNotNull($doubtId);
        $this->assertEquals('open', $createResponse->json('data.status'));
        $this->assertEquals('01 - Kinematics & Dynamics', $createResponse->json('data.formatted_topic'));

        // 4. Test GET /api/v1/doubts (listing student doubts)
        $listResponse = $this->actingAs($student, 'sanctum')->getJson('/api/v1/doubts');
        $listResponse->assertStatus(200);
        $this->assertCount(1, $listResponse->json('data'));

        // 5. Simulate Admin Reply
        $admin = Admin::first() ?? Admin::create([
            'name' => 'Faculty Admin',
            'email' => 'faculty_' . uniqid() . '@mymerchantnavy.com',
            'password' => bcrypt('password'),
            'role' => \App\Enums\AdminRole::Admin,
        ]);

        $doubt = Doubt::find($doubtId);
        $this->assertNotNull($doubt);

        DoubtReply::create([
            'doubt_id' => $doubt->id,
            'sender_id' => $admin->id,
            'sender_role' => 'admin',
            'message' => 'Because net force acting on the body is zero as per Newton first law.',
        ]);

        $doubt->update([
            'status' => 'answered',
            'replied_by_admin_id' => $admin->id,
            'replied_at' => now(),
        ]);

        $this->assertEquals('answered', $doubt->fresh()->status);

        // 6. Test student follow-up reply POST /api/v1/doubts/{id}/reply
        $replyResponse = $this->actingAs($student, 'sanctum')->postJson("/api/v1/doubts/{$doubtId}/reply", [
            'message' => 'Understood! Does this also apply in projectile motion at peak height?',
        ]);

        $replyResponse->assertStatus(201);
        $this->assertEquals('student', $replyResponse->json('data.sender_role'));

        // Doubt status should revert to open so faculty sees the follow-up
        $this->assertEquals('open', $doubt->fresh()->status);
        $this->assertEquals(2, $doubt->fresh()->replies()->count());

        // Clean up test records
        $doubt->replies()->delete();
        $doubt->delete();
        $chapter->delete();
        $subject->delete();
        $student->enrollments()->delete();
        $course->delete();
        $student->delete();
    }

    public function test_beta_toggle_disables_access_safely(): void
    {
        $student = User::factory()->create([
            'email' => 'teststudent_beta_' . uniqid() . '@example.com',
            'is_preview' => true,
        ]);

        // When doubts beta is enabled:
        config(['services.doubts.enabled' => true]);
        $this->assertTrue(\App\Filament\Resources\DoubtResource::shouldRegisterNavigation());

        // When doubts beta is disabled:
        config(['services.doubts.enabled' => false]);
        $this->assertFalse(\App\Filament\Resources\DoubtResource::shouldRegisterNavigation());

        $response = $this->actingAs($student, 'sanctum')->getJson('/api/v1/doubts/meta');
        $response->assertStatus(403);
        $response->assertJsonPath('message', 'Doubts module is currently disabled.');

        $student->delete();
    }

    public function test_one_click_live_toggle_and_page_visibility_sync(): void
    {
        // 1. By default doubts is not live
        \App\Models\Setting::set('doubts_live', '0');
        \App\Models\Setting::set('page_visibility_doubts', '0');

        $response = $this->getJson('/api/v1/page-visibility');
        $response->assertStatus(200);
        $response->assertJsonPath('data.doubts', false);

        // 2. Toggle to LIVE in 1 click
        \App\Models\Setting::set('doubts_live', '1');
        \App\Models\Setting::set('page_visibility_doubts', '1');

        $liveResponse = $this->getJson('/api/v1/page-visibility');
        $liveResponse->assertStatus(200);
        $liveResponse->assertJsonPath('data.doubts', true);

        // 3. Toggle back to BETA in 1 click
        \App\Models\Setting::set('doubts_live', '0');
        \App\Models\Setting::set('page_visibility_doubts', '0');

        $betaResponse = $this->getJson('/api/v1/page-visibility');
        $betaResponse->assertStatus(200);
        $betaResponse->assertJsonPath('data.doubts', false);
    }

    public function test_lms_beta_check_and_approve_endpoints(): void
    {
        \App\Models\Setting::set('doubts_live', '0');
        \App\Models\Setting::set('page_visibility_doubts', '0');

        // Check beta status
        $statusRes = $this->getJson('/api/v1/beta/status');
        $statusRes->assertStatus(200);
        $statusRes->assertJsonPath('doubts.is_live', false);
        $statusRes->assertJsonPath('doubts.beta_enabled', true);

        // Approve doubts from LMS (1-click)
        $approveRes = $this->postJson('/api/v1/beta/approve-doubts');
        $approveRes->assertStatus(200);
        $approveRes->assertJsonPath('success', true);
        $approveRes->assertJsonPath('is_live', true);

        // Verify page visibility reflects live
        $pageVis = $this->getJson('/api/v1/page-visibility');
        $pageVis->assertJsonPath('data.doubts', true);

        // Toggle back to beta
        $toggleRes = $this->postJson('/api/v1/beta/toggle-doubts', ['live' => false]);
        $toggleRes->assertStatus(200);
        $toggleRes->assertJsonPath('is_live', false);

        $pageVisBeta = $this->getJson('/api/v1/page-visibility');
        $pageVisBeta->assertJsonPath('data.doubts', false);
    }
}
