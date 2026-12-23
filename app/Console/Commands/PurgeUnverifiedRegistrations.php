<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 登録から7日たっても、メールアドレスの確認が済まない登録を消す（毎日1回。routes/console.php）。
 *
 * 残しておくと、他人のアドレスで登録されたとき、本当の持ち主が「すでに使われています」で登録できず、
 * 会社や社員の承認待ちの一覧にも、だれも操作できない行が残り続けるため。
 * 消すのは、一度も承認されていない人と会社だけ。確認の前はアプリを使えないので、案件などのデータは持っていない。
 *
 * 操作ログ（audit_logs）には書かない。会社を指す記録を残すと、その会社を消せなくなるため。件数だけを出す
 */
class PurgeUnverifiedRegistrations extends Command
{
    private const DAYS = 7;

    /** @var string */
    protected $signature = 'registrations:purge-unverified';

    /** @var string */
    protected $description = 'メールアドレスの確認が済まないまま7日たった登録（社員・会社）を消す';

    public function handle(): int
    {
        $limit = CarbonImmutable::now()->subDays(self::DAYS);

        $members = $this->purgeApplicants($limit);
        [$companies, $failures] = $this->purgeCompanies($limit);

        $this->info("未確認の登録を消しました：社員 {$members} 人、会社 {$companies} 社");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    // 会社コードで参加を申し込んだまま、確認していない人。
    // 使っている人がアドレスを変えて未確認になっていることもあるので、承認待ち（pending）の人だけにする
    private function purgeApplicants(CarbonImmutable $limit): int
    {
        // 条件をつけた1回の DELETE にする。先に探してから消すと、その間に確認が済んだ人まで消してしまうため
        return User::query()
            ->where('status', UserStatus::Pending)
            ->where('is_developer', false)
            ->whereNull('email_verified_at')
            ->where('created_at', '<', $limit)
            ->delete();
    }

    /** @return array{int, int} 消した会社の数と、消せなかった会社の数 */
    private function purgeCompanies(CarbonImmutable $limit): array
    {
        $ids = Company::query()
            ->where('status', CompanyStatus::Pending)
            ->where('created_at', '<', $limit)
            ->whereDoesntHave('users', fn ($query) => $query->whereNotNull('email_verified_at'))
            ->pluck('id');
        $deleted = 0;
        $failures = 0;

        foreach ($ids as $id) {
            // 1社が消せなくても、ほかの会社は消す
            try {
                $deleted += DB::transaction(fn (): int => $this->purgeCompany($id));
            } catch (Throwable $e) {
                report($e);
                $failures++;
            }
        }

        return [$deleted, $failures];
    }

    private function purgeCompany(string $id): int
    {
        // 探してからここまでの間に、確認や承認が済んでいるかもしれないので、ロックして確かめ直す
        $company = Company::query()->lockForUpdate()->find($id);
        $users = User::query()->where('company_id', $id)->lockForUpdate()->get();

        if ($company?->status !== CompanyStatus::Pending || $users->contains(fn (User $user): bool => $user->hasVerifiedEmail())) {
            return 0;
        }

        // 会社を先に消そうとすると「まだ社員や設定がある」と DB に止められるので、会社は最後にする
        $company->setting()->delete();
        User::query()->whereKey($users->modelKeys())->delete();
        $company->delete();

        return 1;
    }
}
