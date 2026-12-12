<x-filament-panels::page>
    <style>
        .mmn-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        @media (min-width: 1024px) {
            .mmn-stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        .mmn-stat-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 16px 18px;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .dark .mmn-stat-card {
            background: #111827;
            border-color: #1f2937;
        }
        .mmn-stat-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.08);
        }
        .mmn-stat-card.is-active {
            border: 2px solid #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.18);
        }
        .mmn-stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .mmn-stat-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #6b7280;
        }
        .dark .mmn-stat-title {
            color: #9ca3af;
        }
        .mmn-stat-badge {
            font-size: 10px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 9999px;
            background: #2563eb;
            color: #ffffff;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .mmn-doubts-banner {
            margin-bottom: 18px;
            border-radius: 14px;
            border: 1px solid #cbd5e1;
            padding: 16px 20px;
            background: #ffffff;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        }
        .mmn-doubts-banner.is-live {
            border-color: #a7f3d0;
            background: linear-gradient(90deg, #ecfdf5 0%, #ffffff 55%, #ecfdf5 100%);
        }
        .mmn-doubts-banner.is-beta {
            border-color: #fde68a;
            background: linear-gradient(90deg, #fffbeb 0%, #ffffff 55%, #fffbeb 100%);
        }
        .dark .mmn-doubts-banner { background: #111827; border-color: #374151; }
        .mmn-doubts-left { display: flex; align-items: flex-start; gap: 12px; min-width: 0; flex: 1 1 340px; }
        .mmn-doubts-ico { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; flex-shrink: 0; }
        .mmn-doubts-ico.is-live { background: #d1fae5; color: #047857; }
        .mmn-doubts-ico.is-beta { background: #fef3c7; color: #b45309; }
        .mmn-doubts-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; flex-shrink: 0; }
        .mmn-dbtn {
            display: inline-flex; align-items: center; gap: 6px;
            border-radius: 9px; padding: 8px 13px; font-size: 12px; font-weight: 700;
            text-decoration: none; cursor: pointer; border: 1px solid #d1d5db;
            background: #ffffff; color: #1f2937; white-space: nowrap; transition: all .15s;
        }
        .mmn-dbtn:hover { background: #f8fafc; border-color: #9ca3af; }
        .mmn-dbtn-amber { background: #d97706; border-color: #d97706; color: #ffffff; }
        .mmn-dbtn-amber:hover { background: #b45309; }
        .mmn-dbtn-green { background: #059669; border-color: #059669; color: #ffffff; }
        .mmn-dbtn-green:hover { background: #047857; }
        .mmn-dbtn svg, .mmn-doubts-ico svg { width: 16px !important; height: 16px !important; max-width: 16px !important; max-height: 16px !important; flex-shrink: 0; }
        .mmn-stat-value {
            font-size: 26px;
            font-weight: 800;
            color: #111827;
            margin: 6px 0 2px;
            line-height: 1.1;
        }
        .dark .mmn-stat-value {
            color: #ffffff;
        }
        .mmn-stat-desc {
            font-size: 12px;
            color: #6b7280;
            line-height: 1.3;
        }
        .dark .mmn-stat-desc {
            color: #9ca3af;
        }

        .mmn-filter-bar {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 14px 18px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        }
        .dark .mmn-filter-bar {
            background: #111827;
            border-color: #1f2937;
        }
        .mmn-filter-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .mmn-filter-left {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }
        .mmn-filter-label {
            font-size: 12px;
            font-weight: 700;
            color: #374151;
        }
        .dark .mmn-filter-label {
            color: #d1d5db;
        }
        .mmn-filter-select {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 600;
            background: #f9fafb;
            color: #111827;
            cursor: pointer;
        }
        .dark .mmn-filter-select {
            border-color: #374151;
            background: #1f2937;
            color: #f9fafb;
        }
        .mmn-filter-input {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 12px;
            background: #f9fafb;
            color: #111827;
            width: 100%;
            min-width: 240px;
            max-width: 280px;
        }
        .dark .mmn-filter-input {
            border-color: #374151;
            background: #1f2937;
            color: #f9fafb;
        }
        .mmn-filter-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #f3f4f6;
            font-size: 12px;
        }
        .dark .mmn-filter-footer {
            border-color: #1f2937;
        }
        .mmn-filter-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 10px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }
        .dark .mmn-filter-badge {
            background: rgba(30, 58, 138, 0.3);
            color: #93c5fd;
            border-color: #1e40af;
        }
        .mmn-clear-btn {
            font-size: 12px;
            font-weight: 700;
            color: #e11d48;
            background: none;
            border: none;
            cursor: pointer;
            padding: 0;
        }
        .mmn-clear-btn:hover {
            text-decoration: underline;
        }
    </style>

    {{-- Beta Features & Go-Live Control Banner --}}
    @php
        $isLive = $this->isDoubtsLive;
        $openCount = $this->openDoubtsCount;
        $studentUrl = $this->studentAppUrl;
    @endphp
    <div class="mmn-doubts-banner {{ $isLive ? 'is-live' : 'is-beta' }}">
        <div class="mmn-doubts-left">
            <div class="mmn-doubts-ico {{ $isLive ? 'is-live' : 'is-beta' }}">
                @if ($isLive)
                    <x-heroicon-o-check-circle style="width:20px;height:20px;" />
                @else
                    <x-heroicon-o-sparkles style="width:20px;height:20px;" />
                @endif
            </div>
            <div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                    <span class="mmn-stat-badge" style="background:{{ $isLive ? '#d1fae5' : '#fef3c7' }};color:{{ $isLive ? '#065f46' : '#92400e' }};">
                        ● {{ $isLive ? 'DOUBTS MODULE IS LIVE' : 'DOUBTS MODULE IN BETA (HIDDEN)' }}
                    </span>
                    @if ($openCount > 0)
                        <span class="mmn-stat-badge" style="background:#ffe4e6;color:#be123c;">
                            {{ $openCount }} Open Doubt{{ $openCount > 1 ? 's' : '' }}
                        </span>
                    @endif
                </div>
                <p style="margin:5px 0 0;font-size:12px;color:#4b5563;line-height:1.45;">
                    @if ($isLive)
                        Doubts menu is active and visible to all students in their LMS sidebar. Click <strong>Revert to Beta Mode</strong> anytime if you wish to take it down.
                    @else
                        Doubts module is currently isolated in Beta mode and hidden from regular students. You can preview and test it, then push it live with one click.
                    @endif
                </p>
            </div>
        </div>

        <div class="mmn-doubts-actions">
            <a href="{{ $studentUrl }}/doubts?beta=1" target="_blank" rel="noopener noreferrer" class="mmn-dbtn">
                <x-heroicon-o-eye style="width:15px;height:15px;color:#2563eb;" />
                <span>Check in Student LMS</span>
            </a>

            <a href="{{ url('/admin/doubts') }}" class="mmn-dbtn">
                <x-heroicon-o-chat-bubble-left-right style="width:15px;height:15px;color:#374151;" />
                <span>Manage Doubts</span>
            </a>

            <button
                type="button"
                wire:click="toggleDoubtsLive"
                wire:loading.attr="disabled"
                class="mmn-dbtn {{ $isLive ? 'mmn-dbtn-amber' : 'mmn-dbtn-green' }}"
            >
                <span wire:loading.remove wire:target="toggleDoubtsLive" style="display:inline-flex;align-items:center;gap:6px;">
                    @if ($isLive)
                        <x-heroicon-o-arrow-path style="width:15px;height:15px;" />
                        <span>Revert to Beta Mode</span>
                    @else
                        <x-heroicon-o-rocket-launch style="width:15px;height:15px;" />
                        <span>Push Doubts to LIVE</span>
                    @endif
                </span>
                <span wire:loading wire:target="toggleDoubtsLive">Updating...</span>
            </button>
        </div>
    </div>

    {{-- 1. Interactive Summary Cards --}}
    <div class="mmn-stats-grid">
        @foreach ($this->summaryStats as $key => $stat)
            @php
                $isActive = $this->activeFilter === $stat['key'];
            @endphp
            <div
                wire:click="setFilter('{{ $stat['key'] }}')"
                class="mmn-stat-card {{ $isActive ? 'is-active' : '' }}"
            >
                <div class="mmn-stat-header">
                    <span class="mmn-stat-title">
                        {{ $stat['label'] }}
                    </span>
                    @if ($isActive)
                        <span class="mmn-stat-badge">
                            Active Filter
                        </span>
                    @endif
                </div>

                <div class="mmn-stat-value">
                    {{ number_format($stat['count']) }}
                </div>

                <div class="mmn-stat-desc">
                    {{ $stat['desc'] }}
                </div>
            </div>
        @endforeach
    </div>

    {{-- 2. Dedicated Filter Control Bar --}}
    <div class="mmn-filter-bar">
        <div class="mmn-filter-row">
            {{-- Left: Filter Selector and Course Selector --}}
            <div class="mmn-filter-left">
                <span class="mmn-filter-label">Filter Dataset:</span>

                <select
                    wire:model.live="activeFilter"
                    class="mmn-filter-select"
                >
                    <option value="all">All Registered Students</option>
                    <option value="paid">Paid Students (Has Purchase)</option>
                    <option value="free">Free Course Students</option>
                    <option value="no_course">Students Without a Course</option>
                    <option value="active_enrollments">Active Course Enrollments</option>
                    <option value="expired_enrollments">Expired Enrollments</option>
                    <option value="today">Registered Today</option>
                </select>

                <select
                    wire:model.live="selectedCourse"
                    class="mmn-filter-select"
                >
                    <option value="">All Courses</option>
                    @foreach ($this->coursesList as $cid => $ctitle)
                        <option value="{{ $cid }}">{{ $ctitle }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Right: Live Search Box --}}
            <div>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="searchQuery"
                    placeholder="Search student, email, phone..."
                    class="mmn-filter-input"
                />
            </div>
        </div>

        {{-- Persistent Active Filter Badge and Reset --}}
        <div class="mmn-filter-footer">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="color: #6b7280;">Current View:</span>
                <span class="mmn-filter-badge">
                    {{ $this->activeFilterLabel }}
                    @if ($this->selectedCourse && isset($this->coursesList[$this->selectedCourse]))
                        · Course: {{ $this->coursesList[$this->selectedCourse] }}
                    @endif
                    @if (filled($this->searchQuery))
                        · Search: "{{ $this->searchQuery }}"
                    @endif
                </span>
            </div>

            @if ($this->activeFilter !== 'all' || $this->selectedCourse || filled($this->searchQuery))
                <button
                    type="button"
                    wire:click="clearFilter"
                    class="mmn-clear-btn"
                >
                    ✕ Clear Filter
                </button>
            @endif
        </div>
    </div>

    {{-- 3. Filtered Students Table (Activity Tracker Removed As Requested) --}}
    <div>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
