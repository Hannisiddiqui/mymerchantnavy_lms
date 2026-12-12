@php
    $testResult = $testOtpResult ?? null;
    $provider = $providerName ?? 'free_instant';
    $support = $supportNumber ?? '9205914737';
@endphp

<div class="space-y-4">
    {{-- Header & Active Gateway Status --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-100 dark:border-gray-800">
        <p class="text-xs text-gray-500 dark:text-gray-400">
            Verify real-time delivery, provider latency, and SMS / WhatsApp connectivity before going live with students.
        </p>
        <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800/60 text-xs font-semibold text-blue-700 dark:text-blue-300 shrink-0 self-start sm:self-auto">
            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
            <span>Gateway: {{ strtoupper($provider) }}</span>
        </div>
    </div>

    {{-- Input & Trigger Row --}}
    <div>
        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 mb-2">
            Recipient Mobile Number (India)
        </label>
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
            <div class="relative flex-1 flex items-center rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-850 shadow-xs focus-within:ring-2 focus-within:ring-primary-500 focus-within:border-primary-500 transition-all overflow-hidden">
                <div class="flex items-center gap-1.5 px-3 py-2 bg-gray-50 dark:bg-gray-800 border-r border-gray-200 dark:border-gray-700 text-xs font-bold text-gray-700 dark:text-gray-200 select-none">
                    <span>🇮🇳</span>
                    <span>+91</span>
                </div>
                <input
                    type="tel"
                    wire:model="testPhone"
                    maxlength="10"
                    placeholder="Enter 10-digit number (e.g. 9205914737)"
                    class="w-full px-3 py-2 text-sm font-semibold tracking-wide bg-transparent border-none text-gray-900 dark:text-gray-100 placeholder:text-gray-400 placeholder:font-normal focus:outline-none focus:ring-0"
                    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);"
                />
            </div>

            <x-filament::button
                wire:click="sendTestOtp"
                wire:loading.attr="disabled"
                type="button"
                icon="heroicon-o-paper-airplane"
                color="primary"
            >
                <span wire:loading.remove wire:target="sendTestOtp">
                    Send Live Test OTP
                </span>
                <span wire:loading wire:target="sendTestOtp">
                    Dispatching...
                </span>
            </x-filament::button>
        </div>

        {{-- Quick Number Presets --}}
        <div class="mt-2.5 flex flex-wrap items-center gap-2">
            <span class="text-xs text-gray-400 dark:text-gray-500 font-medium">Quick Fill:</span>
            <button
                type="button"
                wire:click="fillTestPhone('{{ $support }}')"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-300 transition-colors"
            >
                <span>Support Number ({{ substr($support, -10) }})</span>
            </button>
            <button
                type="button"
                wire:click="fillTestPhone('9876543210')"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-300 transition-colors"
            >
                <span>Demo (9876543210)</span>
            </button>
        </div>
    </div>

    {{-- Live Result Feedback Card --}}
    @if($testResult)
        <div class="mt-3 p-4 rounded-xl border {{ $testResult['success'] ? 'border-emerald-200 dark:border-emerald-800/80 bg-emerald-50/70 dark:bg-emerald-950/30' : 'border-rose-200 dark:border-rose-800/80 bg-rose-50/70 dark:bg-rose-950/30' }}">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-start gap-3">
                    <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 {{ $testResult['success'] ? 'bg-emerald-500 text-white' : 'bg-rose-500 text-white' }}">
                        @if($testResult['success'])
                            <x-filament::icon icon="heroicon-o-check" class="w-4 h-4 stroke-[2.5]" />
                        @else
                            <x-filament::icon icon="heroicon-o-x-mark" class="w-4 h-4 stroke-[2.5]" />
                        @endif
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-bold {{ $testResult['success'] ? 'text-emerald-900 dark:text-emerald-200' : 'text-rose-900 dark:text-rose-200' }}">
                                {{ $testResult['success'] ? 'OTP Dispatched Successfully' : 'Delivery Attempt Failed' }}
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-white dark:bg-gray-900 border {{ $testResult['success'] ? 'border-emerald-300 dark:border-emerald-700 text-emerald-800 dark:text-emerald-300' : 'border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-300' }}">
                                Provider: {{ $testResult['provider'] }}
                            </span>
                            @if(!empty($testResult['time']))
                                <span class="text-xs text-gray-500 dark:text-gray-400">
                                    • {{ $testResult['time'] }}
                                </span>
                            @endif
                        </div>
                        <p class="text-xs mt-1 {{ $testResult['success'] ? 'text-emerald-800 dark:text-emerald-300' : 'text-rose-800 dark:text-rose-300' }}">
                            {{ $testResult['message'] }}
                        </p>
                    </div>
                </div>

                {{-- Highlighted Code Display if Free or Log Mode --}}
                @if(!empty($testResult['code']))
                    <div class="shrink-0 px-3 py-2 rounded-lg bg-white dark:bg-gray-900 border border-emerald-300 dark:border-emerald-700 shadow-xs flex items-center gap-2.5">
                        <div class="text-left">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Generated OTP</div>
                            <div class="text-lg font-mono font-extrabold text-emerald-600 dark:text-emerald-400 tracking-wider">
                                {{ $testResult['code'] }}
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
