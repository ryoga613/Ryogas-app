<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 重説のひな形（全社共通。v1.25 で使う）
    public function up(): void
    {
        Schema::create('disclosure_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('view_name'); // PDF を作るビュー
            $table->json('fields'); // 入れる項目の一覧（key・label・from）
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disclosure_templates');
    }
};
