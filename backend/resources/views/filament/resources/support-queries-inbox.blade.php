<x-filament-panels::page>
    @php
        $queries = $this->queries;
        $active = $this->selectedQuery;
        $stats = $this->stats;
        $fmtPhone = function ($raw) {
            $d = preg_replace('/\D/', '', (string) $raw);
            if (strlen($d) === 12 && str_starts_with($d, '91')) { $d = substr($d, 2); }
            return strlen($d) === 10 ? '+91 '.substr($d, 0, 5).' '.substr($d, 5) : ($raw ? '+'.ltrim($raw, '+') : 'No phone');
        };
        $getStudentName = function ($item) use ($fmtPhone) {
            if (! $item) return 'Student';
            if (! empty($item->student?->name)) {
                return $item->student->name;
            }
            if (! empty($item->name) && ! preg_match('/^[0-9+\s()-]+$/', (string) $item->name)) {
                return $item->name;
            }
            if (! empty($item->student?->display_name)) {
                return $item->student->display_name;
            }
            if (! empty($item->student?->email)) {
                return explode('@', $item->student->email)[0];
            }
            if (! empty($item->phone)) {
                $clean = preg_replace('/\D/', '', (string) $item->phone);
                $matched = \App\Models\User::where('phone', $clean)->orWhere('phone', $item->phone)->first();
                if ($matched && ! empty($matched->name)) {
                    return $matched->name;
                }
            }
            if (! empty($item->email)) {
                $matched = \App\Models\User::where('email', $item->email)->first();
                if ($matched && ! empty($matched->name)) {
                    return $matched->name;
                }
            }
            return ! empty($item->name) ? $item->name : ($item->phone ? $fmtPhone($item->phone) : 'Student');
        };
    @endphp

    <style>
        .sup-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); gap: .875rem; }
        .sup-stat { background: #fff; border: 1px solid var(--gray-200); border-radius: .875rem; padding: .875rem 1rem; }
        .dark .sup-stat { background: var(--gray-900); border-color: rgba(255,255,255,.1); }
        .sup-stat small { display: block; font-size: .6875rem; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--gray-500); }
        .sup-stat b { display: block; margin-top: .25rem; font-size: 1.5rem; line-height: 1.1; color: #0b1e3d; }
        .dark .sup-stat b { color: #fff; }

        .sup-shell { display: grid; grid-template-columns: minmax(0, 1fr); background: #fff; border: 1px solid var(--gray-200); border-radius: 1rem; overflow: hidden; min-height: 640px; }
        .dark .sup-shell { background: var(--gray-900); border-color: rgba(255,255,255,.1); }
        @media (min-width: 1024px) { .sup-shell { grid-template-columns: 320px minmax(0, 1fr); height: calc(100vh - 17rem); min-height: 620px; } }
        @media (min-width: 1280px) { .sup-shell.with-inspector { grid-template-columns: 300px minmax(0, 1fr) 260px; } }
        .sup-inspector { display: none; border-left: 1px solid var(--gray-200); background: #f8fafc; padding: 1rem; overflow-y: auto; flex-direction: column; gap: .75rem; }
        .dark .sup-inspector { background: rgba(255,255,255,.02); border-left-color: rgba(255,255,255,.1); }
        @media (min-width: 1280px) { .sup-inspector { display: flex; } }
        .sup-insp-card { background: #fff; border: 1px solid var(--gray-200); border-radius: .75rem; padding: .75rem .875rem; font-size: .78rem; }
        .dark .sup-insp-card { background: var(--gray-900); border-color: rgba(255,255,255,.1); }
        .sup-insp-card h4 { font-size: .65rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--gray-500); margin: 0 0 .5rem; }

        .sup-list { display: flex; flex-direction: column; min-height: 0; border-bottom: 1px solid var(--gray-200); background: #f8fafc; }
        .dark .sup-list { background: rgba(255,255,255,.03); border-color: rgba(255,255,255,.1); }
        @media (min-width: 1024px) { .sup-list { border-bottom: 0; border-right: 1px solid var(--gray-200); } .dark .sup-list { border-right-color: rgba(255,255,255,.1); } }
        .sup-list-head { padding: 1rem 1rem .75rem; display: flex; flex-direction: column; gap: .75rem; }
        .sup-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: .25rem; padding: .25rem; background: #e8edf5; border-radius: .75rem; }
        .dark .sup-tabs { background: rgba(255,255,255,.08); }
        .sup-tab { border: 0; background: transparent; border-radius: .5rem; padding: .5rem; font-size: .8125rem; font-weight: 600; color: #475569; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: .375rem; }
        .sup-tab.on { background: #03a84e; color: #fff; box-shadow: 0 1px 3px rgba(3,168,78,.3); }
        .sup-tab svg { width: 1rem; height: 1rem; }
        .sup-search { width: 100%; border: 1px solid var(--gray-300); border-radius: .625rem; padding: .5rem .75rem; font-size: .875rem; background: #fff; color: inherit; }
        .dark .sup-search { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.15); }
        .sup-pills { display: flex; flex-wrap: wrap; gap: .375rem; }
        .sup-pill { border: 1px solid var(--gray-300); background: #fff; border-radius: 999px; padding: .1875rem .75rem; font-size: .75rem; font-weight: 600; color: #475569; cursor: pointer; }
        .dark .sup-pill { background: transparent; border-color: rgba(255,255,255,.2); color: var(--gray-300); }
        .sup-pill.on { background: #2563eb; border-color: #2563eb; color: #fff; }
        .sup-items { flex: 1 1 auto; overflow-y: auto; max-height: 360px; }
        @media (min-width: 1024px) { .sup-items { max-height: none; } }
        .sup-item { display: flex; gap: .75rem; width: 100%; text-align: left; padding: .75rem 1rem; border: 0; border-top: 1px solid var(--gray-200); background: transparent; cursor: pointer; color: inherit; }
        .dark .sup-item { border-top-color: rgba(255,255,255,.08); }
        .sup-item:hover { background: rgba(37,99,235,.05); }
        .sup-item.on { background: #ecfdf5; box-shadow: inset 3px 0 0 #03a84e; }
        .sup-av { flex: none; width: 2.5rem; height: 2.5rem; border-radius: 50%; display: grid; place-items: center; font-weight: 700; color: #fff; background: #0b1e3d; font-size: .9375rem; }
        .sup-item-main { min-width: 0; flex: 1; }
        .sup-row { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem; }
        .sup-name { font-weight: 600; font-size: .875rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .sup-time { flex: none; font-size: .6875rem; color: var(--gray-500); }
        .sup-sub { font-size: .75rem; color: #2563eb; margin-top: .0625rem; }
        .sup-snip { font-size: .8125rem; color: var(--gray-500); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: .125rem; }
        .sup-dot { display: inline-block; width: .5rem; height: .5rem; border-radius: 50%; margin-right: .375rem; background: #f59e0b; }
        .sup-dot.done { background: #16a34a; }
        .sup-dot.archived { background: #94a3b8; }
        .sup-empty { padding: 2.5rem 1rem; text-align: center; color: var(--gray-500); font-size: .875rem; }

        .sup-detail { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
        .sup-dhead { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: .875rem 1.125rem; border-bottom: 1px solid var(--gray-200); }
        .dark .sup-dhead { border-bottom-color: rgba(255,255,255,.1); }
        .sup-dhead .grow { flex: 1 1 14rem; min-width: 0; }
        .sup-dtitle { font-weight: 700; font-size: 1rem; color: #0b1e3d; }
        .dark .sup-dtitle { color: #fff; }
        .sup-dmeta { font-size: .8125rem; color: var(--gray-500); overflow-wrap: anywhere; }
        .sup-btn { display: inline-flex; align-items: center; gap: .375rem; border: 1px solid transparent; border-radius: .625rem; padding: .5rem .875rem; font-size: .8125rem; font-weight: 600; cursor: pointer; text-decoration: none; line-height: 1.2; }
        .sup-btn svg { width: 1rem; height: 1rem; }
        .sup-btn.navy { background: #0b1e3d; color: #fff; }
        .sup-btn.navy:hover { background: #12306a; }
        .sup-btn.blue { background: #2563eb; color: #fff; }
        .sup-btn.blue:hover { background: #1d4ed8; }
        .sup-btn.wa { background: #16a34a; color: #fff; }
        .sup-btn.wa:hover { background: #15803d; }
        .sup-btn.ghost { background: #fff; border-color: var(--gray-300); color: #334155; }
        .dark .sup-btn.ghost { background: transparent; border-color: rgba(255,255,255,.2); color: var(--gray-200); }
        .sup-btn.ghost:hover { background: #f1f5f9; }

        .sup-thread { flex: 1 1 auto; overflow-y: auto; padding: 1.25rem; background: #f1f5f9; display: flex; flex-direction: column; gap: .875rem; min-height: 260px; }
        .dark .sup-thread { background: rgba(255,255,255,.03); }
        .sup-chip { align-self: center; background: #fff; border: 1px solid var(--gray-200); color: var(--gray-500); border-radius: 999px; font-size: .6875rem; font-weight: 600; padding: .1875rem .75rem; }
        .dark .sup-chip { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.1); }
        .sup-bubble { max-width: min(34rem, 86%); border-radius: 1rem; padding: .625rem .875rem; font-size: .875rem; line-height: 1.5; overflow-wrap: anywhere; }
        .sup-bubble span.t { display: block; white-space: pre-wrap; }
        .sup-bubble small { display: block; font-size: .6875rem; margin-top: .25rem; opacity: .7; }
        .sup-bubble b { display: block; font-size: .75rem; margin-bottom: .125rem; }
        .sup-in { align-self: flex-start; background: #fff; border: 1px solid var(--gray-200); border-top-left-radius: .25rem; color: #0f172a; }
        .dark .sup-in { background: var(--gray-800); border-color: rgba(255,255,255,.1); color: #f8fafc; }
        .sup-out { align-self: flex-end; background: #2563eb; color: #fff; border-top-right-radius: .25rem; }
        .sup-out b { color: #bfdbfe; }
        .sup-notice { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: .75rem; padding: .625rem .875rem; font-size: .8125rem; }
        .dark .sup-notice { background: rgba(37,99,235,.15); border-color: rgba(96,165,250,.3); color: #bfdbfe; }

        .sup-quick { display: flex; flex-wrap: wrap; align-items: center; gap: .375rem; padding: .625rem 1.125rem 0; }
        .sup-quick span { font-size: .75rem; font-weight: 600; color: var(--gray-500); margin-right: .25rem; }
        .sup-composer { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .625rem; padding: .75rem 1.125rem 1rem; }
        .sup-composer textarea { flex: 1 1 16rem; min-height: 2.75rem; max-height: 9rem; resize: vertical; border: 1px solid var(--gray-300); border-radius: .75rem; padding: .625rem .875rem; font-size: .875rem; background: #fff; color: inherit; font-family: inherit; }
        .dark .sup-composer textarea, .dark .sup-form input, .dark .sup-form textarea, .dark .sup-form select { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.15); }

        .sup-form { flex: 1 1 auto; overflow-y: auto; padding: 1.125rem; display: flex; flex-direction: column; gap: .875rem; }
        .sup-form label { display: block; font-size: .75rem; font-weight: 600; color: var(--gray-600); margin-bottom: .25rem; }
        .sup-form input, .sup-form textarea, .sup-form select { width: 100%; border: 1px solid var(--gray-300); border-radius: .625rem; padding: .5625rem .75rem; font-size: .875rem; background: #fff; color: inherit; font-family: inherit; }
        .sup-form textarea { min-height: 15rem; resize: vertical; line-height: 1.55; }
        .sup-grid2 { display: grid; gap: .875rem; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 720px) { .sup-grid2 { grid-template-columns: 1fr 1fr; } }
        .sup-templates { display: flex; flex-wrap: wrap; gap: .375rem; align-items: center; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: .75rem; padding: .625rem .75rem; }
        .dark .sup-templates { background: rgba(37,99,235,.12); border-color: rgba(96,165,250,.25); }
        .sup-templates > span { font-size: .75rem; font-weight: 700; color: #1e40af; margin-right: .25rem; }
        .dark .sup-templates > span { color: #bfdbfe; }
        .sup-foot { display: flex; flex-wrap: wrap; align-items: center; gap: .625rem; padding: .875rem 1.125rem; border-top: 1px solid var(--gray-200); }
        .dark .sup-foot { border-top-color: rgba(255,255,255,.1); }
        .sup-foot .grow { flex: 1 1 auto; }
        .sup-foot select { border: 1px solid var(--gray-300); border-radius: .625rem; padding: .4375rem .625rem; font-size: .8125rem; background: #fff; }
        .sup-placeholder { flex: 1; display: grid; place-items: center; padding: 3rem 1rem; text-align: center; color: var(--gray-500); }
    </style>

    {{-- numbers --}}
    <div class="sup-stats">
        <div class="sup-stat"><small>Open</small><b>{{ $stats['open'] }}</b></div>
        <div class="sup-stat"><small>Resolved</small><b>{{ $stats['resolved'] }}</b></div>
        <div class="sup-stat"><small>Archived</small><b>{{ $stats['archived'] ?? 0 }}</b></div>
        <div class="sup-stat"><small>All Active</small><b>{{ $stats['total'] }}</b></div>
    </div>

    <div class="sup-shell {{ $activeTab === 'whatsapp' && $active ? 'with-inspector' : '' }}" wire:poll.5s>
        {{-- LIST --}}
        <aside class="sup-list">
            <div class="sup-list-head">
                <div class="sup-tabs">
                    <button type="button" wire:click="$set('activeTab', 'whatsapp')" class="sup-tab {{ $activeTab === 'whatsapp' ? 'on' : '' }}">
                        <x-filament::icon icon="heroicon-o-chat-bubble-left-right" /> Chat
                    </button>
                    <button type="button" wire:click="$set('activeTab', 'email')" class="sup-tab {{ $activeTab === 'email' ? 'on' : '' }}">
                        <x-filament::icon icon="heroicon-o-envelope" /> Email
                    </button>
                </div>
                <input type="search" class="sup-search" wire:model.live.debounce.300ms="search" placeholder="Search name, phone, email…">
                <div class="sup-pills">
                    @foreach (['all' => 'All Active', 'open' => 'Open', 'resolved' => 'Resolved', 'archived' => 'Archived (' . ($stats['archived'] ?? 0) . ')'] as $key => $label)
                        <button type="button" wire:click="setStatusFilter('{{ $key }}')" class="sup-pill {{ $statusFilter === $key ? 'on' : '' }}">{{ $label }}</button>
                    @endforeach
                    @if ($activeTab === 'email')
                        <button type="button" wire:click="newEmailCompose" class="sup-pill" style="margin-left:auto;background:#0b1e3d;color:#fff;border-color:#0b1e3d">+ New email</button>
                    @endif
                </div>
            </div>

            <div class="sup-items">
                @forelse ($queries as $item)
                    @php $sName = $getStudentName($item); @endphp
                    <button type="button" wire:key="q-{{ $item->id }}" wire:click="selectQuery({{ $item->id }})" class="sup-item {{ $selectedQueryId === $item->id ? 'on' : '' }}">
                        <span class="sup-av">{{ strtoupper(mb_substr($sName ?: '?', 0, 1)) }}</span>
                        <span class="sup-item-main">
                            <span class="sup-row">
                                <span class="sup-name"><span class="sup-dot {{ $item->status === 'open' ? '' : ($item->status === 'archived' ? 'archived' : 'done') }}"></span>{{ $sName }}</span>
                                <span class="sup-time">{{ $item->created_at?->format('d M, h:i A') }}</span>
                            </span>
                            <span class="sup-sub" style="display:block">{{ $activeTab === 'whatsapp' ? $fmtPhone($item->phone) : $item->email }}</span>
                            <span class="sup-snip" style="display:block">{{ $item->category }}: {{ $item->message }}</span>
                        </span>
                    </button>
                @empty
                    <div class="sup-empty">No queries match. Try another filter or search.</div>
                @endforelse
            </div>
        </aside>

        {{-- DETAIL --}}
        <section class="sup-detail">
            @if ($activeTab === 'whatsapp')
                @if ($active)
                    @php $actName = $getStudentName($active); @endphp
                    <div class="sup-dhead">
                        <span class="sup-av">{{ strtoupper(mb_substr($actName ?: '?', 0, 1)) }}</span>
                        <div class="grow">
                            <div class="sup-dtitle">{{ $actName }}</div>
                            <div class="sup-dmeta">{{ $fmtPhone($active->phone) }} · {{ $active->email }}</div>
                        </div>

                        <button type="button" class="sup-btn" style="background:#059669;color:#fff;" wire:click="openEnrollModal">
                            <x-filament::icon icon="heroicon-o-academic-cap" /> Enroll in Course
                        </button>

                        @if ($active->status === 'open')
                            <button type="button" class="sup-btn ghost" wire:click="setQueryStatus({{ $active->id }}, 'resolved')"><x-filament::icon icon="heroicon-o-check-circle" /> Mark resolved</button>
                        @elseif ($active->status === 'resolved')
                            <button type="button" class="sup-btn ghost" wire:click="setQueryStatus({{ $active->id }}, 'open')"><x-filament::icon icon="heroicon-o-arrow-uturn-left" /> Re-open</button>
                        @endif

                        @if ($active->status === 'archived')
                            <button type="button" class="sup-btn ghost" wire:click="unarchiveQuery({{ $active->id }})"><x-filament::icon icon="heroicon-o-arrow-uturn-left" /> Unarchive</button>
                        @else
                            <button type="button" class="sup-btn ghost" wire:click="archiveQuery({{ $active->id }})"><x-filament::icon icon="heroicon-o-archive-box" /> Archive</button>
                        @endif

                        <button type="button" class="sup-btn ghost" wire:click="deleteQuery({{ $active->id }})" wire:confirm="Are you sure you want to permanently delete this entire chat conversation? This action cannot be undone." style="color:#ef4444;"><x-filament::icon icon="heroicon-o-trash" /> Delete</button>
                    </div>

                    <div class="sup-thread" wire:key="thread-{{ $active->id }}-{{ count($active->getThread()) }}" x-data x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                        <div class="sup-notice" style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;background:#f0fdf4;border-color:#bbf7d0;color:#166534;">
                            <span>💬 <b>Live Student Chat:</b> Replies sent below appear instantly on the student's screen in their chatbot.</span>
                            <span style="display:inline-flex;align-items:center;gap:.25rem;font-size:.6875rem;font-weight:700;color:#16a34a;background:#dcfce7;padding:.125rem .5rem;border-radius:999px;">● Live in-app</span>
                        </div>
                        <span class="sup-chip">{{ $active->created_at?->format('d M Y') }} · {{ $active->category }}</span>

                        @foreach ($active->getThread() as $item)
                            @if (($item['sender'] ?? '') === 'student')
                                <div class="sup-bubble sup-in">
                                    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:.5rem;">
                                        <b>{{ ! empty($item['name']) && ! preg_match('/^[0-9+\s()-]+$/', $item['name']) ? $item['name'] : $actName }}</b>
                                        <button type="button" wire:click="deleteMessage({{ $active->id }}, {{ $loop->index }})" wire:confirm="Delete this message?" title="Delete message" style="background:transparent;border:0;color:#94a3b8;cursor:pointer;font-size:1rem;line-height:1;padding:0 .125rem;">×</button>
                                    </div>
                                    <span class="t">{{ $item['text'] }}</span>
                                    <small>{{ $item['time'] ?? '' }}</small>
                                </div>
                            @else
                                <div class="sup-bubble sup-out" style="background:#03a84e;color:#fff;">
                                    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:.5rem;">
                                        <b>{{ $item['name'] ?? 'Support Team' }}</b>
                                        <button type="button" wire:click="deleteMessage({{ $active->id }}, {{ $loop->index }})" wire:confirm="Delete this message?" title="Delete message" style="background:transparent;border:0;color:#d1fae5;cursor:pointer;font-size:1rem;line-height:1;padding:0 .125rem;">×</button>
                                    </div>
                                    <span class="t">{{ $item['text'] }}</span>
                                    <small>{{ $item['time'] ?? '' }} · Delivered ✓✓</small>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    <div class="sup-quick">
                        <span>Quick replies</span>
                        <button type="button" class="sup-pill" wire:click="insertChatSnippet(@js("Hello {$actName}, your academic question has been reviewed. Here is the solution:"))">Doubt solved</button>
                        <button type="button" class="sup-pill" wire:click="insertChatSnippet(@js("Hello {$actName}, our counselor will call you on {$fmtPhone($active->phone)} today. Are you available?"))">Call scheduled</button>
                        <button type="button" class="sup-pill" wire:click="insertChatSnippet(@js("Hello {$actName}, your course access is active at https://lms.mymerchantnavy.com/my-courses."))">Course unlocked</button>
                    </div>
                    <div class="sup-composer">
                        <textarea wire:model="chatMessage" wire:keydown.enter.prevent="sendReply" rows="2" placeholder="Type reply to student… (Press Enter to send)"></textarea>
                        <button type="button" class="sup-btn blue" wire:click="sendReply" wire:loading.attr="disabled" style="font-weight:700;padding:.625rem 1.125rem;"><x-filament::icon icon="heroicon-o-paper-airplane" /> Send to Student</button>
                    </div>
                @else
                    <div class="sup-placeholder">Choose a conversation on the left to read and reply.</div>
                @endif
            @else
                <div class="sup-dhead">
                    <div class="grow">
                        <div class="sup-dtitle">Compose email</div>
                        <div class="sup-dmeta">Sent from your official support address.</div>
                    </div>
                    <button type="button" class="sup-btn ghost" wire:click="newEmailCompose"><x-filament::icon icon="heroicon-o-plus" /> Clear &amp; new</button>
                </div>
                <div class="sup-form">
                    <div class="sup-templates">
                        <span>Templates</span>
                        @foreach (['academic_doubt' => 'Academic doubt', 'dns_sponsorship' => 'Sponsorship counselling', 'batch_enrollment' => 'Batch enrolment', 'fee_payment' => 'Fee &amp; payment', 'test_analysis' => 'Test analysis'] as $k => $label)
                            <button type="button" class="sup-pill" wire:click="applyPrebuiltTemplate('{{ $k }}')">{!! $label !!}</button>
                        @endforeach
                    </div>
                    <div class="sup-grid2">
                        <div><label>To (email)</label><input type="email" wire:model="recipientEmail" placeholder="student@example.com"></div>
                        <div><label>Student name</label><input type="text" wire:model="recipientName"></div>
                    </div>
                    <div><label>Subject</label><input type="text" wire:model="emailSubject"></div>
                    <div><label>Message</label><textarea wire:model="emailBody"></textarea></div>
                </div>
                <div class="sup-foot">
                    <label style="font-size:.8125rem;font-weight:600">Mark query as</label>
                    <select wire:model="emailStatus"><option value="resolved">Resolved</option><option value="open">Open</option><option value="in_progress">In progress</option></select>
                    <span class="grow"></span>
                    <button type="button" class="sup-btn blue" wire:click="sendPlatformEmail" wire:loading.attr="disabled"><x-filament::icon icon="heroicon-o-paper-airplane" /> Send email</button>
                </div>
            @endif
        </section>

        @if ($activeTab === 'whatsapp' && $active)
            @php
                $inspUser = $active->student;
                if (! $inspUser && $active->phone) {
                    $cleanP = preg_replace('/\D/', '', (string) $active->phone);
                    $inspUser = \App\Models\User::where('phone', $cleanP)->orWhere('phone', $active->phone)->first();
                }
                if (! $inspUser && $active->email) {
                    $inspUser = \App\Models\User::where('email', $active->email)->first();
                }
                $inspCourses = $inspUser ? $inspUser->enrollments()->with('course')->get()->pluck('course.title')->filter()->values() : collect();
            @endphp
            <aside class="sup-inspector">
                <div class="sup-insp-card">
                    <h4>Visitor / Student Info</h4>
                    <div style="display:flex;flex-direction:column;gap:.35rem;">
                        <div><b>Name:</b> {{ $getStudentName($active) }}</div>
                        <div><b>Phone:</b> {{ $fmtPhone($active->phone) }}</div>
                        <div><b>Email:</b> {{ $active->email ?: '—' }}</div>
                        <div><b>Category:</b> {{ $active->category ?: 'General' }}</div>
                        <div><b>Status:</b> <span style="font-weight:700;color:{{ $active->status === 'open' ? '#d97706' : '#059669' }}">{{ ucfirst($active->status) }}</span></div>
                    </div>
                </div>
                <div class="sup-insp-card">
                    <h4>Enrolled Courses ({{ $inspCourses->count() }})</h4>
                    @forelse ($inspCourses as $cTitle)
                        <div style="padding:.2rem 0;">• {{ $cTitle }}</div>
                    @empty
                        <div style="color:var(--gray-500);">No active courses yet</div>
                    @endforelse
                </div>
                <div class="sup-insp-card" style="display:flex;flex-direction:column;gap:.5rem;">
                    <h4>Quick Actions</h4>
                    <button type="button" class="sup-btn" style="background:#03a84e;color:#fff;justify-content:center;" wire:click="sendSelectedToOdoo">
                        <x-filament::icon icon="heroicon-o-paper-airplane" /> Send to Odoo CRM
                    </button>
                    <button type="button" class="sup-btn navy" style="justify-content:center;" wire:click="openEnrollModal">
                        <x-filament::icon icon="heroicon-o-academic-cap" /> Enroll in Course
                    </button>
                </div>
            </aside>
        @endif
    </div>

    {{-- Super Admin Manual Course Enrollment Modal --}}
    @if ($showEnrollModal && $active)
        @php $actName = $getStudentName($active); @endphp
        <div style="position:fixed;inset:0;background:rgba(15,23,42,.7);z-index:99999;display:grid;place-items:center;padding:1rem;backdrop-filter:blur(4px);">
            <div style="background:#fff;border-radius:1.25rem;width:100%;max-width:32rem;box-shadow:0 25px 50px -12px rgba(0,0,0,.35);overflow:hidden;border:1px solid #e2e8f0;" class="dark:bg-gray-900 dark:border-gray-800">
                <div style="padding:1.25rem 1.5rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;background:#f8fafc;" class="dark:bg-gray-800 dark:border-gray-700">
                    <div style="display:flex;align-items:center;gap:.625rem;">
                        <span style="display:inline-flex;padding:.5rem;border-radius:.75rem;background:#ecfdf5;color:#059669;box-shadow:0 1px 2px rgba(0,0,0,.05);">
                            <x-filament::icon icon="heroicon-o-academic-cap" style="width:1.375rem;height:1.375rem;" />
                        </span>
                        <div>
                            <h3 style="font-weight:700;font-size:1.0625rem;color:#0f172a;line-height:1.2;" class="dark:text-white">Manual Course Enrollment</h3>
                            <p style="font-size:.75rem;color:#64748b;margin-top:.125rem;">Grant student full LMS access to any course</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeEnrollModal" style="background:transparent;border:0;font-size:1.375rem;cursor:pointer;color:#94a3b8;line-height:1;padding:.25rem;">✕</button>
                </div>

                <div style="padding:1.5rem;display:flex;flex-direction:column;gap:1.125rem;">
                    <div>
                        <label style="display:block;font-size:.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:.375rem;">Student Identity</label>
                        <div style="padding:.625rem .875rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:.625rem;font-size:.875rem;color:#1e293b;" class="dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
                            <b>{{ $actName }}</b> · {{ $active->email ?: 'No email' }} · {{ $fmtPhone($active->phone) }}
                        </div>
                    </div>

                    <div>
                        <label style="display:block;font-size:.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:.375rem;">Course to Unlock</label>
                        <select wire:model="enrollCourseId" style="width:100%;border:1px solid #cbd5e1;border-radius:.625rem;padding:.5625rem .75rem;font-size:.875rem;background:#fff;" class="dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                            @foreach (\App\Models\Course::where('is_active', true)->get() as $c)
                                <option value="{{ $c->id }}">{{ $c->title }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label style="display:block;font-size:.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:.375rem;">Access Validity Duration</label>
                        <select wire:model.live="enrollValidity" style="width:100%;border:1px solid #cbd5e1;border-radius:.625rem;padding:.5625rem .75rem;font-size:.875rem;background:#fff;" class="dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                            <option value="lifetime">Lifetime Access (No Expiry)</option>
                            <option value="1_month">1 Month</option>
                            <option value="3_months">3 Months</option>
                            <option value="6_months">6 Months</option>
                            <option value="1_year">1 Calendar Year</option>
                            <option value="custom_date">Specific Custom Date</option>
                        </select>
                    </div>

                    @if ($enrollValidity === 'custom_date')
                        <div>
                            <label style="display:block;font-size:.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:.375rem;">Expiration Date</label>
                            <input type="date" wire:model="enrollCustomDate" style="width:100%;border:1px solid #cbd5e1;border-radius:.625rem;padding:.5625rem .75rem;font-size:.875rem;background:#fff;" class="dark:bg-gray-800 dark:border-gray-700 dark:text-white">
                        </div>
                    @endif
                </div>

                <div style="padding:1rem 1.5rem;background:#f8fafc;border-top:1px solid #e2e8f0;display:flex;justify-content:flex-end;gap:.75rem;" class="dark:bg-gray-800 dark:border-gray-700">
                    <button type="button" wire:click="closeEnrollModal" class="sup-btn ghost">Cancel</button>
                    <button type="button" wire:click="enrollStudentInCourse" wire:loading.attr="disabled" class="sup-btn" style="background:#059669;color:#fff;font-weight:700;padding:.625rem 1.25rem;">
                        <x-filament::icon icon="heroicon-o-check" /> Confirm &amp; Unlock Access
                    </button>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
