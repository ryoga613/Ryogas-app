<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * 操作ログ。書くときは App\Support\Audit::record() を使う
 *
 * @property int $id
 * @property int|null $company_id
 * @property int|null $user_id
 * @property string $action
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 */
class AuditLog extends Model
{
    use BelongsToCompany;

    // 書いたら直さない記録なので updated_at の列はない
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['company_id', 'user_id', 'action', 'subject_type', 'subject_id', 'ip_address'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * 何についての記録か（案件・申込み・会社・社員）。subject_type と subject_id の2列で、いろいろな種類を指す
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
