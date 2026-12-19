<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // 開発者でなければ会社が必須、という決まりを DB に入れる（CHECK 制約）。
    // 会社に入っていない社員がいると、会社ごとのしぼりこみをすり抜けるため。
    // コードのどこかに抜け道があっても、DB が最後に止める
    public function up(): void
    {
        // CHECK 制約の書き方は DB ごとにちがうので、本番と同じ MySQL のときだけ足す
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_company_required CHECK (is_developer = 1 OR company_id IS NOT NULL)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE users DROP CHECK users_company_required');
    }
};
