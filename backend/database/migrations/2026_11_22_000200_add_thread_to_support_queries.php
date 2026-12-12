<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('support_queries') && ! Schema::hasColumn('support_queries', 'thread')) {
            Schema::table('support_queries', function (Blueprint $table) {
                $table->json('thread')->nullable()->after('message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('support_queries') && Schema::hasColumn('support_queries', 'thread')) {
            Schema::table('support_queries', function (Blueprint $table) {
                $table->dropColumn('thread');
            });
        }
    }
};
