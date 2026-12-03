<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_changes', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('action', 20);
            $table->foreignId('global_product_id')->nullable()->constrained('global_products')->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->restrictOnDelete();
            $table->json('details');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_changes');
    }
};
