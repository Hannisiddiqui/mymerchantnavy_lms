<?php

namespace App\Filament\Pages;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Phone\PhoneValidationService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Super Admin & Admin Phone Number Validation Settings.
 * Manage third-party phone verification provider, API keys, and caching.
 */
class PhoneValidationSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-phone';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 11;

    protected static ?string $title = 'Phone Number Validation';

    protected static ?string $navigationLabel = 'Phone Validation';

    protected string $view = 'filament.pages.phone-validation-settings';

    public ?array $data = [];

    public ?string $testPhone = '';

    public ?array $testResult = null;

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'phone_validation_enabled' => filter_var(Setting::get('phone_validation_enabled', false), FILTER_VALIDATE_BOOLEAN),
            'phone_validation_provider' => Setting::get('phone_validation_provider', 'disabled'),
            'phone_validation_api_key' => Setting::get('phone_validation_api_key', ''),
            'phone_validation_twilio_sid' => Setting::get('phone_validation_twilio_sid', ''),
            'phone_validation_custom_endpoint' => Setting::get('phone_validation_custom_endpoint', ''),
            'phone_validation_cache_enabled' => filter_var(Setting::get('phone_validation_cache_enabled', true), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Third-Party Telecom Phone Validation')
                    ->description('Enable live carrier lookups to verify if student mobile numbers are active and not disconnected. You can keep this disabled until you purchase a subscription plan.')
                    ->schema([
                        Toggle::make('phone_validation_enabled')
                            ->label('Enable Third-Party Phone Validation')
                            ->helperText('When turned off, the API falls back to free structural validation without calling external paid services.')
                            ->default(false),

                        Select::make('phone_validation_provider')
                            ->label('Lookup Service Provider')
                            ->options([
                                'disabled'  => 'Disabled (Allow all structurally valid Indian numbers)',
                                'local'     => 'Local Only (Indian DoT Numbering Plan + Anti-Spam)',
                                'numverify' => 'Numverify (apilayer.com)',
                                'abstract'  => 'AbstractAPI (phonevalidation.abstractapi.com)',
                                'twilio'    => 'Twilio Lookup v2',
                                'custom'    => 'Custom Partner / Webhook API',
                            ])
                            ->default('disabled')
                            ->required(),

                        TextInput::make('phone_validation_api_key')
                            ->label('Provider API Key / Auth Token')
                            ->helperText('Enter the API key supplied by your paid phone validation provider (e.g. Numverify, AbstractAPI, or Twilio Auth Token).')
                            ->password()
                            ->revealable(),

                        TextInput::make('phone_validation_twilio_sid')
                            ->label('Twilio Account SID (Twilio only)')
                            ->helperText('Required only if Twilio Lookup is selected as the provider.'),

                        TextInput::make('phone_validation_custom_endpoint')
                            ->label('Custom Webhook Endpoint URL (Custom only)')
                            ->helperText('Custom REST URL that accepts POST { "phone": "...", "country_code": "IN" }.')
                            ->url(),

                        Toggle::make('phone_validation_cache_enabled')
                            ->label('Cache Successful Lookups (Recommended)')
                            ->helperText('Caches carrier validation results for 24 hours to prevent burning paid API credits on repeated student submissions.')
                            ->default(true),
                    ]),
            ]);
    }

    public function save(): void
    {
        $formData = $this->form->getState();

        Setting::set('phone_validation_enabled', $formData['phone_validation_enabled'] ? '1' : '0', 'Enable or disable third-party phone validation.');
        Setting::set('phone_validation_provider', $formData['phone_validation_provider'], 'Selected phone validation provider.');
        Setting::set('phone_validation_api_key', $formData['phone_validation_api_key'] ?? '', 'Phone validation API key.');
        Setting::set('phone_validation_twilio_sid', $formData['phone_validation_twilio_sid'] ?? '', 'Twilio Account SID for phone lookup.');
        Setting::set('phone_validation_custom_endpoint', $formData['phone_validation_custom_endpoint'] ?? '', 'Custom webhook endpoint URL.');
        Setting::set('phone_validation_cache_enabled', $formData['phone_validation_cache_enabled'] ? '1' : '0', 'Cache phone validation results.');

        ActivityLog::record(
            event: 'system.phone_validation_updated',
            description: 'Super Admin updated Phone Validation Settings.',
            properties: [
                'enabled'  => (bool) $formData['phone_validation_enabled'],
                'provider' => $formData['phone_validation_provider'],
            ],
            admin: auth('admin')->user()
        );

        Notification::make()
            ->title('Settings Saved Successfully')
            ->body('Phone validation configuration has been saved.')
            ->success()
            ->send();
    }

    public function runTest(): void
    {
        if (empty($this->testPhone)) {
            Notification::make()->title('Please enter a phone number to test')->warning()->send();
            return;
        }

        $service = app(PhoneValidationService::class);
        $this->testResult = $service->validate($this->testPhone);

        Notification::make()
            ->title($this->testResult['valid'] ? 'Phone Number Valid' : 'Phone Number Invalid')
            ->body($this->testResult['message'] ?? 'Validation check completed.')
            ->color($this->testResult['valid'] ? 'success' : 'danger')
            ->send();
    }
}

