<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 管理会社（申込みの送り先）
    public function up(): void
    {
        Schema::create('management_companies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('apply_method'); // Enum ApplyMethod
            $table->string('apply_url')->nullable(); // web なら必須（FormRequest でチェック）
            $table->string('email')->nullable(); // email なら必須
            $table->string('fax')->nullable(); // fax なら必須
            $table->string('phone')->nullable();
            $table->text('memo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('management_companies');
    }
};
