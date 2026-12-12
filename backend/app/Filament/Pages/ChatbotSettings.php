<?php

namespace App\Filament\Pages;

use App\Models\ActivityLog;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Http;

/**
 * Super Admin & Admin Chatbot Settings & External API Control Center.
 * Configure the student-facing chatbot: enable/disable, provider (built-in AI, external API / webhook, Tawk.to, Crisp, custom),
 * external API endpoint, API key, request payload format, response JSON path, fallback rules, and bot personality.
 */
class ChatbotSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 13;

    protected static ?string $title = 'Chatbot Settings & External API Control';

    protected static ?string $navigationLabel = 'Chatbot Settings';

    protected string $view = 'filament.pages.chatbot-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin && ($admin->isSuperAdmin() || in_array($admin->role?->value ?? (string) $admin->role, ['admin', 'super_admin'], true));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testExternalApi')
                ->label('Test External API')
                ->icon('heroicon-o-signal')
                ->color('success')
                ->form([
                    TextInput::make('test_message')
                        ->label('Test Prompt / Message')
                        ->default('Hello! What courses does My Merchant Navy offer?')
                        ->required(),
                ])
                ->action(fn (array $data) => $this->runTestExternalApi($data['test_message'])),
        ];
    }

    public function mount(): void
    {
        $defaultQuestions = implode("\n", [
            'How to clear IMU-CET with top rank?',
            'What is the difference between DNS and B.Sc Nautical Science?',
            'What are DG Shipping eyesight & medical requirements?',
            'How to prepare for company sponsorship exams (Anglo-Eastern, Synergy, Fleet)?',
            'How do I access my enrolled course videos, notes & mock tests?',
            'How can I speak with a faculty counselor on WhatsApp?',
        ]);

        $this->form->fill([
            // Master Controls
            'chatbot_enabled' => filter_var(Setting::get('chatbot_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'chatbot_provider' => Setting::get('chatbot_provider', 'builtin'),

            // External Chatbot API Connection
            'chatbot_external_api_url' => Setting::get('chatbot_external_api_url', ''),
            'chatbot_external_api_method' => Setting::get('chatbot_external_api_method', 'POST'),
            'chatbot_external_api_key' => Setting::get('chatbot_external_api_key', ''),
            'chatbot_external_payload_format' => Setting::get('chatbot_external_payload_format', 'standard'),
            'chatbot_external_openai_model' => Setting::get('chatbot_external_openai_model', 'gpt-4o-mini'),
            'chatbot_external_custom_payload' => Setting::get('chatbot_external_custom_payload', "{\n  \"message\": \"{{message}}\",\n  \"student_name\": \"{{student_name}}\"\n}"),
            'chatbot_external_response_path' => Setting::get('chatbot_external_response_path', ''),
            'chatbot_external_api_timeout' => (int) Setting::get('chatbot_external_api_timeout', 15),
            'chatbot_external_fallback_builtin' => filter_var(Setting::get('chatbot_external_fallback_builtin', '1'), FILTER_VALIDATE_BOOLEAN),

            // Bot Appearance & Identity
            'chatbot_name' => Setting::get('chatbot_name', 'Support Assistant'),
            'chatbot_badge_text' => Setting::get('chatbot_badge_text', 'Online • MMN Support Desk'),
            'chatbot_header_title' => Setting::get('chatbot_header_title', 'Support Assistant'),
            'chatbot_welcome_message' => Setting::get('chatbot_welcome_message', 'Hello! 👋 Welcome to My Merchant Navy. How can I assist you with your preparation, courses, or mock tests today?'),
            'chatbot_gemini_api_key' => Setting::get('chatbot_gemini_api_key', ''),
            'chatbot_suggested_questions' => Setting::get('chatbot_suggested_questions', $defaultQuestions),
            'chatbot_system_prompt' => Setting::get('chatbot_system_prompt', ''),

            // White-Label & Custom Branding
            'chatbot_show_branding' => filter_var(Setting::get('chatbot_show_branding', '1'), FILTER_VALIDATE_BOOLEAN),
            'chatbot_branding_text' => Setting::get('chatbot_branding_text', 'Official My Merchant Navy Support'),

            // External Free Live Chat Providers
            'chatbot_tawkto_property_id' => Setting::get('chatbot_tawkto_property_id', ''),
            'chatbot_tawkto_widget_id' => Setting::get('chatbot_tawkto_widget_id', 'default'),
            'chatbot_crisp_website_id' => Setting::get('chatbot_crisp_website_id', ''),
            'chatbot_custom_embed_code' => Setting::get('chatbot_custom_embed_code', ''),

            // Exam & Support Rules
            'chatbot_hide_in_mock_tests' => filter_var(Setting::get('chatbot_hide_in_mock_tests', '1'), FILTER_VALIDATE_BOOLEAN),
            'chatbot_show_whatsapp_tab' => filter_var(Setting::get('chatbot_show_whatsapp_tab', '1'), FILTER_VALIDATE_BOOLEAN),
            'support_whatsapp_number' => Setting::get('support_whatsapp_number', '919717410573'),
            'support_email' => Setting::get('support_email', 'support.mymerchantnavy@gmail.com'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Chatbot Status & Technology Provider')
                    ->description('Turn the student-facing chatbot on or off, and choose whether to use the built-in AI, connect your own external API, or embed third-party widgets.')
                    ->schema([
                        Toggle::make('chatbot_enabled')
                            ->label('Enable Chatbot on Student LMS Portal')
                            ->helperText('When enabled, the Support Assistant launcher will appear for students across the LMS portal.')
                            ->default(true),

                        Select::make('chatbot_provider')
                            ->label('Chatbot Engine / Provider')
                            ->options([
                                'builtin' => '🤖 Built-in Maritime AI Assistant (Zero-Setup, Free instant DG Shipping & IMU-CET knowledge)',
                                'external_api' => '🌐 Connect External Chatbot API (Custom REST API / Webhook, OpenAI, Flowise, Voiceflow, Dify, Botpress, n8n)',
                                'tawkto' => '💬 Tawk.to Free Live Chat (Embed official live chat widget)',
                                'crisp' => '⚡ Crisp Free Live Chat (Embed official live chat widget)',
                                'custom_script' => '⚙️ Custom Embed Script (Any 3rd-party chatbot HTML/JS embed code)',
                            ])
                            ->default('builtin')
                            ->live()
                            ->required()
                            ->helperText('Choose which service powers your student chatbot responses.'),
                    ])->columns(2),

                Section::make('🌐 External Chatbot API Connection')
                    ->description('Forward all student chatbot messages to an external AI service, custom REST API, or webhook. The response is returned to students seamlessly under the Support Assistant name.')
                    ->visible(fn ($get) => in_array($get('chatbot_provider'), ['external_api', 'builtin'], true))
                    ->schema([
                        TextInput::make('chatbot_external_api_url')
                            ->label('External API Endpoint URL')
                            ->placeholder('https://api.my-chatbot-service.com/chat or https://api.openai.com/v1/chat/completions')
                            ->columnSpanFull()
                            ->helperText('The HTTP/HTTPS URL where student inquiries will be sent via POST or GET.'),

                        Select::make('chatbot_external_api_method')
                            ->label('HTTP Request Method')
                            ->options([
                                'POST' => 'POST (Recommended)',
                                'GET' => 'GET',
                            ])
                            ->default('POST'),

                        TextInput::make('chatbot_external_api_key')
                            ->label('Authorization / API Key Header (Optional)')
                            ->password()
                            ->revealable()
                            ->placeholder('Bearer sk-... or X-API-Key: ...')
                            ->helperText('Sent in request headers. Enter full Bearer token or specific header (e.g. "X-API-Key: secret").'),

                        Select::make('chatbot_external_payload_format')
                            ->label('Request Payload Format')
                            ->options([
                                'standard' => 'Standard JSON: { message: "...", history: [...], student: {...} }',
                                'openai' => 'OpenAI Chat Format: { model: "...", messages: [...] }',
                                'simple' => 'Simple JSON: { message: "...", student_name: "..." }',
                                'custom_json' => 'Custom JSON Template (Advanced)',
                            ])
                            ->default('standard')
                            ->live(),

                        TextInput::make('chatbot_external_openai_model')
                            ->label('OpenAI / LLM Model Name')
                            ->default('gpt-4o-mini')
                            ->placeholder('gpt-4o-mini or gpt-4o or claude-3-haiku')
                            ->visible(fn ($get) => $get('chatbot_external_payload_format') === 'openai'),

                        Textarea::make('chatbot_external_custom_payload')
                            ->label('Custom JSON Payload Template')
                            ->rows(4)
                            ->columnSpanFull()
                            ->placeholder("{\n  \"query\": \"{{message}}\",\n  \"user\": \"{{student_name}}\"\n}")
                            ->visible(fn ($get) => $get('chatbot_external_payload_format') === 'custom_json')
                            ->helperText('Supported template tags: {{message}}, {{student_name}}, {{student_email}}, {{student_phone}}.'),

                        TextInput::make('chatbot_external_response_path')
                            ->label('Response Field / JSON Path (Optional)')
                            ->placeholder('reply or choices.0.message.content')
                            ->helperText('Path to reply string in returned JSON (e.g. "reply", "output", "choices.0.message.content"). Leave blank for auto-detection.'),

                        TextInput::make('chatbot_external_api_timeout')
                            ->label('Request Timeout (Seconds)')
                            ->numeric()
                            ->default(15)
                            ->helperText('Maximum seconds to wait for external API before timing out.'),

                        Toggle::make('chatbot_external_fallback_builtin')
                            ->label('Fallback to Built-in Maritime Knowledge on Error')
                            ->default(true)
                            ->helperText('If external API times out or is offline, instantly answer student using the built-in maritime knowledge base so students never see a broken experience.')
                            ->columnSpanFull(),
                    ])->columns(2),

                Section::make('Bot Identity & Maritime Appearance')
                    ->description('Customize the visual appearance and name of the bot on the student portal.')
                    ->schema([
                        TextInput::make('chatbot_name')
                            ->label('Chatbot Name')
                            ->default('Support Assistant')
                            ->required(),

                        TextInput::make('chatbot_header_title')
                            ->label('Header Pill Label')
                            ->default('Support Assistant')
                            ->helperText('Text displayed inside the top header pill badge.')
                            ->required(),

                        TextInput::make('chatbot_badge_text')
                            ->label('Header Subtitle / Status Badge')
                            ->default('Online • MMN Support Desk')
                            ->required(),

                        Textarea::make('chatbot_welcome_message')
                            ->label('Welcome Greeting Message')
                            ->rows(3)
                            ->columnSpanFull()
                            ->default('Hello! 👋 Welcome to My Merchant Navy. How can I assist you with your preparation, courses, or mock tests today?')
                            ->required(),
                    ])->columns(3),

                Section::make('White-Label & Custom Branding')
                    ->description('Control the watermark and branding displayed at the footer of the chat widget.')
                    ->schema([
                        Toggle::make('chatbot_show_branding')
                            ->label('Show Custom Branding Badge')
                            ->default(true)
                            ->live()
                            ->helperText('When enabled, displays your custom branding watermark at the bottom of the chatbot.'),

                        TextInput::make('chatbot_branding_text')
                            ->label('Branding Text')
                            ->default('Official My Merchant Navy Support')
                            ->visible(fn ($get) => $get('chatbot_show_branding'))
                            ->helperText('Custom white-label branding text (e.g. "Official My Merchant Navy Support").'),
                    ])->columns(2),

                Section::make('Built-in AI & Knowledge Customization')
                    ->description('Configure the built-in intelligence engine, free Google Gemini key, and student quick prompts.')
                    ->schema([
                        TextInput::make('chatbot_gemini_api_key')
                            ->label('Google Gemini API Key (Optional — 100% Free Tier)')
                            ->password()
                            ->revealable()
                            ->columnSpanFull()
                            ->helperText('Optional: Enter a free Google Gemini key from Google AI Studio (aistudio.google.com). If blank, uses built-in DG Shipping / IMU-CET knowledge base.'),

                        Textarea::make('chatbot_system_prompt')
                            ->label('AI System Instructions & Website Training Prompt')
                            ->rows(4)
                            ->columnSpanFull()
                            ->placeholder("Instruct the AI on your courses, fees, discount policies, rules, and how it should answer students...")
                            ->helperText('Custom instructions to train the AI directly on your specific organization knowledge.'),

                        Textarea::make('chatbot_suggested_questions')
                            ->label('Suggested Quick Questions (One per line)')
                            ->rows(5)
                            ->columnSpanFull()
                            ->helperText('These questions appear as clickable prompt chips for students when opening chat.'),
                    ]),

                Section::make('3rd-Party Live Chat Widget Settings')
                    ->description('If using Tawk.to, Crisp, or a custom script widget, enter your widget identifiers below.')
                    ->schema([
                        TextInput::make('chatbot_tawkto_property_id')
                            ->label('Tawk.to Property ID')
                            ->placeholder('e.g. 64a8b1c2d3e4f5a6b7c8d9e0')
                            ->helperText('From your free Tawk.to dashboard > Administration > Channels > Chat Widget.'),

                        TextInput::make('chatbot_tawkto_widget_id')
                            ->label('Tawk.to Widget ID')
                            ->default('default')
                            ->placeholder('default or 1h...'),

                        TextInput::make('chatbot_crisp_website_id')
                            ->label('Crisp Website ID')
                            ->placeholder('e.g. b8f4d5e6-1234-4567-8901-abcdef123456')
                            ->helperText('From your free Crisp dashboard > Settings > Website Settings.'),

                        Textarea::make('chatbot_custom_embed_code')
                            ->label('Custom Chatbot HTML / JS Embed Code')
                            ->rows(4)
                            ->columnSpanFull()
                            ->placeholder('<script src="https://..."></script>')
                            ->helperText('Paste any custom chatbot script or widget code here. Active when "Custom Embed Script" provider is selected.'),
                    ])->columns(2),

                Section::make('Exam Rules & Counseling Channels')
                    ->description('Rules to prevent student distraction during timed exams and counselor escalation channels.')
                    ->schema([
                        Toggle::make('chatbot_hide_in_mock_tests')
                            ->label('Hide Chatbot During Mock Tests & Timed Exams')
                            ->helperText('Automatically hides the chatbot when a student is inside an active test attempt.')
                            ->default(true),

                        Toggle::make('chatbot_show_whatsapp_tab')
                            ->label('Enable Direct Counselor WhatsApp Option')
                            ->helperText('Provides students with an immediate option to connect 1-on-1 with counselors on WhatsApp.')
                            ->default(true),

                        TextInput::make('support_whatsapp_number')
                            ->label('Counselor WhatsApp Number')
                            ->helperText('International number without spaces or + (e.g. 919717410573).')
                            ->required(),

                        TextInput::make('support_email')
                            ->label('Support Email Address')
                            ->helperText('Student queries submitted via the ticket form will be delivered here.')
                            ->email()
                            ->required(),
                    ])->columns(2),
            ]);
    }

    public function runTestExternalApi(string $testMessage): void
    {
        $formData = $this->form->getState();
        $url = trim((string) ($formData['chatbot_external_api_url'] ?? Setting::get('chatbot_external_api_url', '')));

        if (empty($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            Notification::make()
                ->title('Invalid External API URL')
                ->body('Please enter a valid HTTP or HTTPS endpoint URL in the "External API Endpoint URL" field before testing.')
                ->danger()
                ->send();

            return;
        }

        $method = strtoupper((string) ($formData['chatbot_external_api_method'] ?? 'POST'));
        $apiKey = trim((string) ($formData['chatbot_external_api_key'] ?? ''));
        $format = $formData['chatbot_external_payload_format'] ?? 'standard';
        $timeout = max(3, min(60, (int) ($formData['chatbot_external_api_timeout'] ?? 15)));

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

        if ($format === 'openai') {
            $payload = [
                'model' => $formData['chatbot_external_openai_model'] ?? 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => 'You are Support Assistant for My Merchant Navy.'],
                    ['role' => 'user', 'content' => $testMessage],
                ],
                'max_tokens' => 300,
            ];
        } elseif ($format === 'simple') {
            $payload = [
                'message' => $testMessage,
                'student_name' => 'Admin Tester',
            ];
        } elseif ($format === 'custom_json') {
            $template = trim((string) ($formData['chatbot_external_custom_payload'] ?? ''));
            $replacements = [
                '{{message}}' => addslashes($testMessage),
                '{{student_name}}' => 'Admin Tester',
                '{{student_email}}' => 'admin@mymerchantnavy.com',
                '{{student_phone}}' => '919717410573',
            ];
            $compiled = str_replace(array_keys($replacements), array_values($replacements), $template);
            $payload = json_decode($compiled, true) ?: ['message' => $testMessage];
        } else {
            $payload = [
                'message' => $testMessage,
                'history' => [],
                'student' => [
                    'id' => 1,
                    'name' => 'Admin Tester',
                    'email' => 'admin@mymerchantnavy.com',
                ],
                'source' => 'test_connection',
            ];
        }

        try {
            $start = microtime(true);
            $client = Http::timeout($timeout)->withHeaders($headers);
            $response = $method === 'GET' ? $client->get($url, ['message' => $testMessage]) : $client->post($url, $payload);
            $durationMs = round((microtime(true) - $start) * 1000);

            if (! $response->successful()) {
                Notification::make()
                    ->title("External API Error: HTTP {$response->status()}")
                    ->body("Server returned HTTP {$response->status()} in {$durationMs}ms.\nResponse snippet: " . substr($response->body(), 0, 300))
                    ->danger()
                    ->send();

                return;
            }

            $json = $response->json();
            $reply = null;
            $customPath = trim((string) ($formData['chatbot_external_response_path'] ?? ''));
            if (! empty($customPath) && is_array($json)) {
                $val = data_get($json, $customPath);
                if (! empty($val) && is_string($val)) {
                    $reply = $val;
                }
            }

            if (empty($reply) && is_array($json)) {
                foreach (['reply', 'response', 'message', 'output', 'answer', 'text', 'choices.0.message.content', 'data.reply', 'data.response'] as $k) {
                    $val = data_get($json, $k);
                    if (! empty($val) && is_string($val)) {
                        $reply = $val;
                        break;
                    }
                }
            }

            if (empty($reply)) {
                $reply = is_string($response->body()) ? substr($response->body(), 0, 300) : 'Response received (valid JSON status 200).';
            }

            Notification::make()
                ->title("External API Connected Successfully ({$durationMs}ms)")
                ->body("Response:\n\"" . substr($reply, 0, 300) . "\"")
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Connection Failed')
                ->body('Error connecting to external API: ' . $e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function save(): void
    {
        $formData = $this->form->getState();

        // Master Controls
        Setting::set('chatbot_enabled', $formData['chatbot_enabled'] ? '1' : '0', 'Enable or disable student LMS chatbot.');
        Setting::set('chatbot_provider', $formData['chatbot_provider'] ?? 'builtin', 'Selected chatbot technology provider.');

        // External Chatbot API
        Setting::set('chatbot_external_api_url', $formData['chatbot_external_api_url'] ?? '', 'External Chatbot API URL.');
        Setting::set('chatbot_external_api_method', $formData['chatbot_external_api_method'] ?? 'POST', 'HTTP Method.');
        Setting::set('chatbot_external_api_key', $formData['chatbot_external_api_key'] ?? '', 'External API Key.');
        Setting::set('chatbot_external_payload_format', $formData['chatbot_external_payload_format'] ?? 'standard', 'Payload format.');
        Setting::set('chatbot_external_openai_model', $formData['chatbot_external_openai_model'] ?? 'gpt-4o-mini', 'OpenAI model.');
        Setting::set('chatbot_external_custom_payload', $formData['chatbot_external_custom_payload'] ?? '', 'Custom payload template.');
        Setting::set('chatbot_external_response_path', $formData['chatbot_external_response_path'] ?? '', 'Response JSON path.');
        Setting::set('chatbot_external_api_timeout', (string) ($formData['chatbot_external_api_timeout'] ?? 15), 'API timeout in seconds.');
        Setting::set('chatbot_external_fallback_builtin', ! empty($formData['chatbot_external_fallback_builtin']) ? '1' : '0', 'Fallback to built-in knowledge.');

        // Bot Appearance & Identity
        Setting::set('chatbot_name', $formData['chatbot_name'] ?? 'Support Assistant', 'Name of the chatbot.');
        Setting::set('chatbot_header_title', $formData['chatbot_header_title'] ?? 'Support Assistant', 'Top pill label.');
        Setting::set('chatbot_badge_text', $formData['chatbot_badge_text'] ?? 'Online • MMN Support Desk', 'Subtitle badge text.');
        Setting::set('chatbot_welcome_message', $formData['chatbot_welcome_message'] ?? '', 'Chatbot welcome greeting.');
        Setting::set('chatbot_system_prompt', $formData['chatbot_system_prompt'] ?? '', 'Custom AI training prompt.');
        Setting::set('chatbot_gemini_api_key', $formData['chatbot_gemini_api_key'] ?? '', 'Google Gemini API key for free generative AI.');
        Setting::set('chatbot_suggested_questions', $formData['chatbot_suggested_questions'] ?? '', 'List of suggested quick questions.');

        // White-Label & Custom Branding
        Setting::set('chatbot_show_branding', ! empty($formData['chatbot_show_branding']) ? '1' : '0', 'Show branding badge.');
        Setting::set('chatbot_branding_text', $formData['chatbot_branding_text'] ?? 'Official My Merchant Navy Support', 'Branding text.');

        // External Providers
        Setting::set('chatbot_tawkto_property_id', $formData['chatbot_tawkto_property_id'] ?? '', 'Tawk.to property ID.');
        Setting::set('chatbot_tawkto_widget_id', $formData['chatbot_tawkto_widget_id'] ?? 'default', 'Tawk.to widget ID.');
        Setting::set('chatbot_crisp_website_id', $formData['chatbot_crisp_website_id'] ?? '', 'Crisp website ID.');
        Setting::set('chatbot_custom_embed_code', $formData['chatbot_custom_embed_code'] ?? '', 'Custom chatbot embed script.');

        // Exam & Support Rules
        Setting::set('chatbot_hide_in_mock_tests', $formData['chatbot_hide_in_mock_tests'] ? '1' : '0', 'Hide chatbot during mock tests.');
        Setting::set('chatbot_show_whatsapp_tab', $formData['chatbot_show_whatsapp_tab'] ? '1' : '0', 'Show WhatsApp counselor option.');
        Setting::set('support_whatsapp_number', $formData['support_whatsapp_number'] ?? '919717410573', 'Support WhatsApp number.');
        Setting::set('support_email', $formData['support_email'] ?? 'support.mymerchantnavy@gmail.com', 'Support email address.');

        ActivityLog::record(
            event: 'chatbot.settings_updated',
            description: 'Admin updated Student LMS Chatbot & External API Settings.',
            properties: [
                'chatbot_enabled' => (bool) $formData['chatbot_enabled'],
                'chatbot_provider' => $formData['chatbot_provider'],
                'chatbot_name' => $formData['chatbot_name'],
                'chatbot_external_api_url' => $formData['chatbot_external_api_url'] ?? '',
                'hide_in_mock_tests' => (bool) $formData['chatbot_hide_in_mock_tests'],
            ],
            admin: auth('admin')->user()
        );

        Notification::make()
            ->title('Chatbot & External API Settings Saved')
            ->body('Student LMS Support Assistant configurations have been updated live across the portal.')
            ->success()
            ->send();
    }
}
