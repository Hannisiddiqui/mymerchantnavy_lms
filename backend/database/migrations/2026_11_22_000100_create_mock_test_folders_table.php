<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mock_test_folders')) {
            Schema::create('mock_test_folders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('tests', function (Blueprint $table) {
            if (! Schema::hasColumn('tests', 'mock_test_folder_id')) {
                $table->foreignId('mock_test_folder_id')->nullable()->constrained('mock_test_folders')->nullOnDelete();
            }
            if (! Schema::hasColumn('tests', 'folder_position')) {
                $table->unsignedInteger('folder_position')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tests', function (Blueprint $table) {
            if (Schema::hasColumn('tests', 'mock_test_folder_id')) {
                $table->dropConstrainedForeignId('mock_test_folder_id');
            }
            if (Schema::hasColumn('tests', 'folder_position')) {
                $table->dropColumn('folder_position');
            }
        });

        Schema::dropIfExists('mock_test_folders');
    }
};
