<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 「知らない人」と報告されたメールアドレス（会社に属さない）
    public function up(): void
    {
        Schema::create('blocked_emails', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('email')->unique(); // 小文字にして保存する
            $table->foreignUlid('reported_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->foreignUlid('reported_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_emails');
    }
};
