<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 希望条件（決めた・変えたごとに1行足す）
    public function up(): void
    {
        Schema::create('customer_wishes', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('customer_case_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('budget')->nullable(); // 予算（円）
            $table->string('area')->nullable();
            $table->string('layout')->nullable();
            $table->string('move_in_timing')->nullable();
            $table->text('must_haves')->nullable();
            $table->string('source'); // Enum WishSource
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            // 上書きしない記録なので updated_at は持たない
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_wishes');
    }
};
