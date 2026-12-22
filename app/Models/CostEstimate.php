<?php

namespace App\Models;

use App\Enums\EstimateType;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 初期費用の見積もり
 *
 * @property string $id
 * @property string $company_id
 * @property string $customer_case_id
 * @property string|null $property_id
 * @property string $property_name
 * @property CarbonImmutable $move_in_date
 * @property EstimateType $type
 * @property string|null $guarantee_company_id
 * @property int $total
 * @property string|null $created_by
 * @property CarbonImmutable|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CostEstimate extends Model
{
    use BelongsToCompany;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'customer_case_id', 'property_id', 'property_name', 'move_in_date', 'type',
        'guarantee_company_id', 'total', 'created_by', 'sent_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'move_in_date' => 'immutable_date',
            'type' => EstimateType::class,
            'total' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<CostEstimateItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CostEstimateItem::class)->orderBy('sort_order');
    }

    /** @return BelongsTo<CustomerCase, $this> */
    public function customerCase(): BelongsTo
    {
        return $this->belongsTo(CustomerCase::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<GuaranteeCompany, $this> */
    public function guaranteeCompany(): BelongsTo
    {
        return $this->belongsTo(GuaranteeCompany::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
