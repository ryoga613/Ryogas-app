<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\ApplyMethod;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 入居の申込み
 *
 * @property string $id
 * @property string $company_id
 * @property string $customer_case_id
 * @property string $property_id
 * @property ApplyMethod $method
 * @property ApplicationStatus $status
 * @property string|null $form_token
 * @property CarbonImmutable|null $form_expires_at
 * @property array<string, mixed>|null $answers
 * @property CarbonImmutable|null $form_submitted_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $result_at
 * @property string|null $memo
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Application extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<ApplicationFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'customer_case_id', 'property_id', 'method', 'status', 'form_token', 'form_expires_at',
        'answers', 'form_submitted_at', 'sent_at', 'result_at', 'memo', 'created_by',
    ];

    // 画面に props で渡すときに出さない（フォーム URL の鍵と、お客さんの個人情報）
    /** @var list<string> */
    protected $hidden = ['form_token', 'answers'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'method' => ApplyMethod::class,
            'status' => ApplicationStatus::class,
            'form_expires_at' => 'immutable_datetime',
            // お客さんの氏名・勤め先・収入などが入るので、暗号化して保存する（DB を見られても読めないように）
            'answers' => 'encrypted:array',
            'form_submitted_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'result_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CustomerCase, $this> */
    public function customerCase(): BelongsTo
    {
        return $this->belongsTo(CustomerCase::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<DisclosureDocument, $this> */
    public function disclosureDocuments(): HasMany
    {
        return $this->hasMany(DisclosureDocument::class);
    }
}
