<?php

namespace App\Models;

use App\Enums\CaseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 案件の状態が変わった記録
 *
 * @property int $id
 * @property string $customer_case_id
 * @property CaseStatus|null $from_status
 * @property CaseStatus $to_status
 * @property string|null $changed_by
 * @property string|null $note
 * @property Carbon|null $created_at
 */
class CaseStatusHistory extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['customer_case_id', 'from_status', 'to_status', 'changed_by', 'note'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'from_status' => CaseStatus::class,
            'to_status' => CaseStatus::class,
        ];
    }

    /** @return BelongsTo<CustomerCase, $this> */
    public function customerCase(): BelongsTo
    {
        return $this->belongsTo(CustomerCase::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
