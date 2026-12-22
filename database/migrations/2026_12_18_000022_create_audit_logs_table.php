<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // だれが何を見た・変えたかの記録（上書きも削除もしない）
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('company_id')->nullable()->constrained()->restrictOnDelete(); // どの会社の操作か（開発者が会社を承認したときなどは、その会社）
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action'); // case.viewed など
            $table->string('subject_type');
            $table->ulid('subject_id'); // 案件を完全削除しても残すので外部キーにしない
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
