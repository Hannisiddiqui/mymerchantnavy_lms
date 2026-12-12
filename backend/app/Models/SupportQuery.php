<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportQuery extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'name',
        'email',
        'phone',
        'category',
        'channel',
        'message',
        'thread',
        'status',
        'admin_reply',
        'replied_by_admin_id',
        'replied_at',
        'ip_address',
    ];

    protected $casts = [
        'thread' => 'array',
        'replied_at' => 'datetime',
    ];

    public function getThread(): array
    {
        if (is_array($this->thread) && ! empty($this->thread)) {
            return $this->thread;
        }

        $items = [];
        if (filled($this->message)) {
            $items[] = [
                'sender' => 'student',
                'name' => $this->name,
                'text' => $this->message,
                'time' => $this->created_at?->format('h:i A') ?? now()->format('h:i A'),
                'timestamp' => $this->created_at?->toIso8601String() ?? now()->toIso8601String(),
            ];
        }

        if (filled($this->admin_reply)) {
            foreach (array_filter(array_map('trim', explode("\n\n", (string) $this->admin_reply))) as $part) {
                $items[] = [
                    'sender' => 'admin',
                    'name' => 'Support Mentor',
                    'text' => $part,
                    'time' => $this->replied_at?->format('h:i A') ?? now()->format('h:i A'),
                    'timestamp' => $this->replied_at?->toIso8601String() ?? now()->toIso8601String(),
                ];
            }
        }

        return $items;
    }

    public function appendMessage(string $sender, string $text, ?string $senderName = null): void
    {
        $current = $this->getThread();
        $current[] = [
            'sender' => $sender,
            'name' => $senderName ?? ($sender === 'admin' ? 'Support Mentor' : $this->name),
            'text' => trim($text),
            'time' => now()->format('h:i A'),
            'timestamp' => now()->toIso8601String(),
        ];

        $this->update([
            'thread' => $current,
            'updated_at' => now(),
        ]);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'replied_by_admin_id');
    }
}

