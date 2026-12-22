<?php

namespace App\Models;

use App\Enums\GuaranteeBase;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\GuaranteeCompanyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 保証会社と保証料の計算のしかた
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property string|null $initial_rate
 * @property GuaranteeBase $base
 * @property int|null $min_amount
 * @property int|null $fixed_amount
 * @property bool $is_default
 * @property-read string|null $default_company_id is_default のときだけ company_id が入る、DB が計算する列（MySQL だけ。書かない）
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GuaranteeCompany extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<GuaranteeCompanyFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'name', 'initial_rate', 'base', 'min_amount', 'fixed_amount', 'is_default', 'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'initial_rate' => 'decimal:2',
            'base' => GuaranteeBase::class,
            'min_amount' => 'integer',
            'fixed_amount' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<CostEstimate, $this> */
    public function costEstimates(): HasMany
    {
        return $this->hasMany(CostEstimate::class);
    }
}
