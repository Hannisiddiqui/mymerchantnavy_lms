<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\CurriculumItem;
use App\Models\MockTestFolder;
use App\Models\Subject;
use App\Models\Test;
use App\Services\Billing\RazorpayClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The app's Buy tab: courses on sale, with the price and whether this student already has access. */
class StoreController extends Controller
{
    /** GET /api/v1/store/courses */
    public function courses(Request $request, RazorpayClient $razorpay): JsonResponse
    {
        $owned = $request->user()->enrollments()->active()->pluck('course_id')->all();

        $courses = Course::where('is_active', true)->where('is_on_sale', true)->where('price', '>', 0)
            ->orderBy('title')->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'description' => $c->description,
                'price' => (float) $c->price,
                'currency' => config('lms.billing.currency', 'INR'),
                'validity' => $c->validity_type ?: '6_months',
                'owned' => in_array($c->id, $owned, true),
                'canBuyOnline' => $razorpay->enabled(),
            ])->values()->all();

        return $this->data($courses);
    }

    /**
     * GET /api/v1/store/courses/{id}/outline
     * Titles only, so a student can see what a course on sale contains. Nothing openable leaves here: no content ids,
     * links, files or questions.
     */
    public function outline(int $id): JsonResponse
    {
        $course = Course::where('is_active', true)->where('is_on_sale', true)->findOrFail($id);

        $items = $course->curriculum()
            ->with(['item' => fn ($morph) => $morph->morphWith([
                Subject::class => ['chapters.test'],
                MockTestFolder::class => ['tests'],
            ])])
            ->get()
            ->map(function (CurriculumItem $entry) {
                $item = $entry->item;
                if ($item instanceof Subject) {
                    return ['kind' => 'subject', 'title' => $item->title, 'items' => $item->chapters
                        ->reject(fn (Chapter $ch) => $ch->isMockTest() && ! $ch->test?->is_published)
                        ->map(fn (Chapter $ch) => $ch->test?->title ?? $ch->title)->values()->all()];
                }
                if ($item instanceof MockTestFolder) {
                    return ['kind' => 'tests', 'title' => $item->title, 'items' => $item->tests->filter->is_published->pluck('title')->values()->all()];
                }
                if ($item instanceof Test && $item->is_published) {
                    return ['kind' => 'tests', 'title' => $item->title, 'items' => []];
                }

                return null;
            })->filter()->values()->all();

        return $this->data(['id' => $course->id, 'title' => $course->title, 'sections' => $items]);
    }
}
