<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 連絡（経路がちがっても同じテーブル）
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            // v2 でだれかわからない連絡を入れるので null にできる
            $table->foreignUlid('customer_case_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('channel'); // Enum MessageChannel
            $table->string('direction'); // Enum MessageDirection
            $table->string('counterpart'); // Enum Counterpart
            $table->text('body');
            $table->boolean('is_auto')->default(false); // アプリが自動で記録したか
            $table->dateTime('occurred_at'); // 連絡があった日時
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_id')->nullable()->unique(); // v2 用。公式 LINE などのメッセージ ID
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
