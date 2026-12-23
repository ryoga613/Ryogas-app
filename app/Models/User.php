<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $company_id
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
 * @property string|null $reported_by
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
// MustVerifyEmail：登録したときに確認メールを送り、メールアドレスが本人のものか確かめる
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasUlids;

    /**
     * DB の初期値（マイグレーションの default）と同じ値。変えるときは、両方をそろえる。
     * 作ったばかりで、まだ DB から読み直していない User でも、この値を持つようにする
     * （strict モードでは、モデルにない列を読むとエラーになるため）
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => null,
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

    // 確認メールを送る。登録・送り直し・アドレスの変更のどこから送っても、必ずここを通る。
    // 送った日時を updated_at に残す。最後に送ってから7日は、未確認の登録を消さないため
    // （registrations:purge-unverified。送った直後に消えると、届いたリンクを押しても先に進めない）
    public function sendEmailVerificationNotification(): void
    {
        $this->touch();

        parent::sendEmailVerificationNotification();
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

    // ログインさせてよいか：今使える人と、待てば使える人（/pending の画面を見るため）。
    // 停止・却下・報告された人と、active でない開発者は入れない
    public function canLogIn(): bool
    {
        return $this->canUseApp() || $this->pendingReason() !== null;
    }

    // この人が使うログイン画面のルート名
    public function loginRouteName(): string
    {
        return $this->is_developer ? 'developer.login' : 'login';
    }

    /**
     * 使えない理由が「待てば使えるようになる（承認待ち・会社の停止）」ものなら、その種類を返す。
     * 「承認を待っています」の画面（/pending）に、どの文を出すかと、参加の申請を送ってよいかに使う。
     * 使える人や、本人が停止・却下・報告された人は null（後者は can-use-app がログアウトさせる）
     *
     * @return 'member_pending'|'company_pending'|'company_suspended'|null
     */
    public function pendingReason(): ?string
    {
        if ($this->canUseApp() || $this->is_developer) {
            return null;
        }

        // 本人が停止・却下・報告された人は、待っても使えるようにならない
        if (! in_array($this->status, [UserStatus::Active, UserStatus::Pending], true)) {
            return null;
        }

        // 上から順に見て、最初に当てはまったものを返す。
        // 会社が止められているかを先に見る。止められた会社の管理者には参加の申請を送らないので、
        // 承認待ちの社員にも「申請を送りました」ではなく「利用を停止しています」を出すため
        return match (true) {
            $this->company?->status === CompanyStatus::Suspended => 'company_suspended',
            // 本人が承認待ち（会社コードで参加した社員）
            $this->status === UserStatus::Pending => 'member_pending',
            // 本人は使えるが、会社がまだ承認待ち（会社を登録したばかりの社長）
            $this->company?->status === CompanyStatus::Pending => 'company_pending',
            default => null,
        };
    }
}
