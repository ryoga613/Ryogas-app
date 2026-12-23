<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 最後に確認メールを送ってから7日たっても、メールアドレスの確認が済まない登録を消す（毎日1回。routes/console.php）。
 *
 * 残しておくと、他人のアドレスで登録されたとき、本当の持ち主が「すでに使われています」で登録できず、
 * 会社や社員の承認待ちの一覧にも、だれも操作できない行が残り続けるため。
 * 消すのは、一度も承認されていない人と会社だけ。確認の前はアプリを使えないので、案件などのデータは持っていない。
 *
 * 日にちは、社員の updated_at（最後に変わった日時）で数える。確認前の人でこれが変わるのは、
 * 確認メールを送ったとき（User::sendEmailVerificationNotification）と、パスワードを再設定したときだけ
 *
 * 操作ログ（audit_logs）には書かない。会社を指す記録を残すと、その会社を消せなくなるため。件数だけを出す
 */
class PurgeUnverifiedRegistrations extends Command
{
    private const DAYS = 7;

    /** @var string */
    protected $signature = 'registrations:purge-unverified';

    /** @var string */
    protected $description = '最後に確認メールを送ってから7日たっても、確認が済まない登録（社員・会社）を消す';

    public function handle(): int
    {
        $limit = CarbonImmutable::now()->subDays(self::DAYS);

        [$members, $failedMembers] = $this->purgeEach($this->applicants($limit)->pluck('id'), fn (string $id): int => $this->purgeApplicant($id, $limit));
        [$companies, $failedCompanies] = $this->purgeEach($this->companies($limit)->pluck('id'), fn (string $id): int => $this->purgeCompany($id, $limit));

        $this->info("未確認の登録を消しました：社員 {$members} 人、会社 {$companies} 社");

        return $failedMembers + $failedCompanies === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * 1件ずつ消す。1件が消せなくても、ほかは消す
     *
     * @param  Collection<int, string>  $ids
     * @param  Closure(string): int  $purge  消した数を返す
     * @return array{int, int} 消した数と、失敗した数
     */
    private function purgeEach(Collection $ids, Closure $purge): array
    {
        $deleted = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $deleted += DB::transaction(fn (): int => $purge($id));
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return [$deleted, $failed];
    }

    /**
     * 会社コードで参加を申し込んだまま、確認していない人。
     * 使っている人がアドレスを変えて未確認になっていることもあるので、承認待ち（pending）の人だけにする
     *
     * @return Builder<User>
     */
    private function applicants(CarbonImmutable $limit): Builder
    {
        return User::query()
            ->where('status', UserStatus::Pending)
            ->where('is_developer', false)
            ->whereNull('email_verified_at')
            ->where('updated_at', '<', $limit);
    }

    /** @return Builder<Company> */
    private function companies(CarbonImmutable $limit): Builder
    {
        return Company::query()
            ->where('status', CompanyStatus::Pending)
            ->where('created_at', '<', $limit)
            // 確認が済んだ人か、最近確認メールを送った人がいたら、残す
            ->whereDoesntHave('users', fn ($query) => $query->where(
                fn ($query) => $query->whereNotNull('email_verified_at')->orWhere('updated_at', '>=', $limit)
            ));
    }

    private function purgeApplicant(string $id, CarbonImmutable $limit): int
    {
        // 探してからここまでの間に、確認が済んだ人やメールを送り直した人を消さないように、消すときにも同じ条件をつける。
        // 全員をまとめて1回で消さないのは、MySQL が関係のない社員の行までロックして、管理者の操作とぶつかるため
        return $this->applicants($limit)->whereKey($id)->delete();
    }

    private function purgeCompany(string $id, CarbonImmutable $limit): int
    {
        // 探してからここまでの間に、確認や承認が済んだり、メールを送り直したりしているかもしれないので、ロックして確かめ直す
        $company = Company::query()->lockForUpdate()->find($id);
        $users = User::query()->where('company_id', $id)->lockForUpdate()->get();

        $mustKeep = $users->contains(fn (User $user): bool => $user->hasVerifiedEmail() || $user->updated_at >= $limit);
        if ($company?->status !== CompanyStatus::Pending || $mustKeep) {
            return 0;
        }

        // 会社を先に消そうとすると「まだ社員や設定がある」と DB に止められるので、会社は最後にする
        $company->setting()->delete();
        User::query()->whereKey($users->modelKeys())->delete();
        $company->delete();

        return 1;
    }
}
