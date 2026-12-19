<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * 不動産会社。会社ごとのスコープは付けない（会社そのものなので）
 *
 * @property int $id
 * @property string $name
 * @property string $license_number
 * @property string|null $address
 * @property string|null $phone
 * @property string $join_code
 * @property CompanyStatus $status
 * @property CarbonImmutable|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name', 'license_number', 'address', 'phone', 'join_code', 'status', 'approved_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'approved_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<User, $this> */
    public function admins(): HasMany
    {
        return $this->users()->where('role', UserRole::Admin);
    }

    /** @return HasOne<CompanySetting, $this> */
    public function setting(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }

    /** @return HasMany<TodoDeadlineRule, $this> */
    public function deadlineRules(): HasMany
    {
        return $this->hasMany(TodoDeadlineRule::class);
    }

    /** @return HasMany<GuaranteeCompany, $this> */
    public function guaranteeCompanies(): HasMany
    {
        return $this->hasMany(GuaranteeCompany::class);
    }

    /** @return HasMany<FixedFee, $this> */
    public function fixedFees(): HasMany
    {
        return $this->hasMany(FixedFee::class);
    }

    /** @return HasMany<ManagementCompany, $this> */
    public function managementCompanies(): HasMany
    {
        return $this->hasMany(ManagementCompany::class);
    }

    /** @return HasMany<Property, $this> */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /** @return HasMany<CustomerCase, $this> */
    public function customerCases(): HasMany
    {
        return $this->hasMany(CustomerCase::class);
    }
}
