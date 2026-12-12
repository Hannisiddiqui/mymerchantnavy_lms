<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoubtReply extends Model
{
    use HasFactory;

    protected $fillable = [
        'doubt_id',
        'sender_id',
        'sender_role',
        'message',
        'attachment_url',
    ];

    public function doubt(): BelongsTo
    {
        return $this->belongsTo(Doubt::class, 'doubt_id');
    }

    public function getSenderNameAttribute(): string
    {
        if ($this->sender_role === 'student') {
            return $this->doubt?->student?->name ?: 'Student';
        }

        $admin = Admin::find($this->sender_id);
        return $admin?->name ?: 'Academic Support Team';
    }
}
