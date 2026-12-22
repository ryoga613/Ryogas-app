<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 作った重説（v1.25 で使う）
    public function up(): void
    {
        Schema::create('disclosure_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('disclosure_template_id')->constrained()->restrictOnDelete();
            $table->string('status'); // Enum DisclosureStatus
            $table->text('content'); // encrypted:array
            $table->foreignUlid('takken_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->restrictOnDelete(); // v2
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disclosure_documents');
    }
};
