<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 自動のやることの期限の日数（会社ごと・種類ごとに1行）
    public function up(): void
    {
        Schema::create('todo_deadline_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->string('key'); // 自動のやることの種類（hearing・screening など）
            $table->unsignedSmallInteger('days'); // 期限の日数。moved_in だけは月数
            $table->timestamps();

            $table->unique(['company_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('todo_deadline_rules');
    }
};
