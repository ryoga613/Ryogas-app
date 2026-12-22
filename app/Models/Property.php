<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * 物件（部屋）
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $management_company_id
 * @property string $name
 * @property string|null $room_number
 * @property string|null $address
 * @property string|null $layout
 * @property string|null $area_sqm
 * @property int $rent
 * @property int $common_fee
 * @property int $deposit
 * @property int $key_money
 * @property CarbonImmutable|null $available_from
 * @property string|null $equipment
 * @property string|null $memo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Property extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'management_company_id', 'name', 'room_number', 'address', 'layout', 'area_sqm',
        'rent', 'common_fee', 'deposit', 'key_money', 'available_from', 'equipment', 'memo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'area_sqm' => 'decimal:2',
            'rent' => 'integer',
            'common_fee' => 'integer',
            'deposit' => 'integer',
            'key_money' => 'integer',
            'available_from' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<ManagementCompany, $this> */
    public function managementCompany(): BelongsTo
    {
        return $this->belongsTo(ManagementCompany::class);
    }

    /** @return HasOne<PropertyDisclosure, $this> */
    public function disclosure(): HasOne
    {
        return $this->hasOne(PropertyDisclosure::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** @return HasMany<CostEstimate, $this> */
    public function costEstimates(): HasMany
    {
        return $this->hasMany(CostEstimate::class);
    }
}
