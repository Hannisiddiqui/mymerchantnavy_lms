<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doubts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('chapters')->cascadeOnDelete();
            $table->string('topic_number')->nullable();
            $table->string('topic_name')->nullable();
            $table->text('question_text');
            $table->text('attachment_url')->nullable();
            $table->string('status', 32)->default('open'); // open, answered, closed
            $table->foreignId('assigned_to')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('replied_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status']);
            $table->index(['course_id', 'subject_id']);
            $table->index('status');
        });

        Schema::create('doubt_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doubt_id')->constrained('doubts')->cascadeOnDelete();
            $table->unsignedBigInteger('sender_id');
            $table->string('sender_role', 32); // 'student', 'admin'
            $table->text('message');
            $table->text('attachment_url')->nullable();
            $table->timestamps();

            $table->index(['doubt_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doubt_replies');
        Schema::dropIfExists('doubts');
    }
};
