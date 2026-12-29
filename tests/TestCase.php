<?php

namespace Tests;

use App\Enums\CaseStatus;
use App\Enums\UserStatus;
use App\Models\CustomerCase;
use App\Models\Todo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * DB に保存しない案件を組み立てる。点数の計算のように、中身だけあれば確かめられるテストで使う（DB を使わないので速い）。
     * openTodos と assignees は、with() で読み込んだときと同じ形で入れる
     *
     * @param  list<string|null>  $dueDates  終わっていないやることの期限（'2026-12-14' の形。null は期限なし）
     * @param  list<UserStatus>  $assignees  担当者の状態（1つにつき1人）
     */
    protected function fakeCase(
        CarbonImmutable $lastActionAt,
        CaseStatus $status = CaseStatus::Hearing,
        bool $hasNewContact = false,
        array $dueDates = [],
        array $assignees = [UserStatus::Active],
    ): CustomerCase {
        $case = new CustomerCase([
            'nickname' => '田中さん',
            'status' => $status,
            'has_new_contact' => $hasNewContact,
            'last_action_at' => $lastActionAt,
        ]);

        return $case
            ->setRelation('openTodos', new Collection(array_map(
                fn (?string $dueDate): Todo => new Todo(['title' => '連絡する', 'due_date' => $dueDate]),
                $dueDates,
            )))
            ->setRelation('assignees', new Collection(array_map(
                // status は $fillable にない（権限の列）ので、forceFill で入れる
                fn (UserStatus $userStatus): User => (new User)->forceFill(['status' => $userStatus]),
                $assignees,
            )));
    }
}
