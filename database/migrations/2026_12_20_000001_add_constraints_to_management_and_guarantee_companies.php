<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 画面の入力チェック（FormRequest）をすり抜けても、DB が最後にまちがったデータを止めるための制約。
    // 書き方が DB ごとにちがうので、本番と同じ MySQL のときだけ足す
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // 管理会社：申込みの方法に合う送り先が必須（web なら URL、email ならメール、fax なら FAX）。
        // 送り先がないと、申込みを送れない。空の文字（''）はここでは止めず、FormRequest で止める
        DB::statement(<<<'SQL'
            ALTER TABLE management_companies ADD CONSTRAINT management_companies_destination_required CHECK (
                (apply_method = 'web' AND apply_url IS NOT NULL)
                OR (apply_method = 'email' AND email IS NOT NULL)
                OR (apply_method = 'fax' AND fax IS NOT NULL)
            )
            SQL);

        // 保証会社：最初に選んでおく保証会社（is_default）は、会社に1社だけ。
        // CHECK 制約はほかの行とくらべられないので、生成列（ほかの列から DB が計算する列）とユニーク制約を使う。
        // is_default が true の行だけ company_id が入り、false の行は NULL になる。
        // ユニーク制約は NULL どうしを同じとみなさないので、false の行はいくつあってもよく、true の行だけが会社に1つになる
        Schema::table('guarantee_companies', function (Blueprint $table) {
            $table->unsignedBigInteger('default_company_id')->nullable()
                ->storedAs('IF(is_default, company_id, NULL)')
                ->after('is_default');
            $table->unique('default_company_id');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('guarantee_companies', function (Blueprint $table) {
            $table->dropUnique(['default_company_id']);
            $table->dropColumn('default_company_id');
        });

        DB::statement('ALTER TABLE management_companies DROP CHECK management_companies_destination_required');
    }
};
