<?php

namespace App\Models;

use App\Enums\GuaranteeBase;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 保証会社と保証料の計算のしかた
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $initial_rate
 * @property GuaranteeBase $base
 * @property int|null $min_amount
 * @property int|null $fixed_amount
 * @property bool $is_default
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GuaranteeCompany extends Model
{
    use BelongsToCompany;

    /** @var list<string> */
    protected $fillable = [
        'company_id', 'name', 'initial_rate', 'base', 'min_amount', 'fixed_amount', 'is_default', 'is_active',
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
