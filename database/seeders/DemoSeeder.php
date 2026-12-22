<?php

namespace Database\Seeders;

use App\Enums\ApplyMethod;
use App\Enums\CaseStatus;
use App\Enums\Counterpart;
use App\Enums\GuaranteeBase;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Enums\TodoSource;
use App\Enums\WishSource;
use App\Models\Company;
use App\Models\CustomerCase;
use App\Models\ManagementCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * 手元で触るためのデモデータ（テーブル設計の10章）。手元（local）とテスト（testing）でだけ入れる。
 * パスワードは全員同じ（下の PASSWORD）。
 * 停止中・報告済みなど、いろいろな状態の人は DemoUserSeeder が足す。
 * 全部の会社が見える開発者は、外に出たときの被害が大きいので入れない。要るときは user:make-developer（Task 9）で作る。
 *
 * シーダーはログインしていない状態で動くので、BelongsToCompany が「ログイン中の人の会社」を入れられない。
 * 会社のデータは会社のリレーションから作るか、案件を親にして作る
 */
class DemoSeeder extends Seeder
{
    // デモの人のログインに使うパスワード（大文字）
    public const PASSWORD = 'PASSWORD';

    /**
     * A不動産の案件。ステータスごとに2件で、1件目は佐藤さん、2件目は鈴木さんが主担当。
     * 田中さんは審査中で、期限切れのやることと「連絡あり」がつく
     */
    private const CASES = [
        ['中村さん', CaseStatus::Hearing], ['小林さん', CaseStatus::Hearing],
        ['加藤さん', CaseStatus::Proposal], ['吉田さん', CaseStatus::Proposal],
        ['山田さん', CaseStatus::Viewing], ['佐々木さん', CaseStatus::Viewing],
        ['松本さん', CaseStatus::Applying], ['井上さん', CaseStatus::Applying],
        ['田中さん', CaseStatus::Screening], ['木村さん', CaseStatus::Screening],
        ['林さん', CaseStatus::Contract], ['清水さん', CaseStatus::Contract],
        ['山口さん', CaseStatus::MovedIn], ['森さん', CaseStatus::MovedIn],
    ];

    // そのステータスのときに自動でできている、やることの種類（config/status_todos.php のキー）
    private const AUTO_TODO_KEYS = [
        'hearing' => 'hearing',
        'proposal' => 'proposal',
        'viewing' => 'viewing_followup',
        'applying' => 'form_submitted',
        'screening' => 'screening',
        'contract' => 'contract',
        'moved_in' => 'moved_in',
    ];

    // デモデータを入れてよい環境。「本番以外」ではなく、入れてよい所だけを書く（新しい環境が増えても入らない側に倒れる）
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    public function run(): void
    {
        // DatabaseSeeder からでも --class=DemoSeeder で直接呼ばれても止まるように、ここで確かめる
        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            $this->command->warn('この環境（'.app()->environment().'）ではデモデータを入れません。');

            return;
        }

        $a = $this->createCompanyA();
        $this->createCompanyB();
        $this->createCompanyC();

        $managementCompanies = $this->seedMasterData($a);
        $this->seedProperties($a, $managementCompanies);
        $this->seedCases(
            $a,
            User::query()->where('email', 'sato@a.test')->sole(),
            User::query()->where('email', 'suzuki@a.test')->sole(),
        );

