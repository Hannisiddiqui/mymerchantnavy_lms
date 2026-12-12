<?php

namespace App\Filament\Pages;

use App\Models\ActivityLog;
use App\Models\Enrollment;
use App\Services\Purchases\RazorpayClient;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Super Admin: Easy Razorpay Connect & Multi-App Control across API, LMS In-App Purchase, and WordPress.
 */
class RazorpaySettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Razorpay';

    protected static ?string $navigationLabel = 'Razorpay';

    protected string $view = 'filament.pages.razorpay-settings';

    public ?array $data = [];

    /** @var array<int,array<string,mixed>> */
    public array $payments = [];

    public ?string $paymentsError = null;

    public ?array $found = null;

    public ?string $foundError = null;

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public function mount(): void
    {
        $client = app(RazorpayClient::class);
        $this->form->fill([
            'mode' => $client->rawMode(),
            'enabled' => $client->enabled(),
            'lms_inapp_enabled' => filter_var(\App\Models\Setting::get('razorpay_lms_inapp_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'wp_enabled' => filter_var(\App\Models\Setting::get('razorpay_wp_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'test_key_id' => $client->keyId('test'),
            'test_key_secret' => '',
            'test_webhook_secret' => '',
            'live_key_id' => $client->keyId('live'),
            'live_key_secret' => '',
            'live_webhook_secret' => '',
            'lookup_id' => '',
        ]);
        if ($client->configured()) {
            $this->refreshPayments();
        }
    }

    public function connected(): bool
    {
        return app(RazorpayClient::class)->configured();
    }

    public function mode(): string
    {
        return app(RazorpayClient::class)->mode();
    }

    public function form(Schema $schema): Schema
    {
        $client = app(RazorpayClient::class);

        return $schema
            ->statePath('data')
            ->components([
                Section::make('1. Easy Razorpay Connect (API + LMS App + WordPress)')
                    ->description('Control Test/Live mode and enable or disable Razorpay across API, LMS In-App Purchases, and WordPress Website from one place.')
                    ->schema([
                        Select::make('mode')
                            ->label('Active Razorpay Environment')
                            ->options([
                                'test' => 'Test / Sandbox Mode (rzp_test_...)',
                                'live' => 'Live Production Mode (rzp_live_...)',
                            ])
                            ->default('test')
                            ->required()
                            ->helperText('Switch between Test API and Live API anytime without losing either set of keys.'),
                        Toggle::make('enabled')
                            ->label('Enable Razorpay Gateway Globally')
                            ->default(true)
                            ->helperText('Master switch for Razorpay payments across all platforms.'),
                        Toggle::make('lms_inapp_enabled')
                            ->label('Enable In-App Purchase in LMS App (lms.mymerchantnavy.com)')
                            ->default(true)
                            ->helperText('Lets logged-in students buy batches & passes directly inside the LMS app.'),
                        Toggle::make('wp_enabled')
                            ->label('Enable Razorpay Checkout on WordPress (mymerchantnavy.com)')
                            ->default(true)
                            ->helperText('Syncs the active Test/Live keys & enabled status automatically to WordPress plugins.'),
                    ])->columns(2),
                Section::make('2. Test API Keys (Sandbox)')
                    ->description('Paste Razorpay Test keys here (Razorpay Dashboard > Test Mode > Account & Settings > API Keys).')
                    ->schema([
                        TextInput::make('test_key_id')->label('Test Key ID')->placeholder('rzp_test_...'),
                        TextInput::make('test_key_secret')->label('Test Key Secret')->password()->revealable()
                            ->placeholder($client->hasSecret('test') ? 'Saved (leave blank to keep)' : 'Enter Test Key Secret'),
                        TextInput::make('test_webhook_secret')->label('Test Webhook Secret (Optional)')->password()->revealable()
                            ->placeholder($client->hasWebhookSecret('test') ? 'Saved (leave blank to keep)' : 'Enter Test Webhook Secret'),
                    ])->columns(3),
                Section::make('3. Live API Keys (Production)')
                    ->description('Your Live production keys remain safely stored even while testing in Test Mode.')
                    ->schema([
                        TextInput::make('live_key_id')->label('Live Key ID')->placeholder('rzp_live_...'),
                        TextInput::make('live_key_secret')->label('Live Key Secret')->password()->revealable()
                            ->placeholder($client->hasSecret('live') ? 'Saved (leave blank to keep)' : 'Enter Live Key Secret'),
                        TextInput::make('live_webhook_secret')->label('Live Webhook Secret (Optional)')->password()->revealable()
                            ->placeholder($client->hasWebhookSecret('live') ? 'Saved (leave blank to keep)' : 'Enter Live Webhook Secret'),
                    ])->columns(3),
                Section::make('4. Find a payment')
                    ->description('Paste a payment ID (pay_…) or order ID (order_…) from a student or purchase email.')
                    ->schema([
                        TextInput::make('lookup_id')->label('Payment or order ID')->placeholder('pay_XXXXXXXXXXXXXX'),
                    ]),
            ]);
    }

    public function saveKeys(): void
    {
        $d = $this->form->getState();
        RazorpayClient::saveUnifiedConfig($d);
        $this->data['test_key_secret'] = '';
        $this->data['test_webhook_secret'] = '';
        $this->data['live_key_secret'] = '';
        $this->data['live_webhook_secret'] = '';

        $client = app(RazorpayClient::class);

        ActivityLog::record(
            event: 'razorpay.keys_updated',
            description: 'Super Admin updated unified Razorpay settings (Mode: '.$client->mode().', In-App: '.($client->inAppEnabled() ? 'ON' : 'OFF').', WP: '.($client->wpEnabled() ? 'ON' : 'OFF').').',
            properties: ['mode' => $client->rawMode(), 'key_id' => $client->keyId()],
            admin: auth('admin')->user()
        );

        $test = $client->test();
        $test['ok']
            ? Notification::make()->title('Razorpay Connected Across API, LMS App & WordPress')->body('Verified working in '.$client->mode().' mode ('.$client->keyId().').')->success()->send()
            : Notification::make()->title('Settings saved, but Razorpay check failed for '.$client->mode().' mode')->body((string) $test['error'])->danger()->send();

        $this->refreshPayments();
    }

    public function refreshPayments(): void
    {
        $res = app(RazorpayClient::class)->recentPayments(25);
        $this->paymentsError = $res['error'];
        $items = $res['data']['items'] ?? [];

        $given = Enrollment::whereIn('payment_id', array_column($items, 'id') ?: [''])->pluck('payment_id')->all();

        $this->payments = array_map(fn (array $p) => [
            'id' => $p['id'],
            'order_id' => $p['order_id'] ?? null,
            'status' => $p['status'] ?? '',
            'amount' => ((int) ($p['amount'] ?? 0)) / 100,
            'email' => $p['email'] ?? '',
            'contact' => $p['contact'] ?? '',
            'method' => $p['method'] ?? '',
            'created' => isset($p['created_at']) ? date('d M Y, h:i A', (int) $p['created_at']) : '',
            // captured money with no course given = the case to look at
            'course_given' => in_array($p['id'], $given, true),
        ], $items);
    }

    public function lookup(): void
    {
        $this->found = null;
        $this->foundError = null;
        $id = trim((string) ($this->data['lookup_id'] ?? ''));
        if ($id === '') {
            $this->foundError = 'Paste a payment or order ID first.';

            return;
        }
        $res = app(RazorpayClient::class)->lookup($id);
        if (! $res['ok']) {
            $this->foundError = $res['error'];

            return;
        }
        $d = $res['data'];
        $paymentIds = isset($d['_payments']) ? array_column($d['_payments'], 'id') : [$d['id'] ?? ''];
        $this->found = [
            'id' => $d['id'] ?? $id,
            'status' => $d['status'] ?? '',
            'amount' => ((int) ($d['amount'] ?? 0)) / 100,
            'email' => $d['email'] ?? ($d['notes']['email'] ?? ''),
            'contact' => $d['contact'] ?? '',
            'method' => $d['method'] ?? '',
            'order_id' => $d['order_id'] ?? ($d['id'] ?? ''),
            'error' => $d['error_description'] ?? null,
            'course_given' => Enrollment::whereIn('payment_id', array_filter($paymentIds))->exists(),
        ];
    }
}
