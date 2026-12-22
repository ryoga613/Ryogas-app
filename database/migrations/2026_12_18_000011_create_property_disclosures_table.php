<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 物件で決まる重説の項目（v1.25 で使う）
    public function up(): void
    {
        Schema::create('property_disclosures', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('property_id')->unique()->constrained()->cascadeOnDelete(); // 1部屋1行
            $table->json('items');
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_disclosures');
    }
};
