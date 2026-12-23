<?php
// Load-test data, never for a real database: STUDENTS (default 600), one 150-question 3-hour mock test, one API token each.
// Run from backend/:  php /path/seed.php > tokens.json
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\TestKind;
use App\Models\{Course, CurriculumItem, Question, Test, User};
use App\Services\Courses\EnrollmentService;

abort_if(app()->isProduction(), 500, 'Refusing to seed a production database.');

$course = Course::firstOrCreate(['slug' => 'loadtest'], ['title' => 'LOAD TEST', 'description' => 'delete me']);
$test = Test::firstOrCreate(['course_id' => $course->id, 'title' => 'LOAD TEST mock'],
    ['kind' => TestKind::Mock, 'duration_minutes' => 180, 'is_published' => true]);
CurriculumItem::firstOrCreate(['course_id' => $course->id, 'item_type' => $test->getMorphClass(), 'item_id' => $test->id], ['position' => 0]);

for ($i = $test->questions()->count(); $i < 150; $i++) {
    $q = Question::create(['body' => "Load question $i: a ship covers 120 nautical miles in 8 hours. Speed?", 'explanation' => 'distance / time', 'difficulty' => 'medium']);
    foreach (['10 knots', '12 knots', '15 knots', '18 knots'] as $p => $body) {
        $q->options()->create(['position' => $p + 1, 'body' => $body, 'is_correct' => $p === 2]);
    }
    $test->questions()->attach($q->id, ['position' => $i]);
}

$count = (int) (getenv("STUDENTS") ?: 600);
$tokens = [];
for ($i = 1; $i <= $count; $i++) {
    $u = User::firstOrCreate(['email' => "load$i@example.com"],
        ['phone' => (string) (6000000000 + $i), 'name' => "Load $i", 'nickname' => "L$i", 'target_exam' => 'IMU-CET', 'attempt_year' => 2027, 'profile_completed_at' => now()]);
    app(EnrollmentService::class)->assign($u, $course, null, null, 'assigned', "load-$i", null, null, null, null, null, false);
    $u->forceFill(["two_factor_secret" => "JBSWY3DPEHPK3PXP", "two_factor_confirmed_at" => now()])->save();   // students must have 2-step on
    $u->tokens()->delete();
    $tokens[] = $u->createToken('loadtest')->plainTextToken;
}
echo json_encode(['testId' => $test->id, 'tokens' => $tokens]);
