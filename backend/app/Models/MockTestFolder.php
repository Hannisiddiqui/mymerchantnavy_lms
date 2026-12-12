<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class MockTestFolder extends Model
{
    protected $fillable = ['course_id', 'title', 'description', 'position'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function tests(): HasMany
    {
        return $this->hasMany(Test::class, 'mock_test_folder_id')
            ->orderBy('folder_position')
            ->orderBy('id');
    }

    public function curriculumItem(): MorphOne
    {
        return $this->morphOne(CurriculumItem::class, 'item');
    }
}
