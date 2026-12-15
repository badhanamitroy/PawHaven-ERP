<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table): void {
            $table->foreignId('parent_id')
                ->nullable()
                ->after('company_id')
                ->constrained('product_categories')
                ->restrictOnDelete();
            $table->string('image_path')->nullable()->after('description');
            $table->string('meta_title', 160)->nullable()->after('is_active');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
            $table->index(['company_id', 'parent_id', 'order'], 'product_categories_hierarchy_idx');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->string('short_description', 500)->nullable()->after('sku');
            $table->string('brand', 120)->nullable()->after('description');
            $table->string('product_type', 60)->nullable()->after('brand');
            $table->unsignedInteger('cost_price_minor')->nullable()->after('sale_price_minor');
            $table->unsignedSmallInteger('tax_rate_bps')->default(0)->after('cost_price_minor');
            $table->boolean('is_physical')->default(true)->after('is_featured');
            $table->unsignedInteger('weight_grams')->nullable()->after('is_physical');
            $table->unsignedInteger('length_mm')->nullable()->after('weight_grams');
            $table->unsignedInteger('width_mm')->nullable()->after('length_mm');
            $table->unsignedInteger('height_mm')->nullable()->after('width_mm');
            $table->string('meta_title', 160)->nullable()->after('storage_instructions');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn([
                'short_description',
                'brand',
                'product_type',
                'cost_price_minor',
                'tax_rate_bps',
                'is_physical',
                'weight_grams',
                'length_mm',
                'width_mm',
                'height_mm',
                'meta_title',
                'meta_description',
            ]);
        });

        Schema::table('product_categories', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropIndex('product_categories_hierarchy_idx');
                $table->dropConstrainedForeignId('parent_id');
                $table->dropColumn([
                    'image_path',
                    'meta_title',
                    'meta_description',
                ]);
            } else {
                $table->dropForeign(['parent_id']);
                $table->dropIndex('product_categories_hierarchy_idx');
                $table->dropColumn([
                    'parent_id',
                    'image_path',
                    'meta_title',
                    'meta_description',
                ]);
            }
        });
    }
};
