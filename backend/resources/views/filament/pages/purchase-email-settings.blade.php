<x-filament-panels::page>
    <x-filament::callout color="info" icon="heroicon-o-information-circle" heading="Two emails go out after every successful payment">
        <x-slot name="description">
            The student gets a confirmation with the course, validity and access link. The admin address(es) get an alert with the
            student's details, amount, order and payment IDs, so a stuck payment can be checked straight away.
        </x-slot>
    </x-filament::callout>

    <form wire:submit="save" class="mmn-stack">
        <div class="mmn-two-col">
            <div>{{ $this->form }}</div>

            <aside class="mmn-side">
                <div class="mmn-card">
                    <div class="mmn-stat-label">Placeholders</div>
                    <p class="mmn-muted">Type these in the subject or message. They are replaced with the real details.</p>
                    <ul class="mmn-chip-list">
                        @foreach ($this->placeholders() as $token => $meaning)
                            <li><code>{{ $token }}</code><span>{{ $meaning }}</span></li>
                        @endforeach
                    </ul>
                </div>
            </aside>
        </div>

        <div class="mmn-actions">
            <x-filament::button type="submit" size="lg" icon="heroicon-o-check">Save purchase emails</x-filament::button>
            <x-filament::button type="button" color="gray" icon="heroicon-o-paper-airplane" wire:click="sendTest" wire:loading.attr="disabled">Send me a test</x-filament::button>
            <x-filament::button type="button" color="danger" outlined icon="heroicon-o-arrow-path" wire:click="resetToDefault"
                wire:confirm="Restore the default wording for both emails? Your changes will be lost.">Restore defaults</x-filament::button>
        </div>
    </form>

    <!-- Individual Student Dispatch Card -->
    <div class="mmn-card" style="margin-top:20px;border:1px solid #bfdbfe;background:#eff6ff">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px">
            <div>
                <div style="font-weight:700;font-size:15px;color:#0b1e3d">Send LMS Guide to an Individual Student</div>
                <p style="margin:3px 0 0;font-size:12.5px;color:#475569">Enter any student email address below to dispatch this onboarding guide immediately.</p>
            </div>
            <span style="display:inline-block;background:#2563eb;color:#ffffff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:12px">
                Direct Dispatch
            </span>
        </div>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
            <div style="flex:1.2;min-width:240px">
                <input type="email" wire:model.defer="individual_guide_email" placeholder="student@example.com (Required)" class="fi-input" style="width:100%;padding:9px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:13.5px;background:#ffffff;color:#0f172a">
            </div>
            <div style="flex:1;min-width:200px">
                <input type="text" wire:model.defer="individual_guide_course" placeholder="Course name (Optional, e.g. IMU-CET Foundation)" class="fi-input" style="width:100%;padding:9px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:13.5px;background:#ffffff;color:#0f172a">
            </div>
            <div>
                <x-filament::button type="button" wire:click="sendIndividualGuide" wire:loading.attr="disabled" icon="heroicon-o-paper-airplane">
                    Send LMS Guide Now
                </x-filament::button>
            </div>
        </div>
    </div>

    <div class="mmn-two-col mmn-preview-row">
        @foreach (['admin' => 'Admin email preview', 'student' => 'Student email preview'] as $who => $label)
            @php($p = $this->preview($who))
            <div class="mmn-card">
                <div class="mmn-stat-label">{{ $label }} (sample data)</div>
                <p class="mmn-preview-subject">{{ $p['subject'] }}</p>
                <div class="mmn-preview-body">{!! $p['html'] !!}</div>
            </div>
        @endforeach
    </div>

    <div class="mmn-card" style="margin-top:20px">
        <div class="mmn-stat-label">Student LMS Access Guide Preview (Sample Data)</div>
        <p class="mmn-muted" style="margin:4px 0 14px">This step-by-step onboarding guide is sent to students when courses are assigned or purchased based on your target setting.</p>
        <div class="mmn-preview-body" style="background:#ffffff;padding:12px;border-radius:12px">
            {!! $this->previewGuide() !!}
        </div>
    </div>
</x-filament-panels::page>
