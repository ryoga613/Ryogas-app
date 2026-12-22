<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 見積もり（保存したときの金額を残す）
    public function up(): void
    {
        Schema::create('cost_estimates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('customer_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('property_id')->nullable()->constrained()->nullOnDelete();
            $table->string('property_name'); // 計算したときの物件名と部屋番号
            $table->date('move_in_date');
            $table->string('type'); // Enum EstimateType
            $table->foreignUlid('guarantee_company_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('total'); // 合計（円）
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_estimates');
    }
};
