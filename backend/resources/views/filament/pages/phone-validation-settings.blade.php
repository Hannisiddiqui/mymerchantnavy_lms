<x-filament-panels::page>
    <x-filament::callout
        color="info"
        icon="heroicon-o-phone"
        heading="Phone Number & Telecom Validation Settings"
    >
        <x-slot name="description">
            Control live phone number validation for WordPress forms and external student lead capture. 
            You can keep this disabled until you purchase a subscription plan from Numverify, AbstractAPI, or Twilio.
            When disabled, leads use local Indian numbering plan rules without incurring third-party API costs.
        </x-slot>
    </x-filament::callout>

    <form wire:submit="save" class="mt-6 space-y-6">
        {{ $this->form }}

        <div class="flex items-center gap-4 mt-6 pt-5 border-t border-gray-200 dark:border-gray-800">
            <x-filament::button type="submit" size="lg" icon="heroicon-o-check">
                Save Phone Validation Settings
            </x-filament::button>
        </div>
    </form>

    {{-- Live Testing Card --}}
    <div class="mt-8 p-6 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm">
        <h3 class="text-base font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2">
            <x-filament::icon icon="heroicon-o-play" class="w-5 h-5 text-primary-500" />
            Test Phone Number Validation
        </h3>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Test any 10-digit mobile number against the currently active settings.
        </p>

        <div class="mt-4 flex flex-col sm:flex-row items-center gap-3">
            <div class="w-full sm:w-80">
                <input
                    type="text"
                    wire:model="testPhone"
                    placeholder="Enter 10-digit number (e.g. 9820123456)"
                    class="w-full px-3.5 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-primary-500"
                />
            </div>
            <x-filament::button wire:click="runTest" type="button" icon="heroicon-o-magnifying-glass">
                Run Validation Test
            </x-filament::button>
        </div>

        @if($testResult)
            <div class="mt-4 p-4 rounded-lg border {{ $testResult['valid'] ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800' : 'bg-red-50 dark:bg-red-950/40 border-red-200 dark:border-red-800' }}">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-sm {{ $testResult['valid'] ? 'text-emerald-800 dark:text-emerald-300' : 'text-red-800 dark:text-red-300' }}">
                        {{ $testResult['valid'] ? '✓ VALID NUMBER' : '✗ INVALID NUMBER' }}
                    </span>
                    <span class="text-xs px-2 py-0.5 rounded-full font-mono bg-white dark:bg-gray-800 border {{ $testResult['valid'] ? 'border-emerald-300 text-emerald-700' : 'border-red-300 text-red-700' }}">
                        Provider: {{ strtoupper($testResult['provider'] ?? 'none') }}
                    </span>
                </div>
                <p class="text-sm mt-1 {{ $testResult['valid'] ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400' }}">
                    {{ $testResult['message'] ?? '' }}
                </p>
                @if(!empty($testResult['carrier']))
                    <p class="text-xs text-gray-600 dark:text-gray-400 mt-2">
                        <strong>Carrier:</strong> {{ $testResult['carrier'] }} | <strong>Type:</strong> {{ $testResult['line_type'] ?? 'mobile' }}
                    </p>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>

