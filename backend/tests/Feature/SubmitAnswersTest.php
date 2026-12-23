<?php

namespace Tests\Feature;

use App\Enums\TestKind;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Test;
use App\Models\User;
use App\Services\Courses\EnrollmentService;
use App\Services\Tests\AttemptService;
use App\Services\Tests\QuestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Submitting sends the browser's last answers: they are saved in one go, with the same checks as saving one at a time. */
class SubmitAnswersTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Test $test;

    /** @var array<int, \App\Models\Question> */
    private array $questions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $course = Course::create(['title' => 'C', 'slug' => 'c']);
        $this->test = Test::create(['course_id' => $course->id, 'title' => 'T', 'kind' => TestKind::Practice, 'duration_minutes' => 10, 'is_published' => true, 'marks_correct' => 1, 'marks_wrong' => 0]);
        foreach ([1, 2] as $i) {
            $q = app(QuestionService::class)->save(['body' => "Q$i", 'explanation' => 'E', 'correct' => 2, 'option_1' => 'A', 'option_2' => 'B', 'option_3' => 'C', 'option_4' => 'D']);
            $this->test->questions()->attach($q->id, ['position' => $i]);
            $this->questions[$i] = $q->load('options');
        }
        $this->student = User::factory()->create();
        app(EnrollmentService::class)->assign($this->student, $course);
    }

    private function correct(int $i): int
    {
        return $this->questions[$i]->options->firstWhere('is_correct', true)->id;
    }

    private function answers(int $q1Option, ?int $q2Option): array
    {
        return [
            $this->questions[1]->id => ['selectedOptionId' => $q1Option, 'markedForReview' => true],
            $this->questions[2]->id => ['selectedOptionId' => $q2Option],
        ];
    }

    public function test_final_answers_are_saved_and_scored_and_replace_earlier_saves(): void
    {
        $attempts = app(AttemptService::class);
        $attempt = $attempts->start($this->student, $this->test, 'system', null);
        $attempts->saveAnswer($attempt, $this->questions[1]->id, ['selectedOptionId' => $this->questions[1]->options->first()->id]);

        $done = $attempts->submit($attempt, $this->answers($this->correct(1), null));

        $this->assertSame(1, $done->correct);
        $this->assertSame(2, AttemptAnswer::where('test_attempt_id', $attempt->id)->count());
        $this->assertTrue((bool) AttemptAnswer::where('question_id', $this->questions[1]->id)->value('marked_for_review'));
    }

    public function test_a_question_from_another_test_is_refused_and_nothing_is_saved(): void
    {
        $attempts = app(AttemptService::class);
        $attempt = $attempts->start($this->student, $this->test, 'system', null);
        $stranger = app(QuestionService::class)->save(['body' => 'X', 'explanation' => 'E', 'correct' => 1, 'option_1' => 'A', 'option_2' => 'B', 'option_3' => 'C', 'option_4' => 'D']);

        try {
            $attempts->submit($attempt, $this->answers($this->correct(1), null) + [$stranger->id => ['selectedOptionId' => null]]);
            $this->fail('Expected a 422');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame(0, AttemptAnswer::count());
    }

    public function test_an_option_that_belongs_to_another_question_is_refused(): void
    {
        $attempts = app(AttemptService::class);
        $attempt = $attempts->start($this->student, $this->test, 'system', null);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $attempts->submit($attempt, $this->answers($this->correct(2), null)); // question 1 given question 2's option
    }
}
