<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 40)->unique(); // one row per distinct bug, counted
            $table->string('source', 30)->index();
            $table->string('message', 500);
            $table->string('url', 500)->nullable();
            $table->text('detail')->nullable();
            $table->unsignedInteger('times')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
    }
};
