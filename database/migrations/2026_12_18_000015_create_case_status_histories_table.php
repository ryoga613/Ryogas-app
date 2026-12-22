<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ステータスを変えた記録（上書きも削除もしない）
    public function up(): void
    {
        Schema::create('case_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('customer_case_id')->constrained()->cascadeOnDelete();
            $table->string('from_status')->nullable(); // 登録のときは null
            $table->string('to_status');
            $table->foreignUlid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable(); // 理由
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_status_histories');
    }
};
