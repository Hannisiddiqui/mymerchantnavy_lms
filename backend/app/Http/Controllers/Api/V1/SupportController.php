<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\SupportQuery;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SupportController extends Controller
{
    /** Return public support configuration & chatbot settings. */
    public function config(): JsonResponse
    {
        $supportEmail = Setting::get('support_email', 'support.mymerchantnavy@gmail.com');
        $supportWhatsapp = Setting::get('support_whatsapp_number', '919717410573');

        return response()->json([
            'data' => [
                'support_email' => $supportEmail,
                'support_whatsapp_number' => $supportWhatsapp,
                'page_visibility' => $this->getPageVisibilitySettings(),
                'chatbot' => [
                    'enabled' => filter_var(Setting::get('chatbot_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
                    'provider' => Setting::get('chatbot_provider', 'builtin'),
                    'name' => Setting::get('chatbot_name', 'Support Assistant'),
                    'badge_text' => Setting::get('chatbot_badge_text', 'Online • MMN Support Desk'),
                    'welcome_message' => Setting::get('chatbot_welcome_message', 'Hello! 👋 Welcome to My Merchant Navy. How can I assist you with your preparation, courses, or mock tests today?'),
                    'header_title' => Setting::get('chatbot_header_title', 'Support Assistant'),
                    'show_branding' => filter_var(Setting::get('chatbot_show_branding', '1'), FILTER_VALIDATE_BOOLEAN),
                    'branding_text' => Setting::get('chatbot_branding_text', 'Official My Merchant Navy Support'),
                    'hide_in_mock_tests' => filter_var(Setting::get('chatbot_hide_in_mock_tests', '1'), FILTER_VALIDATE_BOOLEAN),
                    'show_whatsapp_tab' => filter_var(Setting::get('chatbot_show_whatsapp_tab', '1'), FILTER_VALIDATE_BOOLEAN),
                    'tawkto_property_id' => Setting::get('chatbot_tawkto_property_id', ''),
                    'tawkto_widget_id' => Setting::get('chatbot_tawkto_widget_id', 'default'),
                    'crisp_website_id' => Setting::get('chatbot_crisp_website_id', ''),
                    'custom_embed_code' => Setting::get('chatbot_custom_embed_code', ''),
                    'suggested_questions' => $this->getChatbotSuggestedQuestions(),
                    'support_email' => $supportEmail,
                    'support_whatsapp_number' => $supportWhatsapp,
                ],
            ],
        ]);
    }

    /** Return student LMS page visibility settings. */
    public function pageVisibility(): JsonResponse
    {
        return response()->json([
            'data' => $this->getPageVisibilitySettings(),
        ])->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    private function getPageVisibilitySettings(): array
    {
        return [
            'my_courses' => filter_var(Setting::get('page_visibility_my_courses', '1'), FILTER_VALIDATE_BOOLEAN),
            'batches' => filter_var(Setting::get('page_visibility_batches', '1'), FILTER_VALIDATE_BOOLEAN),
            'mock_tests' => filter_var(Setting::get('page_visibility_mock_tests', '1'), FILTER_VALIDATE_BOOLEAN),
            'performance' => filter_var(Setting::get('page_visibility_performance', '1'), FILTER_VALIDATE_BOOLEAN),
            'results' => filter_var(Setting::get('page_visibility_results', '1'), FILTER_VALIDATE_BOOLEAN),
            'notes' => filter_var(Setting::get('page_visibility_notes', '1'), FILTER_VALIDATE_BOOLEAN),
            'profile' => filter_var(Setting::get('page_visibility_profile', '1'), FILTER_VALIDATE_BOOLEAN),
            'doubts' => filter_var(Setting::get('doubts_live', Setting::get('page_visibility_doubts', '1')), FILTER_VALIDATE_BOOLEAN),
            'free_mock_tests' => filter_var(Setting::get('free_mock_tests_live', Setting::get('page_visibility_free_mock_tests', '0')), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    private function getChatbotSuggestedQuestions(): array
    {
        $raw = Setting::get('chatbot_suggested_questions', '');
        if (! empty($raw)) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", (string) $raw))));
            if (! empty($lines)) {
                return $lines;
            }
        }

        return [
            'How to clear IMU-CET with top rank?',
            'What is the difference between DNS and B.Sc Nautical Science?',
            'What are DG Shipping eyesight & medical requirements?',
            'How to prepare for company sponsorship exams (Anglo-Eastern, Synergy, Fleet)?',
            'How do I access my enrolled course videos, notes & mock tests?',
            'How can I speak with a faculty counselor on WhatsApp?',
        ];
    }

    private static function chatKey(int $id): string
    {
        return substr(hash_hmac('sha256', "support-chat.{$id}", (string) config('app.key')), 0, 32);
    }

    /**
     * A student's support & chat history for real-time two-way synchronization.
     */
    public function myQueries(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        // A visitor who is not signed in can only read the chats they started: each comes with its own key.
        $ids = collect(explode(',', (string) $request->query('chats')))->take(10)
            ->map(fn (string $pair) => explode('.', $pair, 2))
            ->filter(fn (array $pair) => count($pair) === 2 && hash_equals(self::chatKey((int) $pair[0]), $pair[1]))
            ->map(fn (array $pair) => (int) $pair[0])->values()->all();

        if (! $user && ! $ids) {
            return response()->json(['data' => []]);
        }

        $queries = SupportQuery::where(function ($q) use ($user, $ids) {
                $q->whereIn('id', $ids);
                if ($user) {
                    $q->orWhere('student_id', $user->id);
                    if ($user->email) {
                        $q->orWhere('email', $user->email);
                    }
                }
            })
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get(['id', 'category', 'message', 'status', 'admin_reply', 'thread', 'replied_at', 'created_at', 'updated_at']);

        $data = $queries->map(function (SupportQuery $q) {
            $arr = $q->toArray();
            $arr['thread'] = $q->getThread();

            return $arr;
        });

        return response()->json(['data' => $data]);
    }

    /**
     * Interactive AI Chatbot endpoint for students.
     * Uses free Google Gemini API if configured by Super Admin, or instant built-in Maritime Knowledge Base.
     */
    public function chat(Request $request): JsonResponse
    {
        $enabled = filter_var(Setting::get('chatbot_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
        if (! $enabled) {
            return response()->json([
                'ok' => false,
                'message' => 'Chatbot is currently disabled by administrator.',
            ], 403);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'history' => ['nullable', 'array', 'max:10'],
        ]);

        $message = trim((string) $data['message']);
        $history = $data['history'] ?? [];
        $geminiApiKey = trim((string) Setting::get('chatbot_gemini_api_key', ''));
        if (empty($geminiApiKey)) {
            $geminiApiKey = trim((string) env('GEMINI_API_KEY', ''));
        }

        $reply = null;
        $source = 'knowledge_base';

        $provider = Setting::get('chatbot_provider', 'builtin');
        $externalUrl = trim((string) Setting::get('chatbot_external_api_url', ''));

        // 1. If provider is external_api, or an external API URL is configured (and provider is not 3rd-party embed)
        if ($provider === 'external_api' || (! empty($externalUrl) && ! in_array($provider, ['tawkto', 'crisp', 'custom_script'], true))) {
            try {
                $extReply = $this->askExternalChatbotApi($request, $message, $history);
                if (! empty($extReply)) {
                    $reply = $extReply;
                    $source = 'external_api';
                }
            } catch (\Throwable $e) {
                report($e);
            }

            // If external API call failed and fallback to built-in is disabled
            if (empty($reply) && ! filter_var(Setting::get('chatbot_external_fallback_builtin', '1'), FILTER_VALIDATE_BOOLEAN)) {
                return response()->json([
                    'ok' => true,
                    'reply' => "Our support server is temporarily connecting. Please message our senior counselor directly on WhatsApp (+91 97174 10573) for instant assistance!",
                    'source' => 'external_offline',
                    'suggested_followups' => ['Connect on WhatsApp with Counselor'],
                    'timestamp' => now()->format('H:i'),
                ]);
            }
        }

        // 2. If Super Admin configured a free Google Gemini API Key and no external reply yet
        if (empty($reply) && ! empty($geminiApiKey)) {
            try {
                $geminiReply = $this->askGeminiAi($geminiApiKey, $message, $history);
                if (! empty($geminiReply)) {
                    $reply = $geminiReply;
                    $source = 'ai_gemini';
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // 3. Fallback to comprehensive built-in Maritime Knowledge Base
        if (empty($reply)) {
            $replyData = $this->askMaritimeKnowledge($message);
            $reply = $replyData['reply'];
            $suggestedFollowups = $replyData['followups'];
        } else {
            $suggestedFollowups = [
                'How to clear IMU-CET with top rank?',
                'Tell me about DNS Sponsorship',
                'Chat with a counselor on WhatsApp',
            ];
        }

        $user = $request->user('sanctum');

        // Optional record in activity log
        ActivityLog::record(
            event: 'student.chatbot_question',
            description: "Student asked chatbot: \"".mb_strimwidth($message, 0, 80, '...')."\"",
            properties: [
                'student_id' => $user?->id,
                'message' => $message,
                'source' => $source,
            ]
        );

        return response()->json([
            'ok' => true,
            'reply' => $reply,
            'source' => $source,
            'suggested_followups' => $suggestedFollowups,
            'timestamp' => now()->format('H:i'),
        ]);
    }

    /**
     * Forward student message to the configured External Chatbot REST API / Webhook.
     */
    private function askExternalChatbotApi(Request $request, string $message, array $history): ?string
    {
        $url = trim((string) Setting::get('chatbot_external_api_url', ''));
        if (empty($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $method = strtoupper((string) Setting::get('chatbot_external_api_method', 'POST'));
        $apiKey = trim((string) Setting::get('chatbot_external_api_key', ''));
        $format = Setting::get('chatbot_external_payload_format', 'standard');
        $timeout = max(3, min(60, (int) Setting::get('chatbot_external_api_timeout', 15)));
        $student = $request->user('sanctum') ?? $request->user();

        // Setup request headers
        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'MyMerchantNavy-Chatbot/1.0',
        ];

        if (! empty($apiKey)) {
            if (str_contains($apiKey, ':')) {
                [$hName, $hVal] = explode(':', $apiKey, 2);
                $headers[trim($hName)] = trim($hVal);
            } elseif (str_starts_with(strtolower($apiKey), 'bearer ')) {
                $headers['Authorization'] = $apiKey;
            } else {
                $headers['Authorization'] = 'Bearer ' . $apiKey;
            }
        }

        // Build Payload
        $payload = [];
        if ($format === 'openai') {
            $messages = [];
            foreach (array_slice($history, -6) as $item) {
                $role = ($item['sender'] ?? '') === 'student' ? 'user' : 'assistant';
                $text = trim((string) ($item['text'] ?? ''));
                if (! empty($text)) {
                    $messages[] = ['role' => $role, 'content' => $text];
                }
            }
            $messages[] = ['role' => 'user', 'content' => $message];

            $payload = [
                'model' => Setting::get('chatbot_external_openai_model', 'gpt-4o-mini'),
                'messages' => $messages,
                'temperature' => 0.4,
                'max_tokens' => 800,
            ];
        } elseif ($format === 'simple') {
            $payload = [
                'message' => $message,
                'student_name' => $student?->name ?? 'Student',
            ];
        } elseif ($format === 'custom_json') {
            $template = trim((string) Setting::get('chatbot_external_custom_payload', ''));
            if (! empty($template)) {
                $replacements = [
                    '{{message}}' => addslashes($message),
                    '{{student_name}}' => addslashes($student?->name ?? 'Student'),
                    '{{student_email}}' => addslashes($student?->email ?? ''),
                    '{{student_phone}}' => addslashes($student?->phone ?? ''),
                ];
                $compiled = str_replace(array_keys($replacements), array_values($replacements), $template);
                $decoded = json_decode($compiled, true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }
            if (empty($payload)) {
                $payload = ['message' => $message];
            }
        } else {
            // Default standard webhook payload
            $payload = [
                'message' => $message,
                'history' => array_slice($history, -6),
                'student' => [
                    'id' => $student?->id,
                    'name' => $student?->name ?? 'Student',
                    'email' => $student?->email ?? '',
                    'phone' => $student?->phone ?? '',
                ],
                'platform' => 'My Merchant Navy LMS',
                'timestamp' => now()->toIso8601String(),
            ];
        }

        try {
            $client = Http::timeout($timeout)->withHeaders($headers);

            if ($method === 'GET') {
                $response = $client->get($url, ['message' => $message, 'name' => $student?->name]);
            } else {
                $response = $client->post($url, $payload);
            }

            if (! $response->successful()) {
                Log::warning('External Chatbot API returned status ' . $response->status(), [
                    'url' => $url,
                    'body' => substr($response->body(), 0, 500),
                ]);

                return null;
            }

            // Extract reply string
            $json = $response->json();
            if (! is_array($json)) {
                $rawBody = trim((string) $response->body());

                return ! empty($rawBody) ? $rawBody : null;
            }

            $customPath = trim((string) Setting::get('chatbot_external_response_path', ''));
            if (! empty($customPath)) {
                $val = data_get($json, $customPath);
                if (! empty($val) && is_string($val)) {
                    return trim($val);
                }
            }

            // Auto-detect common response paths
            $candidates = [
                'reply',
                'response',
                'message',
                'output',
                'answer',
                'text',
                'data.reply',
                'data.response',
                'data.message',
                'data.output',
                'choices.0.message.content',
                'candidates.0.content.parts.0.text',
            ];

            foreach ($candidates as $key) {
                $val = data_get($json, $key);
                if (! empty($val) && is_string($val)) {
                    return trim($val);
                }
            }

            return null;
        } catch (\Throwable $e) {
            Log::error('External Chatbot API error: ' . $e->getMessage(), ['url' => $url]);

            return null;
        }
    }

    /** Call Google Gemini Live AI (Official Google Generative AI API). */
    private function askGeminiAi(string $apiKey, string $message, array $history): ?string
    {
        $customPrompt = trim((string) Setting::get('chatbot_system_prompt', ''));
        $systemInstruction = "You are 'Support Assistant', the official, intelligent AI assistant for My Merchant Navy (mymerchantnavy.com).
Your purpose is to answer student questions smartly, concisely, and helpfully with clean, modern formatting.

Key Instructions:
1. When greeted (e.g. 'hello', 'hi', 'hey', 'what can you do?'), greet the student warmly, introduce yourself, and highlight how you can assist them with IMU-CET, DNS sponsorships, maritime eligibility, mock tests, and academy admissions.
2. Answer academic and maritime questions thoroughly yet concisely: use 2 to 4 bullet points, bold key terms, and include helpful emojis.
3. Accurate Maritime Domain Knowledge:
   - IMU-CET: 200 MCQs (Maths 50, Physics 50, Chemistry 20, English 40, Aptitude 40), +1 correct, -0.25 negative marking.
   - DNS Sponsorship: Must get company sponsorship letter (Anglo-Eastern, Synergy, Fleet, Scorpio, Great Eastern) before joining academy.
   - Eyesight: Deck Department requires 6/6 unaided vision in each eye and zero color blindness. Engine Department allows minor refraction with glasses.
   - Salaries: Trainee Cadet ($350-$700/mo) up to Captain / Chief Engineer ($10,000-$15,000+/mo, 100% tax-free for NRI seafarers).
   - LMS Navigation: My Courses (/my-courses), Mock Tests (/mock-tests), Notes (/notes).
4. If a student needs personalized mentorship, document verification, or counseling, warmly provide our WhatsApp counselor number: +91 97174 10573 or email support.mymerchantnavy@gmail.com.";

        if (! empty($customPrompt)) {
            $systemInstruction .= "\n\nAdditional Admin Knowledge:\n" . $customPrompt;
        }

        $contents = [];
        // Add recent conversation history turns
        foreach (array_slice($history, -4) as $item) {
            $role = ($item['sender'] ?? '') === 'student' ? 'user' : 'model';
            $text = trim((string) ($item['text'] ?? ''));
            if (! empty($text)) {
                $contents[] = [
                    'role' => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        // Active Gemini models supporting generateContent in order of preference
        // The "lite" models answer in a couple of seconds; the full ones are often overloaded and time out in a chat.
        $modelsToTry = array_values(array_unique([
            Setting::get('chatbot_gemini_model', 'gemini-flash-lite-latest'),
            'gemini-flash-lite-latest',
            'gemini-3.1-flash-lite',
            'gemini-flash-latest',
        ]));

        foreach ($modelsToTry as $mName) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$mName}:generateContent";

            try {
                // the key goes in a header so it never ends up in a logged web address
                $res = Http::timeout(12)->withHeaders(['x-goog-api-key' => $apiKey])->post($url, [
                    'system_instruction' => [
                        'parts' => [['text' => $systemInstruction]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.5,
                        'maxOutputTokens' => 800,
                    ],
                ]);

                if ($res->successful()) {
                    $data = $res->json();
                    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                    if (! empty($text)) {
                        return trim($text);
                    }
                } else {
                    Log::warning("Gemini AI model {$mName} returned status " . $res->status() . ": " . substr($res->body(), 0, 200));
                }
            } catch (\Throwable $e) {
                Log::warning("Gemini AI model {$mName} exception: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Built-in Intelligent Maritime Knowledge Engine.
     * Provides instant answers for Merchant Navy, IMU-CET, DNS, medicals, formulas, and LMS navigation.
     */
    private function askMaritimeKnowledge(string $query): array
    {
        $q = strtolower($query);

        // 1. Merchant Navy Salary Chart & Rank Hierarchy (Top Priority)
        if (preg_match('/(salary|salary chart|stipend|per month|earning|income|captain salary|chief engineer salary|cadet salary|dollar|rank wise|pay scale)/i', $q)) {
            return [
                'reply' => "💰 **Merchant Navy Rank-Wise Monthly Salary Breakdown (2026 Guide):**\n\n"
                    ."**Deck Department (Navigation):**\n"
                    ."• **Deck Cadet (Training):** \$350 – \$700/mo (₹30K – ₹60K)\n"
                    ."• **3rd Officer:** \$2,800 – \$4,200/mo (₹2.4L – ₹3.5L)\n"
                    ."• **2nd Officer:** \$3,800 – \$5,500/mo (₹3.2L – ₹4.7L)\n"
                    ."• **Chief Officer:** \$7,500 – \$9,800/mo (₹6.3L – ₹8.3L)\n"
                    ."• **Captain (Master):** **\$10,500 – \$15,500+/mo (₹8.8L – ₹13.2L+ / month)**\n\n"
                    ."**Engine Department (Engineering):**\n"
                    ."• **Engine Cadet / TME:** \$400 – \$800/mo (₹34K – ₹68K)\n"
                    ."• **4th Engineer:** \$2,800 – \$4,000/mo (₹2.4L – ₹3.4L)\n"
                    ."• **3rd Engineer:** \$4,000 – \$5,800/mo (₹3.4L – ₹4.9L)\n"
                    ."• **2nd Engineer:** \$7,500 – \$9,500/mo (₹6.3L – ₹8.0L)\n"
                    ."• **Chief Engineer:** **\$10,000 – \$15,000+/mo (₹8.5L – ₹12.8L+ / month)**\n\n"
                    ."*(Note: Earnings are 100% Tax-Free in India for seafarers maintaining NRI status with 183+ days at sea)*.",
                'followups' => [
                    'B.Sc Nautical Science vs B.Tech Marine Engineering',
                    'How to prepare for IMU-CET',
                    'Chat with counselor on WhatsApp',
                ],
            ];
        }

        // 2. IMU-CET Pattern & Syllabus
        if (preg_match('/(imu[- ]?cet|entrance exam|exam pattern|syllabus|negative marking|cutoff rank|cet rank)/i', $q)) {
            return [
                'reply' => "🎯 **IMU-CET (Common Entrance Test) Complete Overview:**\n\n"
                    ."• **Exam Format:** 200 Multiple Choice Questions (3 Hours Duration).\n"
                    ."• **Subject Breakdown:**\n"
                    ."   - **Mathematics:** 50 Questions (Class 11 & 12 Calculus, Vectors, Coordinate Geo, Matrices)\n"
                    ."   - **Physics:** 50 Questions (Mechanics, Optics, Thermodynamics, Electromagnetism)\n"
                    ."   - **Chemistry:** 20 Questions (Physical, Inorganic & Organic basics)\n"
                    ."   - **English:** 40 Questions (Grammar, Vocabulary, Synonyms, Comprehension)\n"
                    ."   - **General Aptitude / Reasoning:** 40 Questions (Logic, Spatial, Current Affairs)\n"
                    ."• **Marking Scheme:** +1 mark for correct answer, **-0.25 negative marking** for incorrect answers.\n"
                    ."• **Target Rank:** Aim for **Rank under 1,500** to secure admission in top IMU campuses (Navi Mumbai, Kolkata, Chennai) or top partnered maritime academies.\n\n"
                    ."💡 *Tip: Practice full-length simulated tests regularly in our **Mock Tests** section to master your speed and avoid negative marks!*",
                'followups' => [
                    'What is DNS Sponsorship?',
                    'What are eyesight and medical rules?',
                    'How to take a mock test in LMS?',
                ],
            ];
        }

        // 2. DNS (Diploma in Nautical Science) & Sponsorship
        if (preg_match('/(dns|sponsorship|anglo|synergy|fleet|scorpio|torm|great eastern|company test)/i', $q)) {
            return [
                'reply' => "🚢 **DNS (Diploma in Nautical Science) & Company Sponsorship Guide:**\n\n"
                    ."• **Golden Rule:** NEVER join a DNS academy without having an official **Company Sponsorship Letter** first! Without sponsorship, placement after pre-sea is not guaranteed.\n"
                    ."• **Course Duration:** 1 Year Pre-Sea Training at academy + 18 Months Structured Shipboard Training (Sea Time with monthly stipend) -> Leads to B.Sc Applied Nautical Science & **2nd Mate Certificate of Competency**.\n"
                    ."• **Top Sponsoring Shipping Companies:**\n"
                    ."   1. Anglo-Eastern Ship Management (AESM)\n"
                    ."   2. Synergy Marine Group\n"
                    ."   3. Fleet Management Limited (FML)\n"
                    ."   4. Scorpio Ship Management / Torm / MSC\n"
                    ."   5. Great Eastern Shipping (GE Shipping)\n"
                    ."• **Selection Stages:**\n"
                    ."   1. Company Online Written Exam (PCM + Aptitude + English)\n"
                    ."   2. Psychometric / 16PF Behavioral Evaluation\n"
                    ."   3. Technical & Personal Interview\n"
                    ."   4. DG Shipping Approved Medical Test\n"
                    ."   5. Qualifying IMU-CET with good rank.\n\n"
                    ."💬 *Want specialized mentorship for Anglo-Eastern or Synergy? Connect with our senior counselors on WhatsApp below!*",
                'followups' => [
                    'What are DG Shipping eyesight rules?',
                    'DNS vs B.Sc Nautical Science?',
                    'Chat with counselor on WhatsApp',
                ],
            ];
        }

        // 3. Eyesight & DG Shipping Medical Standards
        if (preg_match('/(eye|eyesight|vision|medical|fit|fitness|specs|glasses|color blind|dg shipping doctor)/i', $q)) {
            return [
                'reply' => "🩺 **DG Shipping Medical & Eyesight Eligibility Standards:**\n\n"
                    ."• **Deck Department (DNS & B.Sc Nautical Science):**\n"
                    ."   - **Unaided Distance Vision:** Must be **6/6 in each eye without glasses or lenses**.\n"
                    ."   - **Color Blindness:** **Zero tolerance (No color blindness permitted)**. You must pass Ishihara 38-plates test.\n"
                    ."   - **Lasik Surgery:** Permitted under strict conditions if done after age 20 and stable for 1 year (check specific company policies).\n\n"
                    ."• **Engine Department (B.Tech Marine & GME):**\n"
                    ."   - **Unaided Vision:** 6/12 in each eye or 6/9 in better eye and 6/18 in other.\n"
                    ."   - **Aided Vision (With Glasses):** 6/6 in better eye and 6/9 in other.\n"
                    ."   - **Color Blindness:** Not permitted.\n\n"
                    ."• **General Fitness:**\n"
                    ."   - BMI between 18.5 and 28.\n"
                    ."   - Normal audiometry hearing test & speech test.\n"
                    ."   - Medical certificate must be issued exclusively by a **DG Shipping Approved Medical Examiner**.",
                'followups' => [
                    'Eligibility for IMU-CET',
                    'B.Sc Nautical Science vs Marine Engineering',
                    'Chat with counselor on WhatsApp',
                ],
            ];
        }

        // 4. B.Sc Nautical Science vs B.Tech Marine Engineering
        if (preg_match('/(bsc|b\.sc|btech|b\.tech|marine engineer|difference|comparison|career growth)/i', $q)) {
            return [
                'reply' => "⚓ **B.Sc Nautical Science vs B.Tech Marine Engineering Comparison:**\n\n"
                    ."| Parameter | Nautical Science (Deck Officer) | Marine Engineering (Engine Officer) |\n"
                    ."|---|---|---|\n"
                    ."| **Primary Focus** | Navigation, Cargo Operations, Ship Bridge | Main Propulsion, Generators, Boilers, Auxiliary Machinery |\n"
                    ."| **Course Duration** | 3 Years (or 1 Year via DNS) | 4 Years (or 1 Year GME after Mechanical) |\n"
                    ."| **Career Hierarchy** | Cadet ➔ 3rd Officer ➔ 2nd Officer ➔ Chief Officer ➔ **Captain** | Junior Eng ➔ 4th Eng ➔ 3rd Eng ➔ 2nd Eng ➔ **Chief Engineer** |\n"
                    ."| **Eyesight Rule** | **6/6 Unaided** (No glasses) | Slight refractive error allowed (Glasses OK) |\n"
                    ."| **Starting Stipend** | \$400 – \$700/mo (Cadet) | \$400 – \$800/mo (TME/Junior Eng) |\n"
                    ."| **Senior Salary** | \$10,000 – \$15,000/mo (Captain) | \$9,500 – \$14,500/mo (Chief Engineer) |\n\n"
                    ."Both career paths are highly lucrative, globally respected, and provide tax-free NRI earnings after completing 183 days at sea!",
                'followups' => [
                    'What is DNS Sponsorship?',
                    'What is IMU-CET exam syllabus?',
                    'Chat with counselor on WhatsApp',
                ],
            ];
        }

        // 5. ETO (Electro-Technical Officer) Course
        if (preg_match('/\b(eto|electro[\s-]?technical|electrical officer|electronics|sparky)\b/i', $q)) {
            return [
                'reply' => "⚡ **ETO (Electro-Technical Officer) Complete Guide:**\n\n"
                    ."• **Role:** Responsible for all complex automated control systems, high-voltage switchboards, RADAR, navigation electronics, dynamic positioning (DP), and electrical maintenance aboard commercial vessels.\n"
                    ."• **Eligibility:**\n"
                    ."   - 4-Year B.Tech / B.E. in Electrical Engineering, Electronics, EEE, ECE, or Instrumentation with minimum 60% marks.\n"
                    ."   - 50% minimum in English in 10th or 12th standard.\n"
                    ."   - Age limit: Maximum 35 years.\n"
                    ."• **Course Duration:** 4 Months Pre-Sea Training at a DG Shipping approved academy + 8 Months Sea Time as Trainee ETO.\n"
                    ."• **Course Fees:** ₹3.5 Lakhs – ₹5.5 Lakhs (inclusive of STCW basic safety courses and hostel).\n"
                    ."• **Salary:** Trainee ETO: \$600–\$1,200/mo ➔ Full ETO: **\$4,500 – \$8,500/month (₹3.8L – ₹7.2L/month tax-free)**.\n\n"
                    ."💬 *Want company sponsorship or interview preparation for ETO? Connect with our counselor desk on WhatsApp!*",
                'followups' => [
                    'Top colleges for ETO in India',
                    'Chat with counselor on WhatsApp',
                    'DG Shipping eyesight rules for ETO',
                ],
            ];
        }

        // 6. Top Colleges, Academy Fees & Admission (2026-2027)
        if (preg_match('/(college|colleges|institute|institutes|fees|fee structure|tolani|tmi|amet|geims|great eastern institute|imi noida|bp marine|ts chanakya|mer|marine engineering college)/i', $q)) {
            return [
                'reply' => "🏛️ **Top Maritime Colleges in India & 2026-27 Fee Comparison:**\n\n"
                    ."1. **IMU Campuses (Government - Navi Mumbai, Kolkata, Chennai):**\n"
                    ."   - B.Sc Nautical Science / B.Tech Marine: **₹2.25L – ₹2.5L / year** (Highly prestigious, lowest fees, top rank in IMU-CET required).\n"
                    ."2. **Tolani Maritime Institute (TMI, Pune):**\n"
                    ."   - B.Tech Marine / B.Sc Nautical Science: **₹4.8L – ₹5.5L / year** (Top infrastructure, high company placement rate).\n"
                    ."3. **Great Eastern Institute of Maritime Studies (GEIMS, Lonavala):**\n"
                    ."   - DNS Course: **₹6.5L – ₹7.5L total** (100% in-house sponsorship with Great Eastern Shipping before admission).\n"
                    ."4. **Anglo-Eastern Maritime Academy (AEMA, Karjat):**\n"
                    ."   - DNS Course: **₹6.8L – ₹7.5L total** (100% sponsorship with Anglo-Eastern Ship Management).\n"
                    ."5. **International Maritime Institute (IMI, Noida / Greater Noida):**\n"
                    ."   - DNS / B.Tech Marine: **₹5.2L – ₹6.2L total** (Tie-ups with MSC, Fleet Management).\n"
                    ."6. **AMET University (Chennai):**\n"
                    ."   - B.Sc Nautical / B.Tech Marine: **₹3.8L – ₹4.5L / year**.\n\n"
                    ."💡 *Golden Rule: Always secure your shipping company sponsorship FIRST before paying tuition fees to any private academy!*",
                'followups' => [
                    'How to get Anglo-Eastern or Synergy Sponsorship?',
                    'IMU-CET 2026 Cutoff Ranks',
                    'Chat with counselor on WhatsApp',
                ],
            ];
        }

        // 7. GME & GP Rating
        if (preg_match('/(gme|graduate marine|gp rating|after 10th|rating)/i', $q)) {
            return [
                'reply' => "🎓 **GME & GP Rating Courses:**\n\n"
                    ."• **GME (Graduate Marine Engineering):**\n"
                    ."   - **Eligibility:** B.E. / B.Tech in Mechanical Engineering or Naval Architecture with minimum 60% marks.\n"
                    ."   - **Course Duration:** 1 Year Pre-Sea Training.\n"
                    ."   - **Career:** Direct entry as Junior Marine Engineer on ocean-going merchant vessels.\n\n"
                    ."• **GP Rating (General Purpose Rating):**\n"
                    ."   - **Eligibility:** Passed 10th Standard with PCM 40% aggregate & 40% in English. Age 17.5 to 25.\n"
                    ."   - **Course Duration:** 6 Months Pre-Sea Training.\n"
                    ."   - **Career:** Deck & Engine ratings (Ordinary Seaman, Able Seaman, Bosun, Oiler, Fitter).",
                'followups' => [
                    'Eyesight rules for Marine Engineering',
                    'Contact counselor on WhatsApp',
                ],
            ];
        }

        // 8. How to Navigate LMS Portal (Courses, Mock Tests, Notes, Validity)
        if (preg_match('/(portal|lms|how to (use|access|watch)|my courses|video class|lecture|mock test|results|scorecard|my notes|extend validity|validity extension)/i', $q)) {
            return [
                'reply' => "💻 **How to Navigate Your Student LMS Portal:**\n\n"
                    ."1. **My Courses (`/my-courses`):** Click any enrolled course to view organized subjects, watch high-definition video classes, and read interactive study modules.\n"
                    ."2. **Mock Tests (`/mock-tests`):** Launch simulated timed tests with auto-grading, real-time question palettes, and instant rank scorecards.\n"
                    ."3. **Test Results (`/results`):** Review previous test attempts, detailed solutions, and question answer keys.\n"
                    ."4. **My Notes (`/notes`):** Access your personal notes, highlighted definitions, and saved formulas across reader lessons.\n"
                    ."5. **Course Validity:** Check remaining access days on your course cards. If you need a validity extension, submit a ticket in this chat or contact our support desk!",
                'followups' => [
                    'How to take a mock test?',
                    'Report an issue with a test question',
                    'Chat with faculty on WhatsApp',
                ],
            ];
        }

        // 9. CDC & INDoS Number Application
        if (preg_match('/(cdc|indos|continuous discharge|indos number|application process|passport|sid)/i', $q)) {
            return [
                'reply' => "📑 **INDoS Number & CDC (Continuous Discharge Certificate) Guide:**\n\n"
                    ."• **INDoS Number (Indian National Database of Seafarers):**\n"
                    ."   - Unique 8-digit identity issued by DG Shipping.\n"
                    ."   - Mandatory before registering for any maritime pre-sea course, STCW modular course, or IMU-CET seat allotment.\n"
                    ."   - Applied online via DG Shipping e-Governance portal (`dgshipping.gov.in`) with a valid Indian Passport.\n\n"
                    ."• **CDC (Continuous Discharge Certificate):**\n"
                    ."   - Official seafarer passport and sea-service discharge logbook.\n"
                    ."   - Issued automatically upon completion of DG Shipping approved pre-sea training and 5 basic STCW modular courses.\n"
                    ."   - You can also apply for open-category Non-Crew CDC after basic STCW if you have completed 10th standard and INDoS.",
                'followups' => [
                    'DG Shipping Medical Eligibility',
                    'DNS vs GP Rating Courses',
                    'Chat with counselor on WhatsApp',
                ],
            ];
        }

        // 10. Payment, Invoice & Enrollment Doubts
        if (preg_match('/(payment|pay|bought|purchase|invoice|receipt|activation|pending|refund|upi|razorpay)/i', $q)) {
            return [
                'reply' => "💳 **Payment & Course Activation Support:**\n\n"
                    ."• **Instant Activation:** When you purchase via Razorpay/UPI on our Batches store (`/batches`), your course is automatically assigned to your student profile within seconds.\n"
                    ."• **Payment Deducted but Not Showing?** Occasionally bank gateways take 2–5 minutes to settle webhooks. Please refresh your `/my-courses` page.\n"
                    ."• **Need Immediate Verification?** Message our billing desk on WhatsApp with your UPI Reference ID / Payment Screenshot at **+91 9717410573** or submit a ticket here with your transaction details for instant manual activation!",
                'followups' => [
                    'Chat on WhatsApp with billing desk',
                    'Raise a formal support ticket',
                ],
            ];
        }

        // 11. Conversational Greetings & Capabilities
        if (preg_match('/^(hi|hello|hey|good morning|good evening|namaste|greetings)\b/i', trim($q))) {
            return [
                'reply' => "Hello! 👋 I'm your **My Merchant Navy AI Assistant**.\n\n"
                    ."I am ready to help you with your IMU-CET prep, sponsorships, eyesight eligibility, or mock tests. What would you like to explore today?",
                'followups' => [
                    '🎯 IMU-CET 2026 Syllabus & Pattern',
                    '⚓ DNS Sponsorship Process',
                    '👁️ 6/6 Eyesight Rules',
                    '💰 Maritime Salaries',
                    '💬 Chat on WhatsApp with Counselor',
                ],
            ];
        }

        if (preg_match('/(what can you do|who are you|features|how can you help|capabilities)/i', $q)) {
            return [
                'reply' => "⚓ **Here is everything I can help you with:**\n\n"
                    ."• **🎯 IMU-CET 2026:** Complete syllabus, negative marking rules, PCM weightage, and top rank strategies.\n"
                    ."• **🚢 DNS Company Sponsorships:** Exam and interview preparation for Anglo-Eastern, Synergy, Fleet, and Scorpio.\n"
                    ."• **🩺 DG Shipping Medicals:** 6/6 unaided vision rules for Deck vs Engine, color blindness standards, and BMI requirements.\n"
                    ."• **💰 Rank-Wise Salaries:** Real monthly earnings from Trainee Cadet (\$350–\$700) to Captain & Chief Engineer (\$10,000–\$15,000+ tax-free).\n"
                    ."• **📝 LMS Mock Tests & Notes:** Navigating your enrolled video classes, formula notes, and chapter tests.\n"
                    ."• **💬 1-on-1 WhatsApp Mentorship:** Instant direct connection with our senior faculty counselors!\n\n"
                    ."Go ahead and ask me any question, or tap one of the quick options below!",
                'followups' => [
                    '🎯 IMU-CET 2026 Syllabus & Pattern',
                    '⚓ DNS Sponsorship Process',
                    '👁️ 6/6 Eyesight Rules',
                    '💬 Chat on WhatsApp with Counselor',
                ],
            ];
        }

        // 12. Default Friendly Maritime Assistant Response
        return [
            'reply' => "Hello! 👋 I am your **My Merchant Navy AI Assistant**.\n\n"
                ."I can assist you with:\n"
                ."• **IMU-CET 2026 Preparation** (Syllabus, Pattern, Cutoffs, Negative Marking)\n"
                ."• **DNS Company Sponsorships** (Anglo-Eastern, Synergy, Fleet, Scorpio exams & interviews)\n"
                ."• **Colleges & Academy Fees** (IMU Campuses, Tolani, AMET, GEIMS, IMI Noida)\n"
                ."• **Career Choices** (B.Sc Nautical Science vs B.Tech Marine Engineering, GME, ETO, GP Rating)\n"
                ."• **Rank-Wise Salary Structure** (Cadet to Captain & Chief Engineer)\n"
                ."• **DG Shipping Medical & 6/6 Eyesight Requirements**\n"
                ."• **LMS Navigation** (Video lessons, formulas, mock tests, performance analysis)\n\n"
                ."Please tap any topic above, ask your specific question, or chat with our counselor desk on WhatsApp!",
            'followups' => [
                'How to clear IMU-CET with top rank?',
                'Tell me about DNS Sponsorship',
                'What are DG Shipping eyesight rules?',
                'Top maritime colleges and fees in India',
                'Chat with a counselor on WhatsApp',
            ],
        ];
    }

    /** Handle queries submitted via student chatbot ticket form or live counselor desk. */
    public function sendQuery(Request $request): JsonResponse
    {
        $data = $request->validate([
            'query_id' => ['nullable', 'integer'],
            'chat_key' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:100'],
            'channel' => ['nullable', 'string', 'max:50'],
            'message' => ['required', 'string', 'min:1', 'max:3000'],
        ]);

        $user = $request->user('sanctum');
        $signedIn = $user;
        $recipient = Setting::get('support_email', 'support.mymerchantnavy@gmail.com');
        $category = ! empty($data['category']) ? $data['category'] : 'General Inquiry';
        $channel = ! empty($data['channel']) ? $data['channel'] : 'web_chat';
        $name = trim((string) ($data['name'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $phone = ! empty($data['phone']) ? $data['phone'] : 'Not provided';
        $msg = trim((string) ($data['message'] ?? ''));

        $cleanPhone = preg_replace('/\D/', '', (string) $phone);

        // If not authenticated via token, resolve registered student by email or phone
        if (! $user) {
            $user = \App\Models\User::where('email', $email)
                ->when($cleanPhone, fn ($q) => $q->orWhere('phone', $cleanPhone)->orWhere('phone', $phone))
                ->first();
        }

        // If student resolved, ensure real student name is displayed
        if ($user) {
            if (empty($name) || $name === 'Student' || preg_match('/^[0-9+\s()-]+$/', $name)) {
                $name = $user->name ?: ($user->display_name ?: $name);
            }
            if (empty($email) || $email === 'student@mymerchantnavy.com') {
                $email = $user->email;
            }
            if ($phone === 'Not provided' && ! empty($user->phone)) {
                $phone = $user->phone;
            }
        }

        $queryRecord = null;
        if (! empty($data['query_id'])) {
            // Adding to an existing chat needs proof it is yours: its key, or being signed in as its owner.
            $queryRecord = SupportQuery::find($data['query_id']);
            $mine = $queryRecord && (hash_equals(self::chatKey($queryRecord->id), (string) ($data['chat_key'] ?? ''))
                || ($signedIn && ($queryRecord->student_id === $signedIn->id || $queryRecord->email === $signedIn->email)));
            $queryRecord = $mine ? $queryRecord : null;
        }

        if ($queryRecord) {
            $queryRecord->appendMessage('student', $msg, $name);
            $updates = [
                'message' => filled($queryRecord->message) ? $queryRecord->message."\n\n[Student]: ".$msg : $msg,
                'status' => 'open',
            ];
            if (($queryRecord->name === 'Student' || preg_match('/^[0-9+\s()-]+$/', (string) $queryRecord->name)) && filled($name) && $name !== 'Student') {
                $updates['name'] = $name;
            }
            if ($user && ! $queryRecord->student_id) {
                $updates['student_id'] = $user->id;
            }
            $queryRecord->update($updates);
        } else {
            // Store new query in database for Site Manager and Admin Inbox
            $queryRecord = SupportQuery::create([
                'student_id' => $user?->id,
                'name' => $name,
                'email' => $email,
                'phone' => $phone !== 'Not provided' ? $phone : null,
                'category' => $category,
                'channel' => $channel,
                'message' => $msg,
                'status' => 'open',
                'thread' => [
                    [
                        'sender' => 'student',
                        'name' => $name,
                        'text' => $msg,
                        'time' => now()->format('h:i A'),
                        'timestamp' => now()->toIso8601String(),
                    ],
                ],
                'ip_address' => $request->ip(),
            ]);
        }

        $viewData = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'cleanPhone' => $cleanPhone,
            'category' => $category,
            'msg' => $msg,
            'ip' => $request->ip(),
            'device' => $request->userAgent(),
            'timestamp' => now()->format('Y-m-d H:i:s'),
        ];

        // Sanitize recipient email(s)
        $emails = array_filter(array_map('trim', preg_split('/[,\s;]+/', (string) $recipient)));
        $validEmails = array_values(array_filter($emails, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        if (empty($validEmails)) {
            $validEmails = ['support.mymerchantnavy@gmail.com'];
        }

        try {
            Mail::send('emails.student-support-query', $viewData, function ($mail) use ($validEmails, $name, $category, $email) {
                $mail->to($validEmails)
                    ->replyTo($email, $name)
                    ->subject("[MMN Student Query] {$category} from {$name}");
            });
        } catch (\Throwable $e) {
            report($e);
        }

        ActivityLog::record(
            event: 'student.support_query',
            description: "Student {$name} ({$email}) submitted {$category} via in-app chatbot.",
            properties: [
                'query_id' => $queryRecord->id,
            'chat_key' => self::chatKey($queryRecord->id),
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'category' => $category,
                'channel' => $channel,
                'message' => $msg,
            ]
        );

        return response()->json([
            'ok' => true,
            'query_id' => $queryRecord->id,
            'chat_key' => self::chatKey($queryRecord->id),
            'message' => 'Thank you! Your query has been received by our site support team. We will review and reply directly to your chat and email.',
        ]);
    }
}
