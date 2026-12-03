<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('global_products', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('barcode')->constrained('global_products')->restrictOnDelete();
            $table->unsignedInteger('format_quantity')->nullable()->after('merged_into_id');
            $table->string('format_unit', 5)->nullable()->after('format_quantity');
            $table->unsignedInteger('linked_shops_count')->default(0)->after('format_unit');
            $table->timestamp('checked_at')->nullable()->after('linked_shops_count');
            $table->index(['status', 'linked_shops_count', 'created_at', 'id'], 'global_products_queue_index');
        });

        DB::statement(
            'UPDATE global_products SET linked_shops_count = '
            .'(SELECT COUNT(*) FROM shop_products WHERE shop_products.global_product_id = global_products.id)'
        );
    }

    public function down(): void
    {
        Schema::table('global_products', function (Blueprint $table) {
            $table->dropIndex('global_products_queue_index');
            $table->dropConstrainedForeignId('merged_into_id');
            $table->dropColumn(['format_quantity', 'format_unit', 'linked_shops_count', 'checked_at']);
        });
    }
};
