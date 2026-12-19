<?php

namespace App\Models;

use App\Enums\TodoKey;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * 自動のやることの期限（会社ごとに日数を変えられる）
 *
 * @property int $id
 * @property int $company_id
 * @property TodoKey $key
 * @property int $days
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TodoDeadlineRule extends Model
{
    use BelongsToCompany;

    /** @var list<string> */
    protected $fillable = ['company_id', 'key', 'days'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'key' => TodoKey::class,
            'days' => 'integer',
        ];
    }
}
