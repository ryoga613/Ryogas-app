<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 案件と担当者のつながり
    public function up(): void
    {
        Schema::create('case_assignees', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('customer_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false); // 主担当か（1人だけなのは Action で守る）
            $table->timestamps();

            $table->unique(['customer_case_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_assignees');
    }
};
