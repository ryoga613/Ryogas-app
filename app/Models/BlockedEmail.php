<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 登録できないメールアドレス（通報された人）。会社をまたいで使うので、会社ごとのスコープは付けない
 *
 * @property string $id
 * @property string $email
 * @property string|null $reported_company_id
 * @property string|null $reported_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BlockedEmail extends Model
{
    use HasUlids;

    /** @var list<string> */
    protected $fillable = ['email', 'reported_company_id', 'reported_by'];

    /** @return BelongsTo<Company, $this> */
    public function reportedCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'reported_company_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
