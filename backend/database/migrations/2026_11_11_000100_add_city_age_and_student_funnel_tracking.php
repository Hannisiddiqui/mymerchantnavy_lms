<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'city')) {
                $table->string('city', 120)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'age')) {
                $table->unsignedTinyInteger('age')->nullable()->after('city');
            }
            if (! Schema::hasColumn('users', 'phone_verified_at')) {
                $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            }
        });

        if (! Schema::hasTable('student_funnels')) {
            Schema::create('student_funnels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('phone', 15)->index();
                $table->string('email', 191)->nullable()->index();
                $table->string('name', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->unsignedTinyInteger('age')->nullable();
                $table->unsignedBigInteger('page_id')->nullable();
                $table->string('page_slug', 120)->nullable()->index();
                $table->string('page_title', 191)->nullable();
                $table->string('course_slug', 120)->index();
                $table->string('course_title', 191)->nullable();
                $table->string('product_id', 120)->nullable()->index();
                $table->string('payment_url', 500)->nullable();
                $table->string('rzp_order_id', 120)->nullable()->index();
                $table->string('rzp_payment_id', 120)->nullable();
                $table->decimal('amount', 10, 2)->nullable();
                $table->string('stage', 40)->default('otp_verified')->index();
                $table->timestamp('otp_verified_at')->nullable();
                $table->timestamp('details_filled_at')->nullable();
                $table->timestamp('payment_initiated_at')->nullable();
                $table->boolean('left_at_payment')->default(false)->index();
                $table->timestamp('left_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->unsignedSmallInteger('reminder_count')->default(0);
                $table->timestamp('last_reminded_at')->nullable();
                $table->string('last_reminder_channel', 30)->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['phone', 'course_slug'], 'sf_phone_course_idx');
                $table->index(['stage', 'left_at_payment'], 'sf_stage_dropoff_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_funnels');

        Schema::table('users', function (Blueprint $table) {
            foreach (['city', 'age', 'phone_verified_at'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

