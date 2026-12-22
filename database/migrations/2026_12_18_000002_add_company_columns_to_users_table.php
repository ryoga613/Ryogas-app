<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Laravel の users に、会社・権限・状態などの列を足す
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 開発者は会社に属さないので null にできる
            $table->foreignUlid('company_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->string('role')->nullable()->after('password'); // Enum UserRole。開発者は null
            // 入れ忘れたときに「使えない人」になるよう、初期値は承認待ちにする
            $table->string('status')->default('pending')->after('role'); // Enum UserStatus
            $table->boolean('is_developer')->default(false)->after('status');
            $table->string('takken_number')->nullable()->after('is_developer'); // 宅建士の登録番号（v1.25）
            $table->timestamp('approved_at')->nullable()->after('takken_number');
            $table->timestamp('reported_at')->nullable()->after('approved_at');
            $table->foreignUlid('reported_by')->nullable()->after('reported_at')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 外部キーの制約を先に外してから列を消す
            $table->dropConstrainedForeignId('company_id');
            $table->dropConstrainedForeignId('reported_by');
            $table->dropColumn(['role', 'status', 'is_developer', 'takken_number', 'approved_at', 'reported_at']);
        });
    }
};
