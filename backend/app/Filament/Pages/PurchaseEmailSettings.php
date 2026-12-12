<?php

namespace App\Filament\Pages;

use App\Mail\PurchaseMail;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Purchases\PurchaseEmailTemplates as T;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;

/**
 * Super Admin: who receives the "student purchased a course" e-mail, and the wording of both purchase e-mails
 * (the confirmation to the student and the alert to the admins).
 */
class PurchaseEmailSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 12;

    protected static ?string $title = 'Purchase Emails';

    protected static ?string $navigationLabel = 'Purchase Emails';

    protected string $view = 'filament.pages.purchase-email-settings';

    public ?array $data = [];

    public ?string $individual_guide_email = '';

    public ?string $individual_guide_course = '';

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill($this->currentValues());
    }

    private function currentValues(): array
    {
        return [
            'student_enabled' => T::enabled('student'),
            'student_subject' => T::get('student_subject'),
            'student_body' => T::get('student_body'),
            'admin_enabled' => T::enabled('admin'),
            'admin_recipients' => T::get('admin_recipients'),
            'admin_subject' => T::get('admin_subject'),
            'admin_body' => T::get('admin_body'),
            'include_guide_in_purchase_email' => filter_var(Setting::get('include_guide_in_purchase_email', '1'), FILTER_VALIDATE_BOOLEAN),
            'lms_access_guide_target' => (string) Setting::get('lms_access_guide_target', 'all_students'),
            'lms_access_guide_url' => (string) Setting::get('lms_access_guide_url', rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/login?ref=portal'),
            'lms_access_guide_custom_note' => (string) Setting::get('lms_access_guide_custom_note', ''),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Email to the admin team')
                    ->description('Sent every time a student buys a course. It carries the student and payment details so you can check any payment problem quickly.')
                    ->icon('heroicon-o-shield-check')
                    ->schema([
                        Toggle::make('admin_enabled')->label('Send this email')->default(true)->columnSpanFull(),
                        TextInput::make('admin_recipients')
                            ->label('Send to (one or more email addresses)')
                            ->helperText('Separate several addresses with commas.')
                            ->required()
                            ->rules([fn () => function (string $attribute, $value, \Closure $fail) {
                                $list = preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                                foreach ($list as $address) {
                                    if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                                        $fail("“{$address}” is not a valid email address.");
                                    }
                                }
                            }])
                            ->columnSpanFull(),
                        TextInput::make('admin_subject')->label('Subject')->required()->live(onBlur: true)->columnSpanFull(),
                        Textarea::make('admin_body')->label('Message')->rows(9)->required()->live(onBlur: true)->columnSpanFull()
                            ->helperText('Plain text. Use the placeholders listed on the right; {details_table} adds the full details table.'),
                    ]),

                Section::make('Email to the student')
                    ->description('The confirmation the student receives after paying: course, validity and the link to start learning.')
                    ->icon('heroicon-o-academic-cap')
                    ->schema([
                        Toggle::make('student_enabled')->label('Send this email')->default(true)->columnSpanFull(),
                        TextInput::make('student_subject')->label('Subject')->required()->live(onBlur: true)->columnSpanFull(),
                        Textarea::make('student_body')->label('Message')->rows(9)->required()->live(onBlur: true)->columnSpanFull()
                            ->helperText('Plain text. {access_button} adds the “Start learning” button. {lms_access_guide} places the step-by-step LMS guide (or enable it globally below).'),
                    ]),

                Section::make('Student LMS Access Guide')
                    ->description('Configure the clean 3-step onboarding guide (OTP login instructions, course navigation, and support links) sent to students.')
                    ->icon('heroicon-o-book-open')
                    ->schema([
                        Toggle::make('include_guide_in_purchase_email')
                            ->label('Include LMS Guide in Student Purchase Confirmation Email')
                            ->default(true)
                            ->live()
                            ->helperText('Turn ON to automatically include this LMS guide in purchase confirmation emails. Turn OFF to send purchase confirmation receipts only.')
                            ->columnSpanFull(),

                        Select::make('lms_access_guide_target')
                            ->label('When to Send the LMS Guide')
                            ->options([
                                'all_students' => 'Both Webhook Purchases & Manual Course Assignments',
                                'manual_only' => 'Manual Course Assignments Only',
                                'disabled' => 'Disabled (Do not include guide in automated emails)',
                            ])
                            ->default('all_students')
                            ->required()
                            ->live()
                            ->helperText('Choose which automated flows include the onboarding guide.')
                            ->columnSpanFull(),

                        TextInput::make('lms_access_guide_url')
                            ->label('LMS Portal Login URL')
                            ->default(rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/login?ref=portal')
                            ->required()
                            ->helperText('The student portal link provided in the guide and email buttons.')
                            ->columnSpanFull(),

                        Textarea::make('lms_access_guide_custom_note')
                            ->label('Optional Custom Academy Note / Instructions')
                            ->placeholder('e.g. Please ensure you enter the same email you registered with. On mobile phones, open in Google Chrome or Safari.')
                            ->rows(3)
                            ->helperText('Optional extra notice or tips appended to the LMS guide.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /** @return array<string,string> */
    public function placeholders(): array
    {
        return T::placeholders();
    }

    /** HTML preview of one of the two emails with sample data (uses what is typed, even before saving). */
    public function preview(string $who): array
    {
        $values = T::sampleValues();

        return [
            'subject' => T::subject((string) ($this->data[$who.'_subject'] ?? ''), $values),
            'html' => T::bodyHtml((string) ($this->data[$who.'_body'] ?? ''), $values, isStudentEmail: $who === 'student'),
        ];
    }

    /** HTML preview of the LMS Access Guide as sent to students. */
    public function previewGuide(): string
    {
        $values = T::sampleValues();

        return view('emails.partials.lms-guide', [
            'studentEmail' => $values['{student_email}'],
            'portalUrl' => (string) ($this->data['lms_access_guide_url'] ?? 'https://lms.mymerchantnavy.com/login?ref=portal'),
            'courseTitle' => $values['{course_names}'],
            'supportEmail' => (string) Setting::get('support_email', 'support.mymerchantnavy@gmail.com'),
            'supportWhatsapp' => (string) Setting::get('support_whatsapp_number', '919911223344'),
            'customNote' => (string) ($this->data['lms_access_guide_custom_note'] ?? ''),
        ])->render();
    }

    public function save(): void
    {
        $d = $this->form->getState();
        $keys = T::KEYS;

        Setting::set($keys['admin_enabled'], $d['admin_enabled'] ? '1' : '0', 'Send the purchase alert email to admins.');
        Setting::set($keys['admin_recipients'], implode(', ', preg_split('/[\s,;]+/', trim($d['admin_recipients']), -1, PREG_SPLIT_NO_EMPTY)), 'Admin email addresses that receive purchase alerts.');
        Setting::set($keys['admin_subject'], $d['admin_subject'], 'Subject of the purchase alert email.');
        Setting::set($keys['admin_body'], $d['admin_body'], 'Body of the purchase alert email.');
        Setting::set($keys['student_enabled'], $d['student_enabled'] ? '1' : '0', 'Send the purchase confirmation email to students.');
        Setting::set($keys['student_subject'], $d['student_subject'], 'Subject of the student purchase email.');
        Setting::set($keys['student_body'], $d['student_body'], 'Body of the student purchase email.');

        Setting::set('include_guide_in_purchase_email', $d['include_guide_in_purchase_email'] ? '1' : '0', 'Include LMS access guide in purchase confirmation emails.');
        Setting::set('lms_access_guide_target', (string) ($d['lms_access_guide_target'] ?? 'all_students'), 'When to include the LMS access guide: manual_only, all_students, or disabled.');
        Setting::set('lms_access_guide_url', (string) ($d['lms_access_guide_url'] ?? 'https://lms.mymerchantnavy.com/login?ref=portal'), 'Student portal login URL in the access guide.');
        Setting::set('lms_access_guide_custom_note', (string) ($d['lms_access_guide_custom_note'] ?? ''), 'Optional extra notes in student LMS access guide.');

        ActivityLog::record(
            event: 'purchase_emails.updated',
            description: 'Super Admin updated the purchase email and LMS guide settings.',
            properties: [
                'admin_recipients' => $d['admin_recipients'],
                'admin_enabled' => (bool) $d['admin_enabled'],
                'student_enabled' => (bool) $d['student_enabled'],
                'include_guide_in_purchase_email' => (bool) $d['include_guide_in_purchase_email'],
                'lms_access_guide_target' => $d['lms_access_guide_target'] ?? 'all_students',
            ],
            admin: auth('admin')->user()
        );

        Notification::make()->title('Email settings saved')->body('Course assignment and purchase emails will use these settings.')->success()->send();
    }

    public function sendIndividualGuide(): void
    {
        $email = trim((string) $this->individual_guide_email);
        if (empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Notification::make()->title('Invalid Email Address')->body('Please enter a valid student email address.')->danger()->send();
            return;
        }

        $courseTitle = trim((string) $this->individual_guide_course) ?: 'Your Enrolled Course';
        $portalUrl = (string) Setting::get('lms_access_guide_url', rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/login?ref=portal');
        $supportEmail = (string) Setting::get('support_email', 'support.mymerchantnavy@gmail.com');
        $customNote = (string) Setting::get('lms_access_guide_custom_note', '');

        $guideHtml = view('emails.partials.lms-guide', [
            'studentEmail' => $email,
            'portalUrl' => $portalUrl,
            'courseTitle' => $courseTitle,
            'supportEmail' => $supportEmail,
            'customNote' => $customNote,
        ])->render();

        try {
            Mail::to($email)->sendNow(new PurchaseMail(
                'Welcome to My Merchant Navy - LMS Quick-Start Guide',
                $guideHtml,
                'LMS Quick-Start & Navigation Guide',
            ));

            ActivityLog::record(
                event: 'lms_guide.individual_sent',
                description: "Super Admin dispatched individual LMS guide to {$email}",
                properties: ['recipient' => $email, 'course' => $courseTitle],
                admin: auth('admin')->user()
            );

            $this->individual_guide_email = '';
            $this->individual_guide_course = '';

            Notification::make()
                ->title('LMS Guide Sent Successfully')
                ->body("The navigation guide email was delivered to {$email}.")
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Could not send email')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function resetToDefault(): void
    {
        foreach (T::defaults() as $key => $value) {
            Setting::set($key, $value);
        }
        Setting::set('lms_access_guide_target', 'all_students');
        Setting::set('lms_access_guide_url', rtrim((string) config('lms.student_app_url', 'https://lms.mymerchantnavy.com'), '/').'/login?ref=portal');
        Setting::set('lms_access_guide_custom_note', '');

        $this->form->fill($this->currentValues());

        Notification::make()->title('Default wording restored')->success()->send();
    }

    /** Sends both emails, filled with sample data, to the logged-in admin so they can see the real thing. */
    public function sendTest(): void
    {
        $to = auth('admin')->user()?->email;
        $values = T::sampleValues();

        try {
            foreach (['admin' => 'New course purchase', 'student' => 'Your purchase is confirmed'] as $who => $heading) {
                Mail::to($to)->sendNow(new PurchaseMail(
                    '[TEST] '.T::subject((string) ($this->data[$who.'_subject'] ?? ''), $values),
                    T::bodyHtml((string) ($this->data[$who.'_body'] ?? ''), $values),
                    $heading,
                ));
            }
            Notification::make()->title('Test emails sent')->body("Two sample emails were sent to {$to}.")->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Could not send the test email')->body($e->getMessage())->danger()->send();
        }
    }
}
