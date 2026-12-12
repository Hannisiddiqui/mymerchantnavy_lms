<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Matches `Student` in student-app/src/types/index.ts */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'studentId' => $this->student_code,
            'phone' => $this->phone ?? '',
            'name' => $this->name ?? '',
            'nickname' => $this->nickname ?? '',
            'email' => $this->email ?? '',
            'emailVerified' => $this->email_verified_at !== null,
            'targetExam' => $this->target_exam ?? '',
            'attemptYear' => $this->attempt_year ?? 0,
            'profileCompleted' => $this->profile_completed_at !== null && filled($this->name),
            'hasCourses' => $this->enrollments()->exists(),
            'isPreview' => (bool) ($this->is_preview || str_contains($this->email ?? '', '@preview.')),
        ];
    }
}
