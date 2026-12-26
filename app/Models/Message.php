<?php

namespace App\Models;

use App\Enums\Counterpart;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 連絡の記録（LINE・電話・メールなど）
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $customer_case_id
 * @property MessageChannel $channel
 * @property MessageDirection $direction
 * @property Counterpart $counterpart
 * @property string $body
 * @property bool $is_auto
 * @property CarbonImmutable $occurred_at
 * @property string|null $created_by
 * @property string|null $external_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Message extends Model
{
    use BelongsToCompany;
    use HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'customer_case_id', 'channel', 'direction', 'counterpart', 'body',
        'is_auto', 'occurred_at', 'created_by', 'external_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'direction' => MessageDirection::class,
            'counterpart' => Counterpart::class,
            'is_auto' => 'boolean',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    // その人が手で書いた記録か（アプリが自動でつけた記録は、だれのものでもない）
    public function isWrittenBy(User $user): bool
    {
        return ! $this->is_auto && $this->created_by === $user->id;
    }

    /** @return BelongsTo<CustomerCase, $this> */
    public function customerCase(): BelongsTo
    {
        return $this->belongsTo(CustomerCase::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
