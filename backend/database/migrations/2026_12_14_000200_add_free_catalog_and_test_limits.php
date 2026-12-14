<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            if (! Schema::hasColumn('courses', 'is_free_catalog')) {
                $table->boolean('is_free_catalog')->default(false)->index()->after('is_active');
            }
            if (! Schema::hasColumn('courses', 'catalog_type')) {
                $table->string('catalog_type', 24)->default('course')->after('is_free_catalog');
            }
            if (! Schema::hasColumn('courses', 'price_inr')) {
                $table->decimal('price_inr', 10, 2)->default(0)->after('catalog_type');
            }
            if (! Schema::hasColumn('courses', 'compare_at_price_inr')) {
                $table->decimal('compare_at_price_inr', 10, 2)->nullable()->after('price_inr');
            }
            if (! Schema::hasColumn('courses', 'is_featured_promo')) {
                $table->boolean('is_featured_promo')->default(false)->after('compare_at_price_inr');
            }
            if (! Schema::hasColumn('courses', 'is_published')) {
                $table->boolean('is_published')->default(false)->index()->after('is_featured_promo');
            }
            if (! Schema::hasColumn('courses', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('is_published');
            }
            if (! Schema::hasColumn('courses', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
            if (! Schema::hasColumn('courses', 'max_attempts')) {
                $table->unsignedInteger('max_attempts')->nullable()->after('ends_at');
            }
        });

        Schema::table('tests', function (Blueprint $table) {
            if (! Schema::hasColumn('tests', 'max_attempts')) {
                $table->unsignedInteger('max_attempts')->nullable()->after('is_published');
            }
            if (! Schema::hasColumn('tests', 'show_result_immediately')) {
                $table->boolean('show_result_immediately')->default(true)->after('max_attempts');
            }
            if (! Schema::hasColumn('tests', 'show_answer_explanations')) {
                $table->boolean('show_answer_explanations')->default(true)->after('show_result_immediately');
            }
            if (! Schema::hasColumn('tests', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('show_answer_explanations');
            }
            if (! Schema::hasColumn('tests', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $cols = array_filter([
                'is_free_catalog',
                'catalog_type',
                'price_inr',
                'compare_at_price_inr',
                'is_featured_promo',
                'is_published',
                'starts_at',
                'ends_at',
                'max_attempts',
            ], fn (string $c) => Schema::hasColumn('courses', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('tests', function (Blueprint $table) {
            $cols = array_filter([
                'max_attempts',
                'show_result_immediately',
                'show_answer_explanations',
                'starts_at',
                'ends_at',
            ], fn (string $c) => Schema::hasColumn('tests', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
