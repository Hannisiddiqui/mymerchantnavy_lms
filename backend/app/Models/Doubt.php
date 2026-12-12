<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Doubt extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'course_id',
        'subject_id',
        'topic_id',
        'topic_number',
        'topic_name',
        'question_text',
        'attachment_url',
        'status',
        'assigned_to',
        'replied_by_admin_id',
        'replied_at',
    ];

    protected function casts(): array
    {
        return [
            'replied_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Chapter::class, 'topic_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_to');
    }

    public function repliedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'replied_by_admin_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(DoubtReply::class, 'doubt_id')->oldest();
    }

    public function getFormattedTopicAttribute(): string
    {
        if ($this->topic_number && $this->topic_name) {
            return "{$this->topic_number} - {$this->topic_name}";
        }

        return $this->topic_name ?: ($this->topic?->title ?: 'General Doubt');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function scopeAnswered(Builder $query): Builder
    {
        return $query->where('status', 'answered');
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('status', 'closed');
    }
}
