<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 重説のひな形は本番でも要る。会社の設定がひな形を指すので、デモデータより先に入れる
        $this->call(DisclosureTemplateSeeder::class);

        // 手元で触るためのデモデータは、本番では入れない
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
