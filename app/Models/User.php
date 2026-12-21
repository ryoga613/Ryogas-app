<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $company_id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole|null $role
 * @property UserStatus $status
 * @property bool $is_developer
 * @property string|null $takken_number
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $reported_at
 * @property int|null $reported_by
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
// MustVerifyEmail：登録したときに確認メールを送り、メールアドレスが本人のものか確かめる
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * DB の初期値（マイグレーションの default）と同じ値。変えるときは、両方をそろえる。
     * 作ったばかりで、まだ DB から読み直していない User でも、この値を持つようにする
     * （strict モードでは、モデルにない列を読むとエラーになるため）
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'is_developer' => false,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'takken_number',
        // company_id・role・status・is_developer は入れない。権限や所属を変える列なので、
        // 画面から来た値をまとめて入れられないようにし、承認などの Action で1つずつ代入する
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'is_developer' => 'boolean',
            'approved_at' => 'immutable_datetime',
            'reported_at' => 'immutable_datetime',
        ];
    }

    // 社員の会社。User には会社ごとのスコープは付けない（ログインの処理で、だれがログインしたかを読むときにも使うため）
    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsToMany<CustomerCase, $this, CaseAssignee> */
    public function assignedCases(): BelongsToMany
    {
        return $this->belongsToMany(CustomerCase::class, 'case_assignees')
            ->using(CaseAssignee::class)
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    // アプリを使えるか：本人が有効で、さらに開発者か、会社が有効なとき
    public function canUseApp(): bool
    {
        if ($this->status !== UserStatus::Active) {
            return false;
        }

        return $this->is_developer || $this->company?->status === CompanyStatus::Active;
    }
}
