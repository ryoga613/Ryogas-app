<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * 決まった金額の費用（鍵交換代など）
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $code
 * @property string $name
 * @property int $amount
 * @property bool $default_on
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class FixedFee extends Model
{
    use BelongsToCompany;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'amount', 'default_on', 'is_active', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'default_on' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
