<?php

namespace App\Models;

use App\Enums\ProrationMethod;
use App\Enums\Rounding;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 会社ごとの計算ルール（1社1行）
 *
 * @property int $id
 * @property int $company_id
 * @property string $brokerage_fee_months
 * @property string $tax_rate
 * @property ProrationMethod $proration_method
 * @property bool $prorate_common_fee
 * @property Rounding $rounding
 * @property int|null $next_next_month_from_day
 * @property int $form_link_expire_days
 * @property int|null $disclosure_template_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CompanySetting extends Model
{
    use BelongsToCompany;

    /** @var list<string> */
    protected $fillable = [
        'company_id', 'brokerage_fee_months', 'tax_rate', 'proration_method', 'prorate_common_fee',
        'rounding', 'next_next_month_from_day', 'form_link_expire_days', 'disclosure_template_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            // decimal は float にせず、'1.00' のような文字で読む（お金の計算で誤差を出さないため）
            'brokerage_fee_months' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'proration_method' => ProrationMethod::class,
            'prorate_common_fee' => 'boolean',
            'rounding' => Rounding::class,
            'next_next_month_from_day' => 'integer',
            'form_link_expire_days' => 'integer',
        ];
    }

    /** @return BelongsTo<DisclosureTemplate, $this> */
    public function disclosureTemplate(): BelongsTo
    {
        return $this->belongsTo(DisclosureTemplate::class);
    }
}
