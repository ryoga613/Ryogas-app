<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // やることと期限
    public function up(): void
    {
        Schema::create('todos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('customer_case_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable(); // 未完了は null
            $table->string('source'); // Enum TodoSource
            $table->string('auto_key')->nullable(); // Enum TodoKey（自動のやることの種類）
            $table->foreignUlid('message_id')->nullable()->constrained()->nullOnDelete(); // v1.5
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_case_id', 'completed_at', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('todos');
    }
};
