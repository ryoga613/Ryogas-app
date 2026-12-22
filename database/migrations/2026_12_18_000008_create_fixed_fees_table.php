<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 火災保険・鍵交換などの決まった費用
    public function up(): void
    {
        Schema::create('fixed_fees', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->string('code')->nullable(); // 項目の種類（プログラム用）
            $table->string('name');
            $table->unsignedInteger('amount'); // 金額（円）
            $table->boolean('default_on')->default(false); // 最初からチェックしておくか
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order'); // 表示の順番
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_fees');
    }
};
