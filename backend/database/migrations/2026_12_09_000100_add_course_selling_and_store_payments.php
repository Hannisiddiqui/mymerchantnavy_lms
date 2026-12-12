<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Courses can be sold one by one in the mobile app (no batches). The price is in rupees; the store product ids are
        // what Google Play and the App Store call this course.
        Schema::table('courses', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->after('description');
            $table->boolean('is_on_sale')->default(false)->after('price')->index();
            $table->string('google_product_id', 100)->nullable()->after('is_on_sale');
            $table->string('apple_product_id', 100)->nullable()->after('google_product_id');
        });

        // A payment is now for a batch (the website) or a course (the app), made through Razorpay, Google Play or Apple.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->after('batch_id')->constrained('courses')->nullOnDelete();
            $table->string('provider', 20)->default('razorpay')->after('status'); // razorpay | google | apple
            $table->string('store_transaction_id', 120)->nullable()->unique()->after('razorpay_payment_id'); // Google order id / Apple transaction id
            $table->text('external_transaction_token')->nullable()->after('store_transaction_id'); // Google "alternative billing" token
            $table->timestamp('reported_to_google_at')->nullable()->after('external_transaction_token');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_id');
            $table->dropColumn(['provider', 'store_transaction_id', 'external_transaction_token', 'reported_to_google_at']);
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['price', 'is_on_sale', 'google_product_id', 'apple_product_id']);
        });
    }
};
