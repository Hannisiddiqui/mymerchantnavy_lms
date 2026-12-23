<?php

namespace App\Filament\Pages;

use App\Enums\AdminRole;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Otp\OtpService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Super Admin & Admin Login Page Customizer.
 * Customize student login modes (Email vs Mobile OTP), page copy, branding,
 * side banner text, hero imagery, WhatsApp support button, and SMS gateways.
 */
class StudentLoginSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paint-brush';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 12;

    protected static ?string $title = 'Customize Student Login Page';

    protected static ?string $navigationLabel = 'Customize Login Page';

    protected string $view = 'filament.pages.student-login-settings';

    public ?array $data = [];

    public ?string $testPhone = '';

    public ?array $testOtpResult = null;

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();
        if (! $admin) {
            return false;
        }

        return $admin->isSuperAdmin() || $admin->role === AdminRole::Admin;
    }

    public function mount(): void
    {
        $featuresRaw = Setting::get('login_banner_features', null);
        $features = $featuresRaw ? json_decode($featuresRaw, true) : [
            'Chapterwise Basic Material',
            'Multiple Practice Tests for Each Chapter',
            'Practice Ladder for Each Chapter',
            'IMU-CET & Sponsorship Guidance',
        ];

        $this->form->fill([
            // Authentication Mode
            'login_method' => Setting::get('login_method', config('lms.login_method', 'phone')),
            'registration_mode' => Setting::get('registration_mode', 'phone_otp'),
            'registration_require_phone' => filter_var(Setting::get('registration_require_phone', true), FILTER_VALIDATE_BOOLEAN),
            'beta_otp_login_enabled' => filter_var(Setting::get('beta_otp_login_enabled', true), FILTER_VALIDATE_BOOLEAN),
            'beta_otp_channel' => Setting::get('beta_otp_channel', 'whatsapp'),
            'otp_verification_enabled' => filter_var(Setting::get('otp_verification_enabled', true), FILTER_VALIDATE_BOOLEAN),
            'wp_forms_otp_enabled' => filter_var(Setting::get('wp_forms_otp_enabled', false), FILTER_VALIDATE_BOOLEAN),
            'wp_otp_channel' => Setting::get('wp_otp_channel', Setting::get('beta_otp_channel', 'whatsapp')),
            'odoo_crm_webhook_url' => Setting::get('odoo_crm_webhook_url', ''),
            'odoo_auto_sync_logins' => filter_var(Setting::get('odoo_auto_sync_logins', false), FILTER_VALIDATE_BOOLEAN),
            'lms_maintenance_mode' => filter_var(Setting::get('lms_maintenance_mode', false), FILTER_VALIDATE_BOOLEAN),
            'lms_maintenance_title' => Setting::get('lms_maintenance_title', 'Portal Under Scheduled Maintenance'),
            'lms_maintenance_message' => Setting::get('lms_maintenance_message', 'We are upgrading your learning portal. Already registered & purchased students can access their courses normally. New visitors can submit their details below and our team will reach out!'),

            // Login Screen Content & Branding
            'login_page_title' => Setting::get('login_page_title', 'Welcome aboard'),
            'login_page_subtitle' => Setting::get('login_page_subtitle', "Log in with your registered mobile number. We'll send you a one-time password."),
            'login_page_footer_notice' => Setting::get('login_page_footer_notice', 'Use the same mobile number you registered with or used while purchasing your course. Your courses appear here once assigned to your account.'),
            'login_page_whatsapp_support' => Setting::get('login_page_whatsapp_support', Setting::get('support_whatsapp_number', '919911223344')),
            'login_page_alert_banner' => Setting::get('login_page_alert_banner', ''),

            // Side Banner Showcase (Desktop)
            'login_banner_badge' => Setting::get('login_banner_badge', 'Student Dashboard'),
            'login_banner_heading' => Setting::get('login_banner_heading', 'From Aspirant to Officer.'),
            'login_banner_description' => Setting::get('login_banner_description', 'Your lectures, notes, practice tests and mock exams — all in one place.'),
            'login_banner_image_url' => Setting::get('login_banner_image_url', '/brand/hero.jpg'),
            'login_banner_features' => is_array($features) ? $features : [
                'Chapterwise Basic Material',
                'Multiple Practice Tests for Each Chapter',
                'Practice Ladder for Each Chapter',
                'IMU-CET & Sponsorship Guidance',
            ],

            // SMS Gateway Configuration
            'otp_sms_provider' => Setting::get('otp_sms_provider', config('otp.driver', 'log')),
            'otp_sms_api_key' => Setting::get('otp_sms_api_key', ''),
            'otp_sms_sender_id' => Setting::get('otp_sms_sender_id', ''),
            'otp_sms_template_id' => Setting::get('otp_sms_template_id', ''),
            'otp_twilio_sid' => Setting::get('otp_twilio_sid', config('otp.twilio.sid', '')),
            'otp_ttl_minutes' => (int) Setting::get('otp_ttl_minutes', config('otp.ttl_minutes', 10)),
            'otp_max_attempts' => (int) Setting::get('otp_max_attempts', config('otp.max_attempts', 5)),
            'otp_resend_cooldown_seconds' => (int) Setting::get('otp_resend_cooldown_seconds', config('otp.resend_after_seconds', 30)),
            'otp_message_template' => Setting::get('otp_message_template', config('otp.message', 'Your My Merchant Navy login code is :code. Valid for :minutes minutes.')),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('1. Student Authentication & Login Mode')
                    ->description('Select whether students log in using Mobile Number SMS OTP, Email OTP, or either.')
                    ->icon('heroicon-o-shield-check')
                    ->collapsible()
                    ->schema([
                        Select::make('login_method')
                            ->label('Active Login Method')
                            ->options([
                                'phone' => 'Mobile Number OTP (Recommended: 10-digit Indian Mobile SMS)',
                                'email' => 'Email OTP (Code sent via Email / Brevo SMTP)',
                                'both'  => 'Hybrid (Student Choice: Mobile Number OR Email)',
                            ])
                            ->helperText('Select Mobile Number OTP to enforce mobile sign-in. The login screen adapts immediately.')
                            ->default('phone')
                            ->live()
                            ->required(),

                        Select::make('registration_mode')
                            ->label('New Student Registration Policy')
                            ->options([
                                'phone_otp' => 'Require Mobile Number Verification on First Sign-In',
                                'email_otp' => 'Require Email Verification on First Sign-In',
                                'both'      => 'Allow Either Mobile or Email',
                            ])
                            ->default('phone_otp')
                            ->required(),

                        Toggle::make('registration_require_phone')
                            ->label('Enforce Verified Mobile Number on Student Profile')
                            ->helperText('Students must have a valid 10-digit Indian mobile number linked before accessing mock tests or learning materials.')
                            ->default(true),

                        Toggle::make('beta_otp_login_enabled')
                            ->label('Enable Beta Mobile / WhatsApp OTP Login Tab')
                            ->helperText('Shows a "Mobile / WhatsApp OTP (Beta)" login & registration option alongside Email OTP so the team can test before full WhatsApp launch.')
                            ->default(true),

                        Select::make('beta_otp_channel')
                            ->label('Beta OTP Delivery Channel')
                            ->options([
                                'whatsapp' => 'WhatsApp OTP (Uses WhatsApp Cloud API when configured, Beta Instant Code fallback until then)',
                                'phone' => 'Mobile SMS OTP',
                                'free_instant' => 'Beta Instant On-Screen OTP (Testing)',
                            ])
                            ->default('whatsapp'),

                        Toggle::make('otp_verification_enabled')
                            ->label('Enable OTP Verification (API + LMS + WordPress Master Switch)')
                            ->helperText('Central master switch controlling OTP verification across API, LMS Student App, and WordPress.')
                            ->default(true),

                        Toggle::make('wp_forms_otp_enabled')
                            ->label('Enforce OTP Verification on WordPress Forms (CF7 & WPForms)')
                            ->helperText('Centrally turns WordPress lead-form & checkout OTP gate ON or OFF without logging into WordPress.')
                            ->default(false),

                        Select::make('wp_otp_channel')
                            ->label('WordPress OTP Delivery Channel')
                            ->options([
                                'whatsapp' => 'WhatsApp / Mobile OTP (Uses central API gateway)',
                                'phone' => 'Mobile SMS OTP',
                                'email' => 'Email OTP',
                                'both' => 'Both (WhatsApp + Email)',
                                'free_instant' => 'Beta Instant On-Screen OTP (Testing)',
                            ])
                            ->default('whatsapp'),

                        TextInput::make('odoo_crm_webhook_url')
                            ->label('Odoo CRM Webhook URL (SuperAdmin)')
                            ->helperText('Webhook URL in Odoo CRM to receive unassigned LMS leads & new student logins.')
                            ->url()
                            ->nullable(),

                        Toggle::make('odoo_auto_sync_logins')
                            ->label('Auto-Send New LMS Logins to Odoo CRM')
                            ->helperText('Automatically pushes new student signups/logins to Odoo CRM.')
                            ->default(false),

                        Toggle::make('lms_maintenance_mode')
                            ->label('Enable LMS Maintenance Mode (Registered & Purchased Students Only)')
                            ->helperText('Login stays visible. Registered & purchased students see their normal courses dashboard; new/unpurchased visitors see a Maintenance + Lead Capture page linked to Odoo CRM.')
                            ->default(false),

                        TextInput::make('lms_maintenance_title')
                            ->label('Maintenance Page Title')
                            ->default('Portal Under Scheduled Maintenance'),

                        Textarea::make('lms_maintenance_message')
                            ->label('Maintenance Page Message')
                            ->rows(2),
                    ]),

                Section::make('2. Login Screen Copywriting & Branding')
                    ->description('Customize the text, headings, alert notices, and WhatsApp support link on the student login page.')
                    ->icon('heroicon-o-paint-brush')
                    ->collapsible()
                    ->schema([
                        TextInput::make('login_page_title')
                            ->label('Login Form Main Heading')
                            ->helperText('e.g. "Welcome aboard", "Log in to Student Portal"')
                            ->live(debounce: 500)
                            ->required(),

                        TextInput::make('login_page_subtitle')
                            ->label('Subtitle / Instruction Text')
                            ->helperText("Instruction shown under the heading, e.g. \"Log in with your mobile number. We'll send you an OTP.\"")
                            ->live(debounce: 500)
                            ->required(),

                        TextInput::make('login_page_whatsapp_support')
                            ->label('Support WhatsApp Number (International format without +)')
                            ->helperText('e.g. 919911223344. Shows a "Need help? Chat with Support on WhatsApp" link right below the login form.')
                            ->live(debounce: 500)
                            ->nullable(),

                        Textarea::make('login_page_alert_banner')
                            ->label('Announcement / Notice Banner (Optional)')
                            ->helperText('Show a colored banner above the login box (e.g. "Admissions open for Batch 2026. Free mock tests available!"). Leave blank to hide.')
                            ->rows(2)
                            ->live(debounce: 500)
                            ->nullable(),

                        Textarea::make('login_page_footer_notice')
                            ->label('Footer Disclaimer / Registration Note')
                            ->helperText('Note shown below the submit button regarding account assignment and course activation.')
                            ->rows(2)
                            ->live(debounce: 500)
                            ->required(),
                    ])->columns(2),

                Section::make('3. Desktop Side Banner & Features Showcase')
                    ->description('Customize the left-side visual presentation on the student login screen (large screens).')
                    ->icon('heroicon-o-photo')
                    ->collapsible()
                    ->schema([
                        TextInput::make('login_banner_badge')
                            ->label('Top Badge Text')
                            ->default('Student Dashboard')
                            ->live(debounce: 500)
                            ->required(),

                        TextInput::make('login_banner_heading')
                            ->label('Banner Main Headline')
                            ->default('From Aspirant to Officer.')
                            ->live(debounce: 500)
                            ->required(),

                        TextInput::make('login_banner_image_url')
                            ->label('Hero Image URL or Path')
                            ->helperText('Path relative to student app public directory (e.g. /brand/hero.jpg) or full external https:// URL.')
                            ->default('/brand/hero.jpg')
                            ->live(debounce: 500)
                            ->required(),

                        Textarea::make('login_banner_description')
                            ->label('Banner Subtitle / Description')
                            ->default('Your lectures, notes, practice tests and mock exams — all in one place.')
                            ->rows(2)
                            ->live(debounce: 500)
                            ->required(),

                        TagsInput::make('login_banner_features')
                            ->label('Key Features / Bullet Points (with checkmarks)')
                            ->helperText('Press Enter after typing each feature bullet.')
                            ->live()
                            ->default([
                                'Chapterwise Basic Material',
                                'Multiple Practice Tests for Each Chapter',
                                'Practice Ladder for Each Chapter',
                                'IMU-CET & Sponsorship Guidance',
                            ]),
                    ])->columns(2),

                Section::make('4. SMS Gateway & OTP Delivery Provider')
                    ->description('Select which gateway handles delivering 6-digit OTP codes to student mobile phones.')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        Select::make('otp_sms_provider')
                            ->label('SMS / OTP Delivery Provider')
                            ->options([
                                'free_instant' => 'Free In-App OTP Mode (100% Free - Zero Gateway Bills / Zero DLT Required)',
                                'whatsapp'     => 'WhatsApp Cloud API (Meta Official - 1,000 Free OTP Messages/Month)',
                                'fast2sms'     => 'Fast2SMS (India Quick OTP Route - Free Signup Credits & DLT)',
                                'msg91_whatsapp' => 'MSG91 WhatsApp OTP (Sender ID = WhatsApp number, Template = template name)',
                                'msg91'        => 'MSG91 SMS (India DLT Compliant)',
                                'twofactor'    => '2Factor.in (India SMS Gateway)',
                                'twilio'       => 'Twilio SMS (International Gateway)',
                                'log'          => 'Local Logger (Dev Mode - Writes OTP to storage/logs/laravel.log)',
                            ])
                            ->default('free_instant')
                            ->helperText('Need zero cost? "Free In-App OTP Mode" is completely free without any SMS bills or telecom DLT approvals. Or use Meta WhatsApp Cloud for 1,000 free OTP messages/month.')
                            ->required(),

                        TextInput::make('otp_sms_api_key')
                            ->label('SMS / WhatsApp API Key or Access Token')
                            ->helperText('API authorization key from Fast2SMS, MSG91, 2Factor, Twilio Auth Token, or Meta Permanent Access Token.')
                            ->password()
                            ->revealable(),

                        TextInput::make('otp_sms_sender_id')
                            ->label('Sender ID / WhatsApp Phone Number ID')
                            ->helperText('DLT 6-character Header (e.g. MYMERNAV) or Meta WhatsApp Business Phone Number ID.'),

                        TextInput::make('otp_sms_template_id')
                            ->label('Template ID / Approved WhatsApp Template')
                            ->helperText('Mandatory for DLT SMS templates (e.g. 120716...) or WhatsApp Authentication Template Name.'),

                        TextInput::make('otp_twilio_sid')
                            ->label('Twilio Account SID (Twilio only)')
                            ->helperText('Required only when Twilio SMS is selected.'),
                    ])->columns(2),

                Section::make('5. OTP Security Rules & Timer')
                    ->description('Tune security parameters including code expiration, max attempts before lockout, and resend cooldown.')
                    ->icon('heroicon-o-clock')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextInput::make('otp_ttl_minutes')
                            ->label('Code Expiration Lifetime (Minutes)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(60)
                            ->default(10)
                            ->required(),

                        TextInput::make('otp_max_attempts')
                            ->label('Max Failed Guesses Before Lockout')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(10)
                            ->default(5)
                            ->required(),

                        TextInput::make('otp_resend_cooldown_seconds')
                            ->label('Resend Cooldown Timer (Seconds)')
                            ->numeric()
                            ->minValue(10)
                            ->maxValue(300)
                            ->default(30)
                            ->required(),

                        Textarea::make('otp_message_template')
                            ->label('SMS Message Template')
                            ->helperText('Available placeholders: :code (the 6-digit OTP), :minutes (validity lifetime in minutes).')
                            ->rows(2)
                            ->required(),
                    ])->columns(2),

                Section::make('6. Live SMS & OTP Gateway Diagnostic Tester')
                    ->description('Test your active gateway connection and send a real verification code to any mobile number.')
                    ->icon('heroicon-o-paper-airplane')
                    ->collapsible()
                    ->schema([
                        View::make('filament.pages.partials.otp-tester')
                            ->viewData(fn () => [
                                'testOtpResult' => $this->testOtpResult,
                                'providerName' => $this->data['otp_sms_provider'] ?? 'free_instant',
                                'supportNumber' => $this->data['login_page_whatsapp_support'] ?? '9205914737',
                            ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        $formData = $this->form->getState();

        // 1. Auth mode
        Setting::set('login_method', $formData['login_method'], 'Student login method (phone, email, or both).');
        Setting::set('registration_mode', $formData['registration_mode'], 'Student registration verification mode.');
        Setting::set('registration_require_phone', $formData['registration_require_phone'] ? '1' : '0', 'Require verified mobile number.');
        Setting::set('beta_otp_login_enabled', ! empty($formData['beta_otp_login_enabled']) ? '1' : '0', 'Enable Beta Mobile / WhatsApp OTP login option.');
        Setting::set('beta_otp_channel', $formData['beta_otp_channel'] ?? 'whatsapp', 'Beta OTP delivery channel (whatsapp, phone, free_instant).');
        Setting::set('otp_verification_enabled', ! empty($formData['otp_verification_enabled']) ? '1' : '0', 'Master switch for OTP verification.');
        Setting::set('wp_forms_otp_enabled', ! empty($formData['wp_forms_otp_enabled']) ? '1' : '0', 'Enforce OTP on WordPress forms.');
        Setting::set('wp_otp_channel', $formData['wp_otp_channel'] ?? 'whatsapp', 'WordPress OTP delivery channel.');
        Setting::set('odoo_crm_webhook_url', trim((string) ($formData['odoo_crm_webhook_url'] ?? '')), 'Odoo CRM Webhook URL for LMS leads.');
        Setting::set('odoo_auto_sync_logins', ! empty($formData['odoo_auto_sync_logins']) ? '1' : '0', 'Auto-sync new LMS logins to Odoo CRM.');
        Setting::set('lms_maintenance_mode', ! empty($formData['lms_maintenance_mode']) ? '1' : '0', 'LMS maintenance mode for non-purchased visitors.');
        Setting::set('lms_maintenance_title', trim((string) ($formData['lms_maintenance_title'] ?? 'Portal Under Scheduled Maintenance')), 'LMS maintenance mode title.');
        Setting::set('lms_maintenance_message', trim((string) ($formData['lms_maintenance_message'] ?? '')), 'LMS maintenance mode message.');

        // 2. Login screen copywriting
        Setting::set('login_page_title', $formData['login_page_title'], 'Login page title.');
        Setting::set('login_page_subtitle', $formData['login_page_subtitle'], 'Login page subtitle.');
        Setting::set('login_page_footer_notice', $formData['login_page_footer_notice'], 'Login page footer notice.');
        Setting::set('login_page_whatsapp_support', $formData['login_page_whatsapp_support'] ?? '', 'WhatsApp support number on login page.');
        Setting::set('login_page_alert_banner', $formData['login_page_alert_banner'] ?? '', 'Alert banner on login page.');

        // 3. Side banner
        Setting::set('login_banner_badge', $formData['login_banner_badge'], 'Login side banner badge.');
        Setting::set('login_banner_heading', $formData['login_banner_heading'], 'Login side banner headline.');
        Setting::set('login_banner_description', $formData['login_banner_description'], 'Login side banner description.');
        Setting::set('login_banner_image_url', $formData['login_banner_image_url'], 'Login side banner image URL.');
        Setting::set('login_banner_features', json_encode(array_values((array) ($formData['login_banner_features'] ?? []))), 'Login side banner feature bullets.');

        // 4. SMS Provider
        Setting::set('otp_sms_provider', $formData['otp_sms_provider'], 'Active SMS OTP provider.');
        Setting::set('otp_sms_api_key', $formData['otp_sms_api_key'] ?? '', 'SMS provider API key.');
        Setting::set('otp_sms_sender_id', $formData['otp_sms_sender_id'] ?? '', 'SMS sender ID.');
        Setting::set('otp_sms_template_id', $formData['otp_sms_template_id'] ?? '', 'SMS DLT template ID.');
        Setting::set('otp_twilio_sid', $formData['otp_twilio_sid'] ?? '', 'Twilio Account SID.');

        // 5. Security & timers
        Setting::set('otp_ttl_minutes', (string) $formData['otp_ttl_minutes'], 'OTP expiration in minutes.');
        Setting::set('otp_max_attempts', (string) $formData['otp_max_attempts'], 'Max OTP attempts before lockout.');
        Setting::set('otp_resend_cooldown_seconds', (string) $formData['otp_resend_cooldown_seconds'], 'OTP resend cooldown in seconds.');
        Setting::set('otp_message_template', $formData['otp_message_template'], 'SMS OTP message template.');

        ActivityLog::record(
            event: 'system.login_page_customized',
            description: "Admin updated Student Login Page Customization (Method: {$formData['login_method']}, Title: {$formData['login_page_title']}).",
            properties: [
                'login_method' => $formData['login_method'],
                'login_title'  => $formData['login_page_title'],
                'sms_provider' => $formData['otp_sms_provider'],
            ],
            admin: auth('admin')->user()
        );

        Notification::make()
            ->title('Login Page Customization Saved')
            ->body('Student login page appearance, copy, and SMS gateway configurations have been updated.')
            ->success()
            ->send();
    }

    public function fillTestPhone(string $phone): void
    {
        $this->testPhone = $phone;
    }

    public function sendTestOtp(): void
    {
        if (empty($this->testPhone)) {
            Notification::make()->title('Please enter a 10-digit mobile number')->warning()->send();
            return;
        }

        $cleanPhone = preg_replace('/\D/', '', $this->testPhone);
        if (strlen($cleanPhone) < 10) {
            Notification::make()->title('Invalid phone number format')->danger()->send();
            return;
        }

        try {
            $otpService = app(OtpService::class);
            $otpService->send($cleanPhone, 'phone');

            $provider = Setting::get('otp_sms_provider', config('otp.driver', 'free_instant'));
            $cachedCode = \Illuminate\Support\Facades\Cache::get("free_instant_otp_{$cleanPhone}");

            $msg = match ($provider) {
                'free_instant' => "Test OTP generated: [ {$cachedCode} ]. Mode: 100% Free In-App Verification (Zero Gateway Cost / Instant Delivery).",
                'whatsapp'     => "Test OTP dispatched successfully via Meta WhatsApp Cloud API to +91 {$cleanPhone}.",
                'log'          => "Test OTP written to storage/logs/laravel.log (Local Logger active).",
                default        => "Test OTP dispatched successfully via {$provider} to +91 {$cleanPhone}.",
            };

            $this->testOtpResult = [
                'success'  => true,
                'phone'    => $cleanPhone,
                'provider' => strtoupper($provider),
                'code'     => $cachedCode,
                'message'  => $msg,
                'time'     => now()->format('h:i:s A, d M Y'),
            ];

            Notification::make()
                ->title('Test OTP Dispatched Successfully')
                ->body($msg)
                ->success()
                ->send();
        } catch (\Throwable $e) {
            $this->testOtpResult = [
                'success'  => false,
                'phone'    => $cleanPhone,
                'provider' => strtoupper(Setting::get('otp_sms_provider', 'free_instant')),
                'code'     => null,
                'message'  => $e->getMessage(),
                'time'     => now()->format('h:i:s A, d M Y'),
            ];

            Notification::make()
                ->title('OTP Delivery Failed')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
