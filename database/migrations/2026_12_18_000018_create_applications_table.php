<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 申込み（申込み1回に1行）
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('customer_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('property_id')->constrained()->restrictOnDelete(); // 申込みがある物件は消せない
            $table->string('method'); // Enum ApplyMethod
            $table->string('status'); // Enum ApplicationStatus
            $table->string('form_token', 40)->nullable()->unique(); // フォーム URL の鍵
            $table->dateTime('form_expires_at')->nullable();
            $table->text('answers')->nullable(); // encrypted:array（暗号化すると長くなるので text）
            $table->timestamp('form_submitted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('result_at')->nullable();
            $table->text('memo')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_case_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
