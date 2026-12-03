<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('name', 80);
            $table->string('compared', 255)->collation('utf8mb4_bin')->unique();
            $table->json('spellings');
            $table->timestamps();
        });

        Schema::table('global_products', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->after('merged_into_id')->constrained('brands')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('global_products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('brand_id');
        });

        Schema::dropIfExists('brands');
    }
};
