<?php

namespace App\Models;

use App\Enums\CaseStatus;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * 案件（お客さん1人の部屋さがし）
 *
 * @property string $id
 * @property string $company_id
 * @property string $nickname
 * @property string|null $referral_source
 * @property string|null $memo
 * @property CaseStatus $status
 * @property CarbonImmutable|null $viewing_date
 * @property bool $has_new_contact
 * @property CarbonImmutable $last_action_at
 * @property Carbon|null $deleted_at
 * @property string|null $deleted_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CustomerCase extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<CustomerCaseFactory> */
    use HasFactory;

    use HasUlids;

    // 消しても deleted_at に日時を入れるだけで、行は残す（30日たったら完全削除）
    use SoftDeletes;

    // 削除してから、元に戻せる日数。過ぎたら cases:purge が完全に消す
    private const RESTORABLE_DAYS = 30;

    /** @var list<string> */
    protected $fillable = [
        'nickname', 'referral_source', 'memo', 'status', 'viewing_date',
        'has_new_contact', 'last_action_at', 'deleted_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => CaseStatus::class,
            'viewing_date' => 'immutable_date',
            'has_new_contact' => 'boolean',
            'last_action_at' => 'immutable_datetime',
        ];
    }

    // この日時か、それより前に削除した案件は、完全に消す
    public static function purgeLimit(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(self::RESTORABLE_DAYS);
    }

    /**
     * その人が見てよい案件だけにしぼる。管理者は会社の全部、営業は自分が担当の案件だけ（会社は BelongsToCompany がしぼる）。
     * #[Scope] をつけると、CustomerCase::query()->visibleTo($user) のように、検索の途中で使える
     *
     * @param  Builder<CustomerCase>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->whereHas('assignees', fn (Builder $assignees) => $assignees->whereKey($user->id));
        }
    }

    /** @return HasMany<CustomerWish, $this> */
    public function wishes(): HasMany
    {
        return $this->hasMany(CustomerWish::class);
    }

    /**
     * 今の希望条件（いちばん新しい1行）。希望条件は上書きせずに行を足していくので、最後の行が今のもの
     *
     * @return HasOne<CustomerWish, $this>
     */
    public function currentWish(): HasOne
    {
        // id がいちばん大きい行。created_at だと同じ秒に2行できたときに決まらないため
        return $this->hasOne(CustomerWish::class)->latestOfMany();
    }

    /** @return BelongsToMany<User, $this, CaseAssignee> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'case_assignees')
            ->using(CaseAssignee::class)
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    // 主担当（is_primary の人）。いなければ null
    public function primaryAssignee(): ?User
    {
        return $this->assignees()->wherePivot('is_primary', true)->first();
    }

    /** @return HasMany<CaseStatusHistory, $this> */
    public function statusHistories(): HasMany
    {
        // 新しい順。同じ秒に2行あっても順番が決まるよう、id でも並べる
        return $this->hasMany(CaseStatusHistory::class)->latest()->latest('id');
    }

    /** @return HasMany<Todo, $this> */
    public function todos(): HasMany
    {
        return $this->hasMany(Todo::class);
    }

    /** @return HasMany<Todo, $this> */
    public function openTodos(): HasMany
    {
        return $this->todos()->whereNull('completed_at');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->latest('occurred_at')->latest('id');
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

    /** @return BelongsTo<User, $this> */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    // 最後に対応した日時を今にする（一覧の「急ぎ順」に使う）
    public function touchLastAction(): void
    {
        $this->last_action_at = now()->toImmutable();
        $this->save();
    }
}
