<style>
    .mmn-dt-wrap { display: flex; flex-direction: column; gap: 14px; font-size: 13.5px; color: #0f172a; }
    .mmn-dt-card { padding: 14px 16px; border-radius: 12px; background: #f8fafc; border: 1px solid #e2e8f0; }
    .mmn-dt-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 10px; margin-bottom: 12px; border-bottom: 1px solid #e2e8f0; }
    .mmn-dt-lbl { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; display: block; margin-bottom: 2px; }
    .mmn-dt-name { font-size: 15px; font-weight: 700; color: #0f172a; margin: 0; }
    .mmn-dt-sub { font-size: 12px; font-weight: 400; color: #64748b; }
    .mmn-dt-badge { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 9999px; font-size: 11.5px; font-weight: 700; border: 1px solid; }
    .mmn-dt-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .mmn-dt-meta { padding: 8px 10px; border-radius: 8px; background: #ffffff; border: 1px solid #e2e8f0; min-width: 0; }
    .mmn-dt-meta-val { font-size: 12.5px; font-weight: 600; color: #0f172a; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mmn-dt-q { padding: 14px 16px; border-radius: 12px; background: #fffbeb; border: 1px solid #fde68a; }
    .mmn-dt-q-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; font-size: 12px; font-weight: 700; color: #92400e; margin-bottom: 8px; }
    .mmn-dt-thread { display: flex; flex-direction: column; gap: 8px; max-height: 260px; overflow-y: auto; padding-right: 4px; }
    .mmn-dt-msg { padding: 10px 14px; border-radius: 10px; border: 1px solid; }
    .mmn-dt-msg-admin { background: #f0f9ff; border-color: #bae6fd; margin-left: 14px; }
    .mmn-dt-msg-student { background: #f8fafc; border-color: #e2e8f0; margin-right: 14px; }
    .mmn-dt-msg-top { display: flex; align-items: center; justify-content: space-between; font-size: 11.5px; margin-bottom: 4px; }
    .mmn-dt-att { display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; padding: 5px 10px; border-radius: 7px; background: #ffffff; border: 1px solid #cbd5e1; font-size: 12px; font-weight: 600; color: #1d4ed8; text-decoration: none; }
    @media (max-width: 640px) { .mmn-dt-grid { grid-template-columns: 1fr; } }
</style>

<div class="mmn-dt-wrap">
    <div class="mmn-dt-card">
        <div class="mmn-dt-head">
            <div>
                <span class="mmn-dt-lbl">Student</span>
                <h4 class="mmn-dt-name">
                    {{ $record->student?->name ?? 'Student' }}
                    <span class="mmn-dt-sub">(ID: #{{ $record->student_id }}{{ $record->student?->email ? ' • ' . $record->student->email : '' }})</span>
                </h4>
            </div>
            @php
                $badgeStyle = match($record->status) {
                    'answered' => 'background:#ecfdf5;color:#047857;border-color:#a7f3d0;',
                    'closed' => 'background:#f1f5f9;color:#475569;border-color:#cbd5e1;',
                    default => 'background:#fffbeb;color:#b45309;border-color:#fde68a;',
                };
            @endphp
            <span class="mmn-dt-badge" style="{{ $badgeStyle }}">{{ ucfirst($record->status) }}</span>
        </div>

        <div class="mmn-dt-grid">
            <div class="mmn-dt-meta">
                <span class="mmn-dt-lbl">Course</span>
                <span class="mmn-dt-meta-val" title="{{ $record->course?->title ?? '—' }}">{{ $record->course?->title ?? '—' }}</span>
            </div>
            <div class="mmn-dt-meta">
                <span class="mmn-dt-lbl">Subject</span>
                <span class="mmn-dt-meta-val" title="{{ $record->subject?->title ?? '—' }}">{{ $record->subject?->title ?? '—' }}</span>
            </div>
            <div class="mmn-dt-meta">
                <span class="mmn-dt-lbl">Topic</span>
                <span class="mmn-dt-meta-val" style="color:#1d4ed8;" title="{{ $record->formatted_topic }}">{{ $record->formatted_topic }}</span>
            </div>
        </div>
    </div>

    <div class="mmn-dt-q">
        <div class="mmn-dt-q-head">
            <span>Original Question by Student</span>
            <span style="font-weight:500;color:#b45309;">{{ $record->created_at?->format('d M Y, h:i A') }} ({{ $record->created_at?->diffForHumans() }})</span>
        </div>
        <p style="margin:0;white-space:pre-wrap;line-height:1.55;color:#1e293b;">{{ $record->question_text }}</p>
        @if($record->attachment_url)
            <a href="{{ $record->attachment_url }}" target="_blank" rel="noopener noreferrer" class="mmn-dt-att">View Student Attachment →</a>
        @endif
    </div>

    @if($record->replies && $record->replies->count() > 0)
        <div>
            <span class="mmn-dt-lbl" style="margin-bottom:8px;">Discussion History ({{ $record->replies->count() }} {{ Str::plural('message', $record->replies->count()) }})</span>
            <div class="mmn-dt-thread">
                @foreach($record->replies as $reply)
                    @php $isAdmin = $reply->sender_role === 'admin'; @endphp
                    <div class="mmn-dt-msg {{ $isAdmin ? 'mmn-dt-msg-admin' : 'mmn-dt-msg-student' }}">
                        <div class="mmn-dt-msg-top">
                            <strong style="color:{{ $isAdmin ? '#0369a1' : '#334155' }};">
                                {{ $isAdmin ? 'Faculty Response (' . $reply->sender_name . ')' : 'Student (Follow-up)' }}
                            </strong>
                            <span style="color:#64748b;">{{ $reply->created_at?->format('d M, h:i A') }}</span>
                        </div>
                        <p style="margin:0;white-space:pre-wrap;line-height:1.5;font-size:12.5px;color:#1e293b;">{{ $reply->message }}</p>
                        @if($reply->attachment_url)
                            @php $ext = strtolower(pathinfo(parse_url($reply->attachment_url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION)); @endphp
                            @if(in_array($ext, ['mp4', 'webm', 'mov'], true))
                                <video controls style="margin-top:8px;max-width:100%;max-height:180px;border-radius:8px;background:#000;" src="{{ $reply->attachment_url }}"></video>
                            @elseif(in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true))
                                <a href="{{ $reply->attachment_url }}" target="_blank" rel="noopener noreferrer" style="display:inline-block;margin-top:8px;">
                                    <img src="{{ $reply->attachment_url }}" alt="Attachment" style="max-height:140px;border-radius:8px;border:1px solid #cbd5e1;" />
                                </a>
                            @else
                                <a href="{{ $reply->attachment_url }}" target="_blank" rel="noopener noreferrer" class="mmn-dt-att">View Attachment ({{ strtoupper($ext ?: 'FILE') }}) →</a>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
