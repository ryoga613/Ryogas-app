<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 見積もりの明細1行。company_id の列がないので、会社ごとのスコープは見積もりからたどって守る
 *
 * @property int $id
 * @property string $cost_estimate_id
 * @property string|null $code
 * @property string $name
 * @property int $amount
 * @property string|null $calc_note
 * @property bool $is_manual
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CostEstimateItem extends Model
{
    /** @var list<string> */
    protected $fillable = ['cost_estimate_id', 'code', 'name', 'amount', 'calc_note', 'is_manual', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'is_manual' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<CostEstimate, $this> */
    public function costEstimate(): BelongsTo
    {
        return $this->belongsTo(CostEstimate::class);
    }
}
