<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 保証会社と保証料の計算方法
    public function up(): void
    {
        Schema::create('guarantee_companies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->decimal('initial_rate', 5, 2)->nullable(); // 初回保証料の率（%）
            $table->string('base'); // Enum GuaranteeBase
            $table->unsignedInteger('min_amount')->nullable(); // 最低金額（円）
            $table->unsignedInteger('fixed_amount')->nullable(); // 定額のとき（円）
            $table->boolean('is_default')->default(false); // 計算画面で最初に選んでおくか
            $table->boolean('is_active')->default(true); // 消さずに止めるための印
            $table->timestamps();

            // 同じ会社に、同じ名前の保証会社を2つ作れないようにする
            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guarantee_companies');
    }
};
