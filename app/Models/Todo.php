<?php

namespace App\Models;

use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\TodoFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * やること
 *
 * @property string $id
 * @property string $company_id
 * @property string $customer_case_id
 * @property string $title
 * @property CarbonImmutable|null $due_date
 * @property CarbonImmutable|null $completed_at
 * @property TodoSource $source
 * @property TodoKey|null $auto_key
 * @property string|null $message_id
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Todo extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<TodoFactory> */
    use HasFactory;

    use HasUlids;

    /** @var list<string> */
    protected $fillable = [
        'customer_case_id', 'title', 'due_date', 'completed_at', 'source', 'auto_key', 'message_id', 'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_date' => 'immutable_date',
            'completed_at' => 'immutable_datetime',
            'source' => TodoSource::class,
            'auto_key' => TodoKey::class,
        ];
    }

    /** @return BelongsTo<CustomerCase, $this> */
    public function customerCase(): BelongsTo
    {
        return $this->belongsTo(CustomerCase::class);
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
