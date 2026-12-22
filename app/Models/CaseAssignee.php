<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * 案件の担当者（案件と社員をつなぐ中間テーブル）。CustomerCase::assignees() と User::assignedCases() から使う
 *
 * @property int $id
 * @property string $customer_case_id
 * @property string $user_id
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CaseAssignee extends Pivot
{
    protected $table = 'case_assignees';

    // 中間テーブルだが id の列があるので、自動で増える id として扱う
    public $incrementing = true;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }
}
