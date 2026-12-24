<?php

namespace App\Actions\Cases;

use App\Enums\CaseStatus;
use App\Enums\WishSource;
use App\Models\CustomerCase;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * お客さんを登録する。案件・担当者・希望条件・履歴・自動のやること・操作ログを、まとめて作る。
 * 途中で失敗したら全部なかったことにする（担当者のいない案件などを残さないため）
 */
final class CreateCustomerCase
{
    private const WISH_FIELDS = ['budget', 'area', 'layout', 'move_in_timing', 'must_haves'];

    public function __construct(private readonly CreateAutoTodos $createAutoTodos) {}

    /** @param  array<string, mixed>  $data  StoreCustomerCaseRequest のチェックを通ったもの */
    public function handle(User $by, array $data): CustomerCase
    {
        return DB::transaction(function () use ($by, $data): CustomerCase {
            $case = new CustomerCase([
                ...Arr::only($data, ['nickname', 'referral_source', 'memo']),
                'status' => CaseStatus::Hearing,
                'last_action_at' => now(),
            ]);
            // company_id は $fillable にないので、1つずつ代入する
            $case->company_id = $by->company_id;
            $case->save();

            // attach：中間テーブル（case_assignees）に、担当者の行を足す
            foreach ($data['assignee_ids'] as $userId) {
                $case->assignees()->attach($userId, ['is_primary' => $userId === $data['primary_assignee_id']]);
            }

            // 希望条件は、どれか1つでも入っているときだけ作る
            $wish = Arr::whereNotNull(Arr::only($data, self::WISH_FIELDS));
            if ($wish !== []) {
                $case->wishes()->create([...$wish, 'source' => WishSource::Manual, 'created_by' => $by->id]);
            }

            $case->statusHistories()->create(['to_status' => CaseStatus::Hearing, 'changed_by' => $by->id]);
            $this->createAutoTodos->handle($case, 'hearing');
            Audit::record('case.created', $case, $by);

            return $case;
        });
    }
}
