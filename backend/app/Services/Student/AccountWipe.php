<?php

namespace App\Services\Student;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Odoo\OdooCrmService;
use App\Services\WordPress\WordPressLink;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a student everywhere: the website, the CRM, then the LMS. Runs from User's "deleting" event, so every delete
 * button does the same thing. Results, notes and enrolments go with the user row (database cascade); this handles the rest.
 */
class AccountWipe
{
    public function wipe(User $student): void
    {
        $email = mb_strtolower(trim((string) $student->email));
        $phone = substr(preg_replace('/\D/', '', (string) $student->phone), -10);
        $phone = strlen($phone) === 10 ? $phone : '';

        // Outside systems first: if one fails, nothing here is deleted and the admin can simply try again.
        if (config('lms.wipe_external')) {
            try {
                $this->wipeWordPress($email, $phone);
                OdooCrmService::erase($email, $phone);
            } catch (\Throwable $e) {
                Log::warning("Student wipe stopped for #{$student->id}: {$e->getMessage()}");
                Notification::make()->title('Nothing was deleted')
                    ->body('The website or CRM could not be cleared: '.$e->getMessage())->danger()->persistent()->send();
                throw new Halt;
            }
        }

        DB::transaction(fn () => $this->wipeLocal($student, $email, $phone));
    }

    private function wipeWordPress(string $email, string $phone): void
    {
        $secret = WordPressLink::secret();
        if (strlen($secret) < 24) {
            throw new \RuntimeException('the WordPress link secret is not set');
        }
        $body = json_encode(['email' => $email, 'phone' => $phone]);
        $time = (string) time();

        Http::timeout(20)->withHeaders([
            'X-MMN-Timestamp' => $time,
            'X-MMN-Signature' => hash_hmac('sha256', "wipe.{$time}.{$body}", $secret),
        ])->withBody($body, 'application/json')
            ->post(rtrim(config('lms.wordpress.url'), '/').'/wp-json/mmn/v1/wipe-student')
            ->throw();
    }

    private function wipeLocal(User $student, string $email, string $phone): void
    {
        $id = $student->id;
        $match = function ($query, string $emailColumn, ?string $phoneColumn = null) use ($email, $phone) {
            if ($email !== '') {
                $query->orWhereRaw("lower({$emailColumn}) = ?", [$email]);
            }
            if ($phoneColumn && $phone !== '') {
                $query->orWhere($phoneColumn, 'like', "%{$phone}");
            }
        };

        // uploaded files
        foreach (DB::table('assignment_submissions')->where('user_id', $id)->pluck('file_path') as $path) {
            Storage::disk('local')->delete($path);
        }
        $doubts = DB::table('doubts')->where('student_id', $id);
        $urls = (clone $doubts)->pluck('attachment_url')
            ->merge(DB::table('doubt_replies')->whereIn('doubt_id', (clone $doubts)->select('id'))->pluck('attachment_url'));
        foreach ($urls->filter() as $url) {
            if (preg_match('~doubts/(?:attachments|replies)/[\w.-]+$~', $url, $m)) {
                Storage::disk('public')->delete($m[0]);
            }
        }

        DB::table('support_queries')->where(fn ($q) => $match($q->where('student_id', $id), 'email', 'phone'))->delete();
        DB::table('student_funnels')->where(fn ($q) => $match($q->where('user_id', $id), 'email', 'phone'))->delete();
        DB::table('sessions')->where('user_id', $id)->delete();
        DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $id)->delete();
        $student->tokens()->delete();
        if ($email !== '' || $phone !== '') {
            DB::table('otp_codes')->where(fn ($q) => $match($q, 'email', 'phone'))->delete();
        }
        if ($email !== '') {
            DB::table('password_reset_tokens')->whereRaw('lower(email) = ?', [$email])->delete();
        }

        // Money records stay for the accounts, with nothing that says who paid.
        DB::table('payments')->where(fn ($q) => $match($q->where('user_id', $id), 'customer_email'))
            ->update(['user_id' => null, 'customer_name' => null, 'customer_email' => null, 'meta' => null]);

        // The student's own history goes. What admins did stays on record (who and when), with the student's details blanked.
        DB::table('activity_logs')->where('actor_type', 'student')->where('actor_id', $id)->delete();
        $needles = array_filter([$email, $phone]);
        $rows = DB::table('activity_logs')->where(function ($q) use ($id, $needles) {
            $q->where(fn ($q) => $q->where('subject_type', User::class)->where('subject_id', $id));
            foreach ($needles as $needle) {
                $q->orWhere('description', 'like', "%{$needle}%")->orWhere('properties', 'like', "%{$needle}%");
            }
        })->get(['id', 'description']);
        foreach ($rows as $row) {
            DB::table('activity_logs')->where('id', $row->id)->update([
                'description' => str_ireplace(array_filter([...$needles, trim((string) $student->name)], fn ($v) => strlen($v) > 2), '[wiped]', $row->description),
                'properties' => null,
            ]);
        }

        ActivityLog::record(event: 'student.wiped', description: "Student #{$id} was permanently wiped.", properties: ['student_id' => $id]);
    }
}
