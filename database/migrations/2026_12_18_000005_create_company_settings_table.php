<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 会社ごとの計算ルールと設定（会社1社に1行）
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('company_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('brokerage_fee_months', 3, 2)->default(1.00); // 仲介手数料は家賃の何か月分か
            $table->decimal('tax_rate', 4, 2)->default(10.00); // 消費税率（%）
            $table->string('proration_method')->default('days_in_month'); // Enum ProrationMethod
            $table->boolean('prorate_common_fee')->default(true); // 共益費も日割りするか
            $table->string('rounding')->default('floor'); // Enum Rounding
            $table->unsignedTinyInteger('next_next_month_from_day')->nullable(); // この日以降の入居なら翌々月分も取る
            $table->unsignedSmallInteger('form_link_expire_days')->default(7); // 申込み URL の期限（日）
            $table->foreignId('disclosure_template_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
