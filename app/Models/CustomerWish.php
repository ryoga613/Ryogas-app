<?php

namespace App\Models;

use App\Enums\WishSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 希望条件。company_id の列がないので、会社ごとのスコープは案件からたどって守る
 *
 * @property int $id
 * @property string $customer_case_id
 * @property int|null $budget
 * @property string|null $area
 * @property string|null $layout
 * @property string|null $move_in_timing
 * @property string|null $must_haves
 * @property WishSource $source
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
class CustomerWish extends Model
{
    // 上書きしない記録なので updated_at の列はない
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['customer_case_id', 'budget', 'area', 'layout', 'move_in_timing', 'must_haves', 'source', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'budget' => 'integer',
            'source' => WishSource::class,
        ];
    }

    /** @return BelongsTo<CustomerCase, $this> */
    public function customerCase(): BelongsTo
    {
        return $this->belongsTo(CustomerCase::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
