<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // このアプリを使う仲介会社
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('license_number'); // 宅建業の免許番号（会社の登録のときに必ず入れる）
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('join_code', 9)->unique(); // 社員が参加するときの会社コード（例：K7P2-QX9M）
            $table->string('status'); // Enum CompanyStatus
            $table->timestamp('approved_at')->nullable(); // 開発者が承認した日時
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
