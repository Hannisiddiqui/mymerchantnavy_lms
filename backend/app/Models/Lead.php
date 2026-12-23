<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'next_attempt_at' => 'datetime', 'synced_at' => 'datetime'];
    }

    /**
     * Save a lead for Odoo without making the student wait for Odoo. The same person from the same source who is still
     * waiting to be sent is updated, not added twice.
     *
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, source: string, course?: ?string, notes?: ?string}  $data
     */
    public static function capture(array $data, ?int $userId = null): self
    {
        $phone = preg_replace('/\D/', '', (string) ($data['phone'] ?? '')) ?: null;
        $email = mb_strtolower(trim((string) ($data['email'] ?? ''))) ?: null;

        $lead = ($phone || $email)
            ? self::firstOrNew(['status' => 'pending', 'source' => $data['source'], 'phone' => $phone, 'email' => $email])
            : new self(['status' => 'pending', 'source' => $data['source']]);
        $lead->fill(['user_id' => $userId, 'name' => $data['name'] ?? null, 'data' => $data, 'next_attempt_at' => null])->save();

        return $lead;
    }
}
