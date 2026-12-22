<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * 操作ログ（だれが・いつ・何に・何をしたか）を audit_logs に1行書く。
 * 個人情報にさわる操作（案件を開く、申込みを見る・PDF を出す、など）の場所で呼ぶ。
 *
 * 例：Audit::record('case.viewed', $case);
 */
final class Audit
{
    public static function record(string $action, Model $subject, ?User $by = null): void
    {
        // 省いたら、ログイン中の人
        $by ??= auth()->user();

        $log = new AuditLog([
            'user_id' => $by?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(), // 'customer_case' など（AppServiceProvider の morph map）
            'subject_id' => $subject->getKey(),
            'ip_address' => request()->ip(),
        ]);
        // company_id は $fillable にないので、1つずつ代入する
        $log->company_id = self::companyIdOf($subject) ?? $by?->company_id;
        $log->save();
    }

    // 会社そのものなら自分の id、止めたメールアドレスなら報告した会社、それ以外は company_id の列
    private static function companyIdOf(Model $subject): ?string
    {
        if ($subject instanceof Company) {
            return $subject->id;
        }

        if ($subject instanceof BlockedEmail) {
            return $subject->reported_company_id;
        }

        return $subject->getAttribute('company_id');
    }
}
