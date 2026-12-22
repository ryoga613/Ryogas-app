<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 案件（お客さん1人に1行）
    public function up(): void
    {
        Schema::create('customer_cases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->string('nickname', 50); // 呼び名（検索に使うので暗号化しない）
            $table->string('referral_source')->nullable(); // 紹介元
            $table->text('memo')->nullable();
            $table->string('status'); // Enum CaseStatus
            $table->date('viewing_date')->nullable(); // 内見日
            $table->boolean('has_new_contact')->default(false); // 「連絡あり」
            $table->dateTime('last_action_at'); // 最後に対応した日時（急ぎ順に使う）
            $table->softDeletes(); // deleted_at（30日たったら完全削除）
            $table->foreignUlid('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'nickname']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_cases');
    }
};
