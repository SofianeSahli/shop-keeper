<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_products', function (Blueprint $table) {
            $table->char('name_language', 2)->nullable()->after('name');
            $table->boolean('name_from_catalog')->default(false)->after('name_language');
            $table->string('identity_key', 255)->collation('utf8mb4_bin')->nullable()->change();
        });

        DB::table('shop_products')->update(['name_language' => 'fr']);

        DB::statement(<<<'SQL'
            UPDATE shop_products
            JOIN global_products ON global_products.id = shop_products.global_product_id
            JOIN global_product_names ON global_product_names.global_product_id = global_products.id
                AND global_product_names.language = 'fr'
            SET shop_products.name_from_catalog = 1,
                shop_products.name = global_product_names.name,
                shop_products.compared_name = (
                    SELECT MIN(global_product_terms.compared) FROM global_product_terms
                    WHERE global_product_terms.global_product_id = global_products.id
                        AND global_product_terms.language = 'fr'
                        AND global_product_terms.kind = 'name'
                ),
                shop_products.identity_key = NULL
            WHERE global_products.status = 'verified' AND global_products.barcode IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::table('shop_products', function (Blueprint $table) {
            $table->dropColumn(['name_language', 'name_from_catalog']);
        });
    }
};
