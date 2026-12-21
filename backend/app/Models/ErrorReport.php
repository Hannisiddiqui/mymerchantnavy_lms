<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A bug seen on one of the sites. Repeats of the same bug add to `times` instead of adding rows. */
class ErrorReport extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public static function capture(string $source, string $message, ?string $url = null, ?string $detail = null): void
    {
        // The address keeps no query string, and emails and long numbers are masked: they can carry personal data or sign-in links.
        $mask = fn (?string $text) => $text === null ? null : preg_replace(['/[^\s@\/]+@[^\s@\/]+\.\w+/', '/\d{8,}/'], ['[email]', '[number]'], $text);
        $message = mb_substr($mask(trim($message)), 0, 500);
        if ($message === '') {
            return;
        }
        $url = $url ? mb_substr($mask(strtok($url, '?#')), 0, 500) : null;
        $fingerprint = sha1($source.'|'.$message);

        $known = static::where('fingerprint', $fingerprint);
        if ($known->increment('times', 1, ['last_seen_at' => now(), 'url' => $url])) {
            return;
        }
        // shortcut: at most 500 distinct bugs, so a noisy or hostile browser cannot fill the database.
        if (static::count() >= 500) {
            return;
        }
        static::insertOrIgnore([
            'fingerprint' => $fingerprint, 'source' => $source, 'message' => $message, 'url' => $url,
            'detail' => $mask(mb_substr((string) $detail, 0, 3000)) ?: null, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }
}
