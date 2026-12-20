<?php

namespace App\Actions\Company;

use App\Enums\ProrationMethod;
use App\Enums\Rounding;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\DisclosureTemplate;

/**
 * 会社を作ったときに、その会社の設定（計算ルールなど）を初期値で1行作る。
 * 会社の登録（Task 6）と、Company の Factory から呼ぶ
 */
final class CreateCompanyDefaults
{
    public function handle(Company $company): CompanySetting
    {
        // 初期値はここに書く（テーブル設計の4章）。DB の default は書き忘れたときの保険
        $setting = new CompanySetting([
            'brokerage_fee_months' => '1.00',
            'tax_rate' => '10.00',
            'proration_method' => ProrationMethod::DaysInMonth,
            'prorate_common_fee' => true,
            'rounding' => Rounding::Floor,
            'next_next_month_from_day' => null,
            'form_link_expire_days' => 7,
            // 使える重説のひな形のうち、いちばん古いもの。まだ1つもなければ null
            'disclosure_template_id' => DisclosureTemplate::query()->where('is_active', true)->orderBy('id')->value('id'),
        ]);
        // company_id は $fillable にないので、1つずつ代入する
        $setting->company_id = $company->id;
        $setting->save();

        return $setting;
    }
}
