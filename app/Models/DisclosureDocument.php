<?php

namespace App\Models;

use App\Enums\DisclosureStatus;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 申込みごとに作った重要事項説明書
 *
 * @property int $id
 * @property int $company_id
 * @property int $application_id
 * @property int $disclosure_template_id
 * @property DisclosureStatus $status
 * @property array<string, mixed> $content
 * @property int|null $takken_user_id
 * @property CarbonImmutable|null $finalized_at
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DisclosureDocument extends Model
{
    use BelongsToCompany;

    /** @var list<string> */
    protected $fillable = [
        'company_id', 'application_id', 'disclosure_template_id', 'status', 'content', 'takken_user_id',
        'finalized_at', 'created_by', 'approved_by', 'approved_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DisclosureStatus::class,
            // お客さんの氏名などが入るので暗号化する
            'content' => 'encrypted:array',
            'finalized_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<DisclosureTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(DisclosureTemplate::class, 'disclosure_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function takkenUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'takken_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
