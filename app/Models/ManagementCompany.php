<?php

namespace App\Models;

use App\Enums\ApplyMethod;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\ManagementCompanyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 管理会社（申込みの送り先）
 *
 * @property string $id
 * @property string $company_id
 * @property string $name
 * @property ApplyMethod $apply_method
 * @property string|null $apply_url
 * @property string|null $email
 * @property string|null $fax
 * @property string|null $phone
 * @property string|null $memo
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ManagementCompany extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<ManagementCompanyFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = ['name', 'apply_method', 'apply_url', 'email', 'fax', 'phone', 'memo', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'apply_method' => ApplyMethod::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Property, $this> */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }
}
