<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Courses\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RemoveCourseAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_remove_student_course_access_with_audit_log(): void
    {
        $admin = Admin::factory()->create(['name' => 'Super Admin']);
        $student = User::factory()->create(['name' => 'John Doe', 'email' => 'john@example.com']);
        $courseA = Course::create(['title' => 'Course Alpha', 'slug' => 'alpha', 'is_active' => true]);
        $courseB = Course::create(['title' => 'Course Beta', 'slug' => 'beta', 'is_active' => true]);

        $service = app(EnrollmentService::class);
        $service->assign($student, $courseA, $admin);
        $service->assign($student, $courseB, $admin);

        $this->assertEquals(2, $student->enrollments()->count());

        // Revoke Course Alpha
        $service->remove($student, $courseA, $admin, 'Student requested refund');

        // Course Alpha should be deleted, Course Beta should remain
        $this->assertEquals(1, $student->enrollments()->count());
        $this->assertFalse(Enrollment::where('user_id', $student->id)->where('course_id', $courseA->id)->exists());
        $this->assertTrue(Enrollment::where('user_id', $student->id)->where('course_id', $courseB->id)->exists());

        // Activity log verification
        $log = ActivityLog::where('event', 'enrollment.removed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Course Alpha', $log->description);
        $this->assertStringContainsString('Student requested refund', $log->description);
        $this->assertEquals($admin->id, $log->admin_id);
    }

    public function test_revoked_course_is_forbidden_via_api(): void
    {
        $student = User::factory()->create();
        $course = Course::create(['title' => 'IMU-CET DNS', 'slug' => 'imu-cet-dns', 'is_active' => true]);

        $service = app(EnrollmentService::class);
        $service->assign($student, $course);

        // Check access is allowed
        $this->actingAs($student, 'sanctum')->getJson("/api/v1/courses/{$course->id}")->assertOk();

        // Revoke course access
        $service->remove($student, $course);

        // Check access is now forbidden
        $this->actingAs($student, 'sanctum')->getJson("/api/v1/courses/{$course->id}")->assertForbidden();
    }
}
