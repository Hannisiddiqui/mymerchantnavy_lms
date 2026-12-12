<x-filament-panels::page>
    <x-filament::callout
        color="primary"
        icon="heroicon-o-paint-brush"
        heading="Student Login Page Customizer & Authentication Manager"
    >
        <x-slot name="description">
            Customize every aspect of the student login experience: toggle between Mobile Number OTP (SMS) and Email OTP, edit page headings, subtitles, side banner text, hero images, feature checklists, and WhatsApp support buttons.
        </x-slot>
    </x-filament::callout>

    @php
        $formData = $data ?? [];
        $loginMethod = $formData['login_method'] ?? 'phone';
        $pageTitle = $formData['login_page_title'] ?? 'Welcome aboard';
        $pageSubtitle = $formData['login_page_subtitle'] ?? "Log in with your registered mobile number. We'll send you an OTP.";
        $alertBanner = $formData['login_page_alert_banner'] ?? '';
        $footerNotice = $formData['login_page_footer_notice'] ?? 'Use the same mobile number you registered with or used while purchasing your course.';
        $whatsappSupport = $formData['login_page_whatsapp_support'] ?? '';

        $bannerBadge = $formData['login_banner_badge'] ?? 'Student Dashboard';
        $bannerHeading = $formData['login_banner_heading'] ?? 'From Aspirant to Officer.';
        $bannerDesc = $formData['login_banner_description'] ?? 'Your lectures, notes, practice tests and mock exams — all in one place.';
        $rawFeatures = $formData['login_banner_features'] ?? [
            'Chapterwise Basic Material',
            'Multiple Practice Tests for Each Chapter',
            'Practice Ladder for Each Chapter',
            'IMU-CET & Sponsorship Guidance',
        ];
        if (is_string($rawFeatures)) {
            $rawFeatures = json_decode($rawFeatures, true) ?: [];
        }
        $bannerFeatures = is_array($rawFeatures) && count($rawFeatures) > 0 ? $rawFeatures : [
            'Chapterwise Basic Material',
            'Multiple Practice Tests for Each Chapter',
            'Practice Ladder for Each Chapter',
            'IMU-CET & Sponsorship Guidance',
        ];
    @endphp

    {{-- Scoped Styles for Pixel-Perfect Live Student Login Page Preview --}}
    <style>
        .slp-wrapper {
            margin-top: 1.5rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.06), 0 2px 4px -2px rgba(0,0,0,0.04);
            overflow: hidden;
        }
        .dark .slp-wrapper {
            background: #0f172a;
            border-color: #334155;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.4);
        }
        .slp-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
            padding: 0.75rem 1.25rem;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .dark .slp-topbar {
            background: #1e293b;
            border-bottom-color: #334155;
        }
        .slp-topbar-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        .slp-topbar-title {
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #475569;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }
        .dark .slp-topbar-title {
            color: #cbd5e1;
        }
        .slp-topbar-badge {
            font-size: 0.6875rem;
            font-weight: 700;
            padding: 0.2rem 0.6rem;
            border-radius: 9999px;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }
        .dark .slp-topbar-badge {
            background: rgba(30, 58, 138, 0.4);
            color: #93c5fd;
            border-color: rgba(96, 165, 250, 0.3);
        }
        .slp-topbar-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .slp-device-switch {
            display: inline-flex;
            background: #e2e8f0;
            border-radius: 0.5rem;
            padding: 0.15rem;
            gap: 0.15rem;
        }
        .dark .slp-device-switch {
            background: #0f172a;
        }
        .slp-device-btn {
            border: none;
            background: transparent;
            font-size: 0.6875rem;
            font-weight: 600;
            padding: 0.25rem 0.55rem;
            border-radius: 0.375rem;
            color: #64748b;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .slp-device-btn.active {
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 1px 2px rgba(0,0,0,0.06);
        }
        .dark .slp-device-btn.active {
            background: #334155;
            color: #ffffff;
        }
        .slp-toggle-btn {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            color: #475569;
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.3rem 0.75rem;
            border-radius: 0.5rem;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .slp-toggle-btn:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .dark .slp-toggle-btn {
            background: #0f172a;
            border-color: #475569;
            color: #cbd5e1;
        }
        .dark .slp-toggle-btn:hover {
            background: #334155;
            color: #ffffff;
        }

        /* Mock browser chrome */
        .slp-browser-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.5rem 1rem;
            background: #f1f5f9;
            border-bottom: 1px solid #e2e8f0;
        }
        .dark .slp-browser-header {
            background: #182234;
            border-bottom-color: #334155;
        }
        .slp-dots {
            display: flex;
            align-items: center;
            gap: 0.375rem;
        }
        .slp-dot {
            width: 0.625rem;
            height: 0.625rem;
            border-radius: 50%;
        }
        .slp-dot-red { background: #ef4444; }
        .slp-dot-yellow { background: #f59e0b; }
        .slp-dot-green { background: #10b981; }

        .slp-address-bar {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.2rem 1.25rem;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 9999px;
            font-size: 0.6875rem;
            color: #64748b;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }
        .dark .slp-address-bar {
            background: #0f172a;
            border-color: #334155;
            color: #94a3b8;
        }

        /* Main split screen */
        .slp-viewport {
            transition: all 0.2s ease;
        }
        .slp-viewport.mode-mobile {
            max-width: 420px;
            margin: 1.5rem auto;
            border-radius: 1.5rem;
            overflow: hidden;
            border: 8px solid #1e293b;
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1);
        }
        .slp-viewport.mode-mobile .slp-banner-side {
            display: none;
        }
        .slp-viewport.mode-mobile .slp-split-grid {
            grid-template-columns: 1fr;
            min-height: auto;
        }

        .slp-split-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
            min-height: 480px;
        }
        @media (max-width: 900px) {
            .slp-split-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Left Side Desktop Banner */
        .slp-banner-side {
            background: linear-gradient(135deg, #071630 0%, #0d2757 50%, #1e3a8a 100%);
            padding: 2.25rem 2.5rem;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }
        .slp-banner-side::after {
            content: '';
            position: absolute;
            top: -60px;
            right: -60px;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.3) 0%, transparent 70%);
            pointer-events: none;
        }
        .slp-brand-logo {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            margin-bottom: 1.75rem;
        }
        .slp-brand-icon {
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 0.6rem;
            background: rgba(59, 130, 246, 0.25);
            border: 1px solid rgba(96, 165, 250, 0.4);
            display: grid;
            place-items: center;
            font-size: 1.1rem;
        }
        .slp-brand-name {
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: 0.02em;
            color: #ffffff;
        }
        .slp-badge-tag {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            background: rgba(30, 58, 138, 0.75);
            border: 1px solid rgba(147, 197, 253, 0.35);
            border-radius: 9999px;
            font-size: 0.6875rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #bfdbfe;
            margin-bottom: 0.85rem;
        }
        .slp-banner-title {
            font-size: 1.75rem;
            font-weight: 800;
            line-height: 1.25;
            color: #ffffff;
            margin: 0 0 0.65rem 0;
        }
        .slp-banner-desc {
            font-size: 0.8125rem;
            line-height: 1.55;
            color: #cbd5e1;
            margin: 0 0 1.5rem 0;
        }
        .slp-features {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
        }
        .slp-feature-item {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            font-size: 0.8125rem;
            color: #e2e8f0;
        }
        .slp-check {
            width: 1.125rem;
            height: 1.125rem;
            border-radius: 50%;
            background: rgba(16, 185, 129, 0.25);
            border: 1px solid rgba(52, 211, 153, 0.5);
            color: #34d399;
            display: grid;
            place-items: center;
            font-size: 0.6875rem;
            font-weight: 800;
            flex-shrink: 0;
        }
        .slp-banner-copyright {
            padding-top: 1.25rem;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            font-size: 0.6875rem;
            color: #94a3b8;
            margin-top: 1.75rem;
        }

        /* Right Side Login Form */
        .slp-form-side {
            background: #ffffff;
            padding: 2.25rem 2.5rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .dark .slp-form-side {
            background: #0f172a;
        }
        .slp-form-card {
            max-width: 360px;
            width: 100%;
            margin: 0 auto;
        }
        .slp-alert-box {
            padding: 0.6rem 0.85rem;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 0.625rem;
            font-size: 0.75rem;
            color: #92400e;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: flex-start;
            gap: 0.4rem;
            line-height: 1.4;
        }
        .dark .slp-alert-box {
            background: rgba(120, 53, 15, 0.25);
            border-color: rgba(245, 158, 11, 0.35);
            color: #fde68a;
        }
        .slp-form-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }
        .slp-icon-box {
            width: 2.75rem;
            height: 2.75rem;
            border-radius: 0.75rem;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            color: #2563eb;
            display: grid;
            place-items: center;
        }
        .dark .slp-icon-box {
            background: rgba(30, 58, 138, 0.35);
            border-color: rgba(96, 165, 250, 0.35);
            color: #60a5fa;
        }
        .slp-mode-pills {
            display: inline-flex;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 0.5rem;
            padding: 0.15rem;
            font-size: 0.6875rem;
            font-weight: 600;
        }
        .dark .slp-mode-pills {
            background: #1e293b;
            border-color: #334155;
        }
        .slp-mode-pill {
            padding: 0.25rem 0.6rem;
            border-radius: 0.375rem;
            color: #64748b;
        }
        .slp-mode-pill.active {
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 1px 2px rgba(0,0,0,0.06);
        }
        .dark .slp-mode-pill.active {
            background: #334155;
            color: #ffffff;
        }
        .slp-heading {
            font-size: 1.5rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 0.35rem 0;
            line-height: 1.25;
        }
        .dark .slp-heading {
            color: #ffffff;
        }
        .slp-subheading {
            font-size: 0.8125rem;
            line-height: 1.45;
            color: #64748b;
            margin: 0 0 1.5rem 0;
        }
        .dark .slp-subheading {
            color: #94a3b8;
        }

        /* Form elements */
        .slp-input-group {
            margin-bottom: 1rem;
        }
        .slp-input-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 0.35rem;
        }
        .dark .slp-input-label {
            color: #cbd5e1;
        }
        .slp-input-field {
            display: flex;
            align-items: center;
            border: 1px solid #cbd5e1;
            border-radius: 0.5rem;
            background: #ffffff;
            overflow: hidden;
            height: 2.75rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.03);
        }
        .dark .slp-input-field {
            background: #1e293b;
            border-color: #475569;
        }
        .slp-prefix {
            padding: 0 0.85rem;
            background: #f8fafc;
            border-right: 1px solid #cbd5e1;
            font-size: 0.8125rem;
            font-weight: 700;
            color: #475569;
            height: 100%;
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }
        .dark .slp-prefix {
            background: #0b1329;
            border-right-color: #475569;
            color: #cbd5e1;
        }
        .slp-control {
            flex: 1;
            padding: 0 0.85rem;
            font-size: 0.8125rem;
            color: #0f172a;
            background: transparent;
            border: none;
            outline: none;
        }
        .dark .slp-control {
            color: #f8fafc;
        }
        .slp-control::placeholder {
            color: #94a3b8;
        }
        .slp-btn {
            width: 100%;
            height: 2.75rem;
            background: #2563eb;
            color: #ffffff;
            font-size: 0.8125rem;
            font-weight: 700;
            border: none;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            box-shadow: 0 2px 4px rgba(37, 99, 235, 0.25);
            cursor: default;
        }
        .slp-whatsapp {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            font-size: 0.75rem;
            font-weight: 600;
            color: #059669;
            margin-top: 0.85rem;
            text-decoration: none;
        }
        .dark .slp-whatsapp {
            color: #34d399;
        }
        .slp-footer {
            font-size: 0.6875rem;
            line-height: 1.45;
            color: #94a3b8;
            margin-top: 1rem;
            text-align: center;
        }
        .dark .slp-footer {
            color: #64748b;
        }
    </style>

    {{-- Live Student Login Page Visual Preview Box --}}
    <div x-data="{ showPreview: true, previewMode: 'desktop' }" class="slp-wrapper">
        <div class="slp-topbar">
            <div class="slp-topbar-left">
                <span class="slp-topbar-title">
                    <x-filament::icon icon="heroicon-o-eye" class="w-4 h-4 text-primary-500" />
                    Live Student Login Page Preview
                </span>
                <span class="slp-topbar-badge">
                    @if($loginMethod === 'both')
                        Hybrid (Mobile / Email)
                    @elseif($loginMethod === 'email')
                        Email OTP
                    @else
                        10-Digit Mobile SMS OTP
                    @endif
                </span>
            </div>
            <div class="slp-topbar-actions">
                <div class="slp-device-switch">
                    <button
                        type="button"
                        x-on:click="previewMode = 'desktop'"
                        class="slp-device-btn"
                        :class="{ 'active': previewMode === 'desktop' }"
                    >
                        💻 Desktop
                    </button>
                    <button
                        type="button"
                        x-on:click="previewMode = 'mobile'"
                        class="slp-device-btn"
                        :class="{ 'active': previewMode === 'mobile' }"
                    >
                        📱 Mobile
                    </button>
                </div>
                <button
                    type="button"
                    x-on:click="showPreview = !showPreview"
                    class="slp-toggle-btn"
                >
                    <span x-show="showPreview">Hide Preview</span>
                    <span x-show="!showPreview" style="display: none;">Show Preview</span>
                </button>
            </div>
        </div>

        <div x-show="showPreview">
            {{-- Mock Browser Window Header --}}
            <div class="slp-browser-header">
                <div class="slp-dots">
                    <span class="slp-dot slp-dot-red"></span>
                    <span class="slp-dot slp-dot-yellow"></span>
                    <span class="slp-dot slp-dot-green"></span>
                </div>
                <div class="slp-address-bar">
                    <svg class="w-3 h-3 text-emerald-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd"/></svg>
                    <span>https://mymerchantnavy.com/login</span>
                </div>
                <div style="width: 48px;"></div>
            </div>

            {{-- Responsive Split Screen Preview --}}
            <div class="slp-viewport" :class="{ 'mode-mobile': previewMode === 'mobile' }">
                <div class="slp-split-grid">
                    {{-- Left Side Banner Mock (Desktop Only) --}}
                    <div class="slp-banner-side">
                        <div>
                            <div class="slp-brand-logo">
                                <div class="slp-brand-icon">⚓</div>
                                <span class="slp-brand-name">My Merchant Navy</span>
                            </div>

                            <span class="slp-badge-tag">
                                {{ $bannerBadge }}
                            </span>

                            <h4 class="slp-banner-title">
                                {{ $bannerHeading }}
                            </h4>

                            <p class="slp-banner-desc">
                                {{ $bannerDesc }}
                            </p>

                            <ul class="slp-features">
                                @foreach(array_slice($bannerFeatures, 0, 4) as $item)
                                    <li class="slp-feature-item">
                                        <span class="slp-check">✓</span>
                                        <span>{{ $item }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="slp-banner-copyright">
                            © {{ date('Y') }} My Merchant Navy — Student Learning Portal
                        </div>
                    </div>

                    {{-- Right Side Login Card Mock --}}
                    <div class="slp-form-side">
                        <div class="slp-form-card">
                            @if(!empty($alertBanner))
                                <div class="slp-alert-box">
                                    <span>📢</span>
                                    <span>{{ $alertBanner }}</span>
                                </div>
                            @endif

                            <div class="slp-form-header">
                                <div class="slp-icon-box">
                                    @if($loginMethod === 'email')
                                        <x-filament::icon icon="heroicon-o-envelope" class="w-6 h-6" />
                                    @else
                                        <x-filament::icon icon="heroicon-o-device-phone-mobile" class="w-6 h-6" />
                                    @endif
                                </div>

                                @if($loginMethod === 'both')
                                    <div class="slp-mode-pills">
                                        <span class="slp-mode-pill active">📱 Mobile</span>
                                        <span class="slp-mode-pill">✉️ Email</span>
                                    </div>
                                @endif
                            </div>

                            <h4 class="slp-heading">
                                {{ $pageTitle }}
                            </h4>

                            <p class="slp-subheading">
                                {{ $pageSubtitle }}
                            </p>

                            <div>
                                <div class="slp-input-group">
                                    <label class="slp-input-label">
                                        {{ $loginMethod === 'email' ? 'Email Address' : 'Mobile Number' }}
                                    </label>
                                    <div class="slp-input-field">
                                        @if($loginMethod !== 'email')
                                            <span class="slp-prefix">🇮🇳 +91</span>
                                        @endif
                                        <input
                                            disabled
                                            type="text"
                                            placeholder="{{ $loginMethod === 'email' ? 'student@example.com' : '98765 43210' }}"
                                            class="slp-control"
                                        />
                                    </div>
                                </div>

                                <button disabled class="slp-btn">
                                    <span>Send OTP</span>
                                    <span>→</span>
                                </button>

                                @if(!empty($whatsappSupport))
                                    <div class="slp-whatsapp">
                                        <span>💬 Need help logging in?</span>
                                        <span style="text-decoration: underline;">Chat on WhatsApp</span>
                                    </div>
                                @endif

                                <p class="slp-footer">
                                    {{ $footerNotice }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Customization Settings Form --}}
    <form wire:submit="save" class="mt-8 space-y-6">
        {{ $this->form }}

        <div class="flex items-center gap-4 mt-6 pt-5 border-t border-gray-200 dark:border-gray-800">
            <x-filament::button type="submit" size="lg" icon="heroicon-o-check">
                Save Login Page Customizations
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
