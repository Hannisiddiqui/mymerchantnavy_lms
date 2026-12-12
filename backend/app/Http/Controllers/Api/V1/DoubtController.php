<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContentType;
use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\Note;
use App\Models\PdfDocument;
use App\Models\Subject;
use App\Models\Setting;
use App\Services\Pdf\PdfTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DoubtController extends Controller
{
    /**
     * Ensure doubts beta feature flag is enabled.
     */
    protected function checkBetaEnabled(): ?JsonResponse
    {
        if (! config('services.doubts.enabled', true)) {
            return response()->json([
                'message' => 'Doubts module is currently disabled.',
            ], 403);
        }

        return null;
    }

    /**
     * Cascading metadata for raising a doubt:
     * Returns the student's active enrolled courses with their subjects and topics.
     */
    public function meta(Request $request): JsonResponse
    {
        if ($block = $this->checkBetaEnabled()) {
            return $block;
        }

        $user = $request->user();

        // Get student's enrolled active courses
        $courses = $user->activeCourses()
            ->select(['courses.id', 'courses.title', 'courses.slug'])
            ->with([
                'subjects' => function ($q) {
                    $q->select(['id', 'course_id', 'title'])
                        ->with(['chapters' => function ($cq) {
                            $cq->realChapters()
                                ->select(['id', 'subject_id', 'title', 'position'])
                                ->orderBy('position')
                                ->with(['contents' => function ($ccq) {
                                    $ccq->select(['id', 'chapter_id', 'title', 'type', 'contentable_type', 'contentable_id', 'position'])
                                        ->whereIn('type', [ContentType::Pdf, ContentType::Note])
                                        ->orderBy('position')
                                        ->with('contentable');
                                }]);
                        }]);
                },
            ])
            ->get()
            ->map(function (Course $course) {
                return [
                    'id' => $course->id,
                    'title' => $course->title,
                    'slug' => $course->slug,
                    'subjects' => $course->subjects->map(function (Subject $subject) {
                        return [
                            'id' => $subject->id,
                            'title' => $subject->title,
                            'topics' => $subject->chapters->map(function (Chapter $ch) {
                                $pos = str_pad((string) ($ch->position ?? 1), 2, '0', STR_PAD_LEFT);
                                $subtopics = $this->extractChapterTopics($ch);

                                return [
                                    'id' => $ch->id,
                                    'position' => $ch->position,
                                    'title' => $ch->title,
                                    'formatted_name' => "{$pos} - {$ch->title}",
                                    'subtopics' => $subtopics,
                                ];
                            })->values(),
                        ];
                    })->values(),
                ];
            });

        return response()->json([
            'data' => [
                'courses' => $courses,
                'beta_enabled' => true,
            ],
        ]);
    }

    /**
     * List student's submitted doubts.
     */
    public function index(Request $request): JsonResponse
    {
        if ($block = $this->checkBetaEnabled()) {
            return $block;
        }

        $user = $request->user();

        $query = Doubt::where('student_id', $user->id)
            ->with([
                'course:id,title',
                'subject:id,title',
                'topic:id,title,position',
                'replies' => function ($q) {
                    $q->oldest();
                },
            ]);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $doubts = $query->latest()->get()->map(function (Doubt $doubt) {
            return $this->formatDoubt($doubt);
        });

        return response()->json([
            'data' => $doubts,
        ]);
    }

    /**
     * Show a single doubt with all replies.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        if ($block = $this->checkBetaEnabled()) {
            return $block;
        }

        $user = $request->user();

        $doubt = Doubt::where('student_id', $user->id)
            ->with(['course', 'subject', 'topic', 'replies'])
            ->findOrFail($id);

        return response()->json([
            'data' => $this->formatDoubt($doubt),
        ]);
    }

    /**
     * Raise a new doubt.
     */
    public function store(Request $request): JsonResponse
    {
        if ($block = $this->checkBetaEnabled()) {
            return $block;
        }

        $user = $request->user();

        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'subject_id' => [
                'required',
                'integer',
                Rule::exists('subjects', 'id')->where('course_id', $request->input('course_id')),
            ],
            'topic_id' => [
                'nullable',
                'integer',
                Rule::exists('chapters', 'id')->where('subject_id', $request->input('subject_id')),
            ],
            'subtopic_name' => ['nullable', 'string', 'max:255'],
            'question_text' => ['required', 'string', 'min:5', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf,doc,docx', 'max:10240'],
            'attachment_url' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $user->activeCourses()->where('courses.id', $validated['course_id'])->exists()) {
            return response()->json([
                'message' => 'You do not have active access to the selected course.',
            ], 422);
        }

        $attachmentUrl = $validated['attachment_url'] ?? null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $path = $file->store('doubts/attachments', 'public');
            $attachmentUrl = Storage::disk('public')->url($path);
        }

        $topicNumber = null;
        $topicName = null;

        if (! empty($validated['topic_id'])) {
            $chapter = Chapter::find($validated['topic_id']);
            if ($chapter) {
                $topicNumber = str_pad((string) ($chapter->position ?? 1), 2, '0', STR_PAD_LEFT);
                $subtopic = trim((string) ($validated['subtopic_name'] ?? ''));
                $topicName = $subtopic !== '' ? "{$chapter->title} → {$subtopic}" : $chapter->title;
            }
        }

        $doubt = Doubt::create([
            'student_id' => $user->id,
            'course_id' => $validated['course_id'],
            'subject_id' => $validated['subject_id'],
            'topic_id' => $validated['topic_id'] ?? null,
            'topic_number' => $topicNumber,
            'topic_name' => $topicName,
            'question_text' => $validated['question_text'],
            'attachment_url' => $attachmentUrl,
            'status' => 'open',
        ]);

        $doubt->load(['course', 'subject', 'topic', 'replies']);

        return response()->json([
            'message' => 'Your doubt has been submitted successfully. Our faculty will answer shortly.',
            'data' => $this->formatDoubt($doubt),
        ], 201);
    }

    /**
     * Post a student reply in a doubt thread.
     */
    public function reply(Request $request, int $id): JsonResponse
    {
        if ($block = $this->checkBetaEnabled()) {
            return $block;
        }

        $user = $request->user();

        $doubt = Doubt::where('student_id', $user->id)->findOrFail($id);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf,doc,docx', 'max:10240'],
            'attachment_url' => ['nullable', 'string', 'max:1000'],
        ]);

        $attachmentUrl = $validated['attachment_url'] ?? null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $path = $file->store('doubts/replies', 'public');
            $attachmentUrl = Storage::disk('public')->url($path);
        }

        $reply = DoubtReply::create([
            'doubt_id' => $doubt->id,
            'sender_id' => $user->id,
            'sender_role' => 'student',
            'message' => $validated['message'],
            'attachment_url' => $attachmentUrl,
        ]);

        // When a student responds with a follow-up, mark status as open so team notices it
        if ($doubt->status !== 'open') {
            $doubt->update(['status' => 'open']);
        }

        return response()->json([
            'message' => 'Reply posted successfully.',
            'data' => [
                'id' => $reply->id,
                'doubt_id' => $reply->doubt_id,
                'sender_role' => $reply->sender_role,
                'sender_name' => $user->name ?: 'You',
                'message' => $reply->message,
                'attachment_url' => $reply->attachment_url,
                'created_at' => $reply->created_at?->toISOString(),
            ],
        ], 201);
    }

    /**
     * Standard formatter for Doubt responses.
     */
    protected function formatDoubt(Doubt $doubt): array
    {
        return [
            'id' => $doubt->id,
            'student_id' => $doubt->student_id,
            'course_id' => $doubt->course_id,
            'course_title' => $doubt->course?->title ?? 'Course',
            'subject_id' => $doubt->subject_id,
            'subject_title' => $doubt->subject?->title ?? 'Subject',
            'topic_id' => $doubt->topic_id,
            'topic_number' => $doubt->topic_number,
            'topic_name' => $doubt->topic_name ?? $doubt->topic?->title,
            'formatted_topic' => $doubt->formatted_topic,
            'question_text' => $doubt->question_text,
            'attachment_url' => $doubt->attachment_url,
            'status' => $doubt->status,
            'replied_at' => $doubt->replied_at?->toISOString(),
            'created_at' => $doubt->created_at?->toISOString(),
            'updated_at' => $doubt->updated_at?->toISOString(),
            'replies_count' => $doubt->replies->count(),
            'replies' => $doubt->replies->map(function (DoubtReply $r) use ($doubt) {
                $mediaLive = filter_var(Setting::get('doubt_media_reply_live', '0'), FILTER_VALIDATE_BOOLEAN);
                $user = request()->user();
                $isPreview = $user && method_exists($user, 'isAdminPreview') && $user->isAdminPreview();
                $showAttachment = $r->sender_role !== 'admin' || $mediaLive || $isPreview;

                return [
                    'id' => $r->id,
                    'doubt_id' => $r->doubt_id,
                    'sender_role' => $r->sender_role,
                    'sender_name' => $r->sender_name,
                    'message' => $r->message,
                    'attachment_url' => $showAttachment ? $r->attachment_url : null,
                    'created_at' => $r->created_at?->toISOString(),
                ];
            })->values(),
        ];
    }

    /**
     * Get the live / beta status of Doubts feature.
     */
    public function betaStatus(): JsonResponse
    {
        $isLive = filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '0')), FILTER_VALIDATE_BOOLEAN);
        $betaEnabled = (bool) config('services.doubts.enabled', true);

        return response()->json([
            'doubts' => [
                'is_live' => $isLive,
                'beta_enabled' => $betaEnabled,
                'status' => $isLive ? 'live' : ($betaEnabled ? 'beta' : 'disabled'),
                'admin_url' => url('/admin/doubts'),
            ],
        ]);
    }

    /**
     * One-click approval to push doubts feature live from LMS or Admin.
     */
    public function approveDoubts(Request $request): JsonResponse
    {
        Setting::set('doubts_live', '1', 'Doubts live state');
        Setting::set('page_visibility_doubts', '1', 'Doubts page visibility in student menu');

        return response()->json([
            'success' => true,
            'is_live' => true,
            'message' => 'Doubts module is now LIVE for all students across the platform!',
            'admin_url' => url('/admin/doubts'),
        ]);
    }

    /**
     * Toggle doubts feature between live and beta.
     */
    public function toggleDoubts(Request $request): JsonResponse
    {
        $current = filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '0')), FILTER_VALIDATE_BOOLEAN);
        $live = $request->has('live') ? $request->boolean('live') : ! $current;

        Setting::set('doubts_live', $live ? '1' : '0', 'Doubts live state');
        Setting::set('page_visibility_doubts', $live ? '1' : '0', 'Doubts page visibility in student menu');

        return response()->json([
            'success' => true,
            'is_live' => $live,
            'message' => $live
                ? 'Doubts module is now LIVE for all students across the platform!'
                : 'Doubts module reverted to Beta testing mode.',
            'admin_url' => url('/admin/doubts'),
        ]);
    }

    /**
     * Extract topic headings from the chapter's Study Material PDF (cached) or HTML notes (h1-h6).
     */
    protected function extractChapterTopics(Chapter $ch): array
    {
        $contents = $ch->contents;
        if ($contents->isEmpty()) {
            return [];
        }

        // Prefer Study Material PDF, then any non-ladder PDF, then any PDF
        $pdfContent = $contents->first(fn ($c) => $c->contentable instanceof PdfDocument && stripos($c->title, 'Study Material') !== false)
            ?? $contents->first(fn ($c) => $c->contentable instanceof PdfDocument && stripos($c->title, 'Ladder') === false)
            ?? $contents->first(fn ($c) => $c->contentable instanceof PdfDocument);

        $topics = [];

        if ($pdfContent && $pdfContent->contentable instanceof PdfDocument) {
            $pdf = $pdfContent->contentable;
            $cacheKey = "pdf_topics_v2_{$pdf->id}";
            $topics = Cache::get($cacheKey);
            if (! is_array($topics) || empty($topics)) {
                $path = Storage::disk('local')->path($pdf->file_path);
                if (is_file($path)) {
                    try {
                        $extracted = app(PdfTool::class)->topics($path);
                        if (! empty($extracted)) {
                            $topics = $extracted;
                            Cache::put($cacheKey, $topics, now()->addDays(7));
                        }
                    } catch (\Throwable) {
                        $topics = [];
                    }
                }
                $topics = is_array($topics) ? $topics : [];
            }
        }

        // Fallback: extract h1-h6 headings from chapter Note contents
        if (empty($topics)) {
            foreach ($contents as $c) {
                if ($c->contentable instanceof Note && filled($c->contentable->body)) {
                    if (preg_match_all('/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is', $c->contentable->body, $matches)) {
                        foreach ($matches[1] as $raw) {
                            $clean = trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                            if ($clean !== '' && ! in_array($clean, $topics, true)) {
                                $topics[] = $clean;
                            }
                        }
                    }
                }
            }
        }

        return collect($topics)->values()->map(fn (string $title, int $idx) => [
            'id' => $idx + 1,
            'title' => $title,
            'type' => 'topic',
        ])->all();
    }
}
