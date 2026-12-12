<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'student_code')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('student_code', 24)->nullable()->unique()->after('id');
            });
        }

        // Backfill existing real students who have at least one enrollment, ordered by first purchase/enrollment time
        $rows = DB::table('enrollments')
            ->join('users', 'users.id', '=', 'enrollments.user_id')
            ->where('users.is_preview', false)
            ->whereNull('users.student_code')
            ->selectRaw('enrollments.user_id, MIN(COALESCE(enrollments.purchase_date, enrollments.assigned_at, enrollments.created_at)) as first_at')
            ->groupBy('enrollments.user_id')
            ->orderBy('first_at')
            ->orderBy('enrollments.user_id')
            ->get();

        $seq = 0;
        $existingMax = DB::table('users')
            ->whereNotNull('student_code')
            ->pluck('student_code')
            ->map(function ($code) {
                if (preg_match('/^MMN\d{4}(\d+)$/', (string) $code, $m)) {
                    return (int) $m[1];
                }

                return 0;
            })
            ->max();
        $seq = (int) ($existingMax ?? 0);

        foreach ($rows as $row) {
            $seq++;
            $dt = $row->first_at
                ? Carbon::parse($row->first_at, 'UTC')->setTimezone('Asia/Kolkata')
                : now('Asia/Kolkata');
            $code = 'MMN'.$dt->format('ym').str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            DB::table('users')->where('id', $row->user_id)->update(['student_code' => $code]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'student_code')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique(['student_code']);
                $table->dropColumn('student_code');
            });
        }
    }
};
