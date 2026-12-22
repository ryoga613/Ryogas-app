<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 物件（部屋1つに1行）
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('management_company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('room_number')->nullable();
            $table->string('address')->nullable();
            $table->string('layout')->nullable(); // 間取り
            $table->decimal('area_sqm', 6, 2)->nullable(); // 面積（㎡）
            $table->unsignedInteger('rent'); // 家賃（円）
            $table->unsignedInteger('common_fee')->default(0); // 共益費（円）
            $table->unsignedInteger('deposit')->default(0); // 敷金（円）
            $table->unsignedInteger('key_money')->default(0); // 礼金（円）
            $table->date('available_from')->nullable(); // 入居可能日
            $table->text('equipment')->nullable();
            $table->text('memo')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