        $this->call(DemoUserSeeder::class);
    }

    private function createCompanyA(): Company
    {
        $a = Company::factory()->create([
            'name' => 'A不動産',
            'license_number' => '大阪府知事(1)第12345号',
            'join_code' => 'K7P2-QX9M',
        ]);

        User::factory()->admin()->create(['company_id' => $a->id, 'name' => '渡辺', 'email' => 'watanabe@a.test', 'password' => self::PASSWORD]);
        User::factory()->active()->create([
            'company_id' => $a->id, 'name' => '佐藤', 'email' => 'sato@a.test', 'password' => self::PASSWORD, 'takken_number' => '大阪 第012345号',
        ]);
        User::factory()->active()->create(['company_id' => $a->id, 'name' => '鈴木', 'email' => 'suzuki@a.test', 'password' => self::PASSWORD]);
        User::factory()->pending()->create(['company_id' => $a->id, 'name' => '山本', 'email' => 'yamamoto@a.test', 'password' => self::PASSWORD]);

        return $a;
    }

    // ほかの会社のデータが見えないことを確かめる用
    private function createCompanyB(): void
    {
        $b = Company::factory()->create(['name' => 'B不動産']);
        $takahashi = User::factory()->admin()->create(['company_id' => $b->id, 'name' => '高橋', 'email' => 'takahashi@b.test', 'password' => self::PASSWORD]);

        $case = $b->customerCases()->create([
            'nickname' => 'B社のお客さん', 'status' => CaseStatus::Hearing, 'last_action_at' => now(),
        ]);
        $case->assignees()->attach($takahashi->id, ['is_primary' => true]);
    }

    // 承認待ちの画面を確かめる用。管理者は active だが、会社が承認待ちなのでアプリには入れない
    private function createCompanyC(): void
    {
        $c = Company::factory()->pending()->create(['name' => 'C不動産']);
        User::factory()->admin()->create(['company_id' => $c->id, 'name' => '伊藤', 'email' => 'ito@c.test', 'password' => self::PASSWORD]);
    }

    /**
     * 保証会社・固定費用・管理会社
     *
     * @return array<string, ManagementCompany> 受け付け方（email・fax・web）ごとの管理会社
     */
    private function seedMasterData(Company $a): array
    {
        $a->guaranteeCompanies()->create([
            'name' => '〇〇保証', 'initial_rate' => '50.00', 'base' => GuaranteeBase::RentAndCommonFee,
            'min_amount' => 20000, 'is_default' => true,
        ]);
        $a->guaranteeCompanies()->create([
            'name' => '△△保証', 'base' => GuaranteeBase::Rent, 'fixed_amount' => 30000,
        ]);

        $a->fixedFees()->create(['code' => 'fire_insurance', 'name' => '火災保険', 'amount' => 20000, 'default_on' => true, 'sort_order' => 1]);
        $a->fixedFees()->create(['code' => 'key_change', 'name' => '鍵交換', 'amount' => 16500, 'default_on' => true, 'sort_order' => 2]);
        // 消毒は最初はチェックしない
        $a->fixedFees()->create(['code' => 'disinfection', 'name' => '消毒', 'amount' => 11000, 'default_on' => false, 'sort_order' => 3]);

        return [
            'email' => $a->managementCompanies()->create([
                'name' => '〇〇管理', 'apply_method' => ApplyMethod::Email, 'email' => 'apply@maru-kanri.test', 'phone' => '06-0000-1111',
            ]),
            'fax' => $a->managementCompanies()->create([
                'name' => '△△管理', 'apply_method' => ApplyMethod::Fax, 'fax' => '06-0000-2222', 'phone' => '06-0000-2221',
            ]),
            'web' => $a->managementCompanies()->create([
                'name' => '□□管理', 'apply_method' => ApplyMethod::Web, 'apply_url' => 'https://example.com/apply', 'phone' => '06-0000-3333',
            ]),
        ];
    }

    /** @param array<string, ManagementCompany> $mc */
    private function seedProperties(Company $a, array $mc): void
    {
        $rows = [
            ['〇〇マンション', '302', 'email', '1LDK', 80000, 5000, 80000, 80000],
            ['〇〇マンション', '105', 'email', '1K', 62000, 4000, 62000, 0],
            ['△△ハイツ', '201', 'fax', '2DK', 70000, 3000, 70000, 70000],
            ['△△ハイツ', '303', 'fax', '1DK', 58000, 3000, 0, 58000],
            ['□□レジデンス', '801', 'web', '2LDK', 120000, 10000, 120000, 120000],
            ['□□レジデンス', '502', 'web', '1LDK', 95000, 8000, 95000, 0],
        ];

        foreach ($rows as [$name, $room, $method, $layout, $rent, $commonFee, $deposit, $keyMoney]) {
            $a->properties()->create([
                'management_company_id' => $mc[$method]->id,
                'name' => $name, 'room_number' => $room, 'address' => '大阪市北区梅田1-1-1', 'layout' => $layout,
                'rent' => $rent, 'common_fee' => $commonFee, 'deposit' => $deposit, 'key_money' => $keyMoney,
            ]);
        }
    }

    private function seedCases(Company $a, User $sato, User $suzuki): void
    {
        $today = CarbonImmutable::today();

        foreach (self::CASES as $i => [$nickname, $status]) {
            $isTanaka = $nickname === '田中さん';
            // 最後に対応した日。田中さんは5日前（審査のやることの期限が切れるように）、ほかは0〜3日前
            $lastActionDate = $today->subDays($isTanaka ? 5 : $i % 4);
            $primary = $i % 2 === 0 ? $sato : $suzuki;

            $case = $a->customerCases()->create([
                'nickname' => $nickname,
                'status' => $status,
                'viewing_date' => $status === CaseStatus::Viewing ? $today->subDay() : null,
                'has_new_contact' => $isTanaka,
                'last_action_at' => $lastActionDate->setTime(10, 0),
            ]);
            $case->assignees()->attach($primary->id, ['is_primary' => true]);
            $case->wishes()->create([
                'budget' => 80000, 'area' => '大阪市北区', 'layout' => '1LDK', 'source' => WishSource::Manual, 'created_by' => $primary->id,
            ]);
            $this->addAutoTodos($case, self::AUTO_TODO_KEYS[$status->value], $lastActionDate);

            if ($isTanaka) {
                $case->messages()->create([
                    'channel' => MessageChannel::Line, 'direction' => MessageDirection::In, 'counterpart' => Counterpart::Customer,
                    'body' => '審査の結果はまだわかりませんか？', 'occurred_at' => now()->subHour(),
                ]);
            }
        }
    }

    /**
     * config/status_todos.php の決まりで、自動のやることを作る。
     * 本物の処理（CreateAutoTodos）は Task 12 で作る。ここはデモデータ用に、同じ決まりで日付を出すだけ
     */
    private function addAutoTodos(CustomerCase $case, string $key, CarbonImmutable $from): void
    {
        /** @var array{auto_key: string, titles: list<string>, days: int, unit: string, from: string} $rule */
        $rule = config("status_todos.{$key}");
        $base = $rule['from'] === 'viewing_date' ? ($case->viewing_date ?? $from) : $from;
        $due = $rule['unit'] === 'months' ? $base->addMonthsNoOverflow($rule['days']) : $base->addDays($rule['days']);

        foreach ($rule['titles'] as $title) {
            $case->todos()->create([
                'title' => $title, 'due_date' => $due, 'source' => TodoSource::Auto, 'auto_key' => $rule['auto_key'],
            ]);
        }
    }
}
