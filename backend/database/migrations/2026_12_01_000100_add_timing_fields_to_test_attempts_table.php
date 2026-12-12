<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('test_attempts', 'timer_mode')) {
                $table->string('timer_mode', 16)->default('system')->after('status');
            }
            if (! Schema::hasColumn('test_attempts', 'allocated_minutes')) {
                $table->unsignedInteger('allocated_minutes')->nullable()->after('timer_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('test_attempts', function (Blueprint $table) {
            if (Schema::hasColumn('test_attempts', 'allocated_minutes')) {
                $table->dropColumn('allocated_minutes');
            }
            if (Schema::hasColumn('test_attempts', 'timer_mode')) {
                $table->dropColumn('timer_mode');
            }
        });
    }
};
