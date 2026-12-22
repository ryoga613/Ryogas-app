<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 見積もりの明細
    public function up(): void
    {
        Schema::create('cost_estimate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('cost_estimate_id')->constrained()->cascadeOnDelete();
            $table->string('code')->nullable(); // 手で足した項目は null
            $table->string('name');
            $table->integer('amount'); // 値引きはマイナスになるので unsigned にしない
            $table->string('calc_note')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_estimate_items');
    }
};
