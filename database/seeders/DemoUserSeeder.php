<?php

namespace Database\Seeders;

use App\Enums\CompanyStatus;
use App\Enums\UserStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Seeder;

/**
 * 画面を手で確かめるための、いろいろな状態の人（停止中・報告済み・メール未確認・開発者など）を足す。
 * ふつうは DemoSeeder から呼ばれる。もう DemoSeeder を流した DB には、これだけを流せばよい：
 *   sail artisan db:seed --class=DemoUserSeeder
 *
 * もういる会社や人は飛ばすので、何回流してもよい（画面で変えた状態も、もとに戻さない）
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(DemoSeeder::ALLOWED_ENVIRONMENTS)) {
            $this->command->warn('この環境（'.app()->environment().'）ではデモの人を入れません。');

            return;
        }

        $this->addToCompanyA();
        $this->addSuspendedCompanyD();
        $this->addUnverifiedCompanyE();
        $this->addDeveloper();
    }

    private function addToCompanyA(): void
    {
        // A不動産と渡辺さんは DemoSeeder が作る
        $watanabe = User::query()->where('email', 'watanabe@a.test')->sole();
        $a = Company::query()->whereKey($watanabe->company_id)->sole();

        // 2人目の管理者。管理者どうしの停止・権限の変更を確かめる用
        $this->addUser($a, '斎藤', 'saito@a.test', User::factory()->admin());
        $this->addUser($a, '池田', 'ikeda@a.test', User::factory()->suspended());
        // 参加を申し込んだが、確認メールのリンクをまだ押していない人
        $this->addUser($a, '橋本', 'hashimoto@a.test', User::factory()->pending()->unverified());
        // 却下にする画面はまだない。この状態の人が、ちゃんと止まることを確かめる用
        $this->addUser($a, '前田', 'maeda@a.test', User::factory()->pending()->state(['status' => UserStatus::Rejected]));

        $ishikawa = $this->addUser($a, '石川', 'ishikawa@a.test', User::factory()->pending()->state([
            'status' => UserStatus::Reported, 'reported_at' => now(), 'reported_by' => $watanabe->id,
        ]));
        // 報告された人は、止めたメールアドレスにも入る（開発者の画面で解除できる）
        if ($ishikawa->wasRecentlyCreated) {
            BlockedEmail::query()->firstOrCreate(
                ['email' => $ishikawa->email],
                ['reported_company_id' => $a->id, 'reported_by' => $watanabe->id],
            );
        }
    }

    // 停止中の会社。本人は active でも、会社が止まっているのでアプリには入れない
    private function addSuspendedCompanyD(): void
    {
        $d = $this->addCompany('D不動産', Company::factory()->state(['status' => CompanyStatus::Suspended]));
        $this->addUser($d, '藤田', 'fujita@d.test', User::factory()->admin());
        $this->addUser($d, '阿部', 'abe@d.test', User::factory()->active());
    }

    // 登録したばかりで、管理者のメール認証がまだの会社。開発者が承認できないことを確かめる用
    private function addUnverifiedCompanyE(): void
    {
        $e = $this->addCompany('E不動産', Company::factory()->pending());
        $this->addUser($e, '岡田', 'okada@e.test', User::factory()->admin()->unverified());
    }

    // 開発者。全部の会社が見えるので、手元（local）とテスト（testing）だけに入れる（run() のはじめで止めている）。
    // 本番の開発者は、必ず user:make-developer で作る
    private function addDeveloper(): void
    {
        $this->addUser(null, '中野', 'nakano@dev.test', User::factory()->developer());
    }

    private function addCompany(string $name, CompanyFactory $factory): Company
    {
        return Company::query()->where('name', $name)->first()
            ?? $factory->create(['name' => $name]);
    }

    // 開発者は会社に入らないので、$company は null
    private function addUser(?Company $company, string $name, string $email, UserFactory $factory): User
    {
        return User::query()->where('email', $email)->first()
            ?? $factory->create([
                'company_id' => $company?->id, 'name' => $name, 'email' => $email, 'password' => DemoSeeder::PASSWORD,
            ]);
    }
}
