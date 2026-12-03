<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_products', function (Blueprint $table) {
            $table->timestamp('removed_at')->nullable()->after('purchase_price');
            $table->index(['shop_id', 'removed_at', 'compared_name', 'identity_key'], 'shop_products_on_sale_index');
        });
    }

    public function down(): void
    {
        Schema::table('shop_products', function (Blueprint $table) {
            $table->dropIndex('shop_products_on_sale_index');
            $table->dropColumn('removed_at');
        });
    }
};
