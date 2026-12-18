<?php

namespace Tests\Unit;

use App\Enums\ApplicationStatus;
use App\Enums\ApplyMethod;
use App\Enums\CaseStatus;
use App\Enums\CompanyStatus;
use App\Enums\Counterpart;
use App\Enums\DisclosureStatus;
use App\Enums\EstimateType;
use App\Enums\GuaranteeBase;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Enums\ProrationMethod;
use App\Enums\Rounding;
use App\Enums\TodoKey;
use App\Enums\TodoSource;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\WishSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EnumTest extends TestCase
{
    /**
     * 設計書（docs/table-design.md の 9章）の、値と表示名の一覧
     *
     * @return array<string, array{class-string<\BackedEnum>, array<string, string>}>
     */
    public static function labelProvider(): array
    {
        return [
            'CompanyStatus' => [CompanyStatus::class, ['pending' => '承認待ち', 'active' => '利用中', 'suspended' => '停止']],
            'UserRole' => [UserRole::class, ['admin' => '管理者', 'sales' => '営業']],
            'UserStatus' => [UserStatus::class, ['pending' => '承認待ち', 'active' => '利用中', 'rejected' => '却下', 'reported' => '報告済み', 'suspended' => '停止']],
            'CaseStatus' => [CaseStatus::class, ['hearing' => '条件ヒアリング', 'proposal' => '物件提案', 'viewing' => '内見', 'applying' => '申込み', 'screening' => '審査', 'contract' => '契約', 'moved_in' => '入居済み']],
            'WishSource' => [WishSource::class, ['manual' => '担当者が入力', 'form' => 'お客さんのフォーム']],
            'TodoSource' => [TodoSource::class, ['manual' => '手で追加', 'auto' => '自動', 'form' => '申込みフォーム', 'ai' => 'AI の候補']],
            'TodoKey' => [TodoKey::class, [
                'hearing' => '希望条件を聞く',
                'proposal' => '物件を提案して初期費用の概算を送る',
                'viewing_schedule' => '内見の日程を決める',
                'viewing_followup' => '内見の感想を聞く',
                'apply_form' => '申込みフォームの URL を送る',
                'form_submitted' => '申込み内容を確認して管理会社に送る',
                'screening' => '審査結果を確認する',
                'contract' => '初期費用の確定と重要事項説明の日程',
                'rejected' => '別の物件を提案する',
                'moved_in' => '入居後の様子を聞く',
            ]],
            'MessageChannel' => [MessageChannel::class, ['line' => 'LINE', 'phone' => '電話', 'email' => 'メール', 'form' => '申込みフォーム', 'memo' => 'メモ', 'app' => 'アプリ']],
            'MessageDirection' => [MessageDirection::class, ['in' => '受信', 'out' => '送信', 'note' => 'メモ']],
            'Counterpart' => [Counterpart::class, ['customer' => 'お客さん', 'management_company' => '管理会社', 'landlord' => '大家さん']],
            'ApplyMethod' => [ApplyMethod::class, ['web' => 'Web', 'email' => 'メール', 'fax' => 'FAX']],
            'ApplicationStatus' => [ApplicationStatus::class, ['preparing' => '準備中', 'awaiting_form' => '入力待ち', 'form_submitted' => '入力済み', 'sent' => '送付済み', 'approved' => '審査OK', 'rejected' => '審査NG', 'canceled' => '取り消し']],
            'ProrationMethod' => [ProrationMethod::class, ['days_in_month' => 'その月の日数', 'fixed_30' => '30日']],
            'Rounding' => [Rounding::class, ['floor' => '切り捨て', 'round' => '四捨五入', 'ceil' => '切り上げ']],
            'GuaranteeBase' => [GuaranteeBase::class, ['rent' => '家賃', 'rent_and_common_fee' => '家賃＋共益費']],
            'EstimateType' => [EstimateType::class, ['estimate' => '概算', 'final' => '確定']],
            'DisclosureStatus' => [DisclosureStatus::class, ['draft' => '下書き', 'final' => '確定']],
        ];
    }

    /**
     * 値の一覧（順番も）と表示名が、設計書と同じになっている
     *
     * @param  class-string<\BackedEnum>  $enum
     * @param  array<string, string>  $expected  値 => 表示名
     */
    #[DataProvider('labelProvider')]
    public function test_values_and_labels_match_the_design(string $enum, array $expected): void
    {
        $actual = [];
        foreach ($enum::cases() as $case) {
            $this->assertTrue(method_exists($case, 'label'), $enum.' に label() がない');
            $actual[$case->value] = $case->label();
        }

        $this->assertSame($expected, $actual);
    }

    // 手で選べるステータスに、アプリが自動で変える3つ（申込み・審査・契約）が入っていない
    public function test_manual_targets_exclude_automatic_stages(): void
    {
        $this->assertSame(
            [CaseStatus::Hearing, CaseStatus::Proposal, CaseStatus::Viewing, CaseStatus::MovedIn],
            CaseStatus::manualTargets(),
        );
    }

    // 申込み・審査・契約のときだけ「進行中の段階」になる
    public function test_is_active_stage(): void
    {
        $active = array_filter(CaseStatus::cases(), fn (CaseStatus $s) => $s->isActiveStage());

        $this->assertSame(
            [CaseStatus::Applying, CaseStatus::Screening, CaseStatus::Contract],
            array_values($active),
        );
    }

    // フォームの URL を出せるのと、取り消せるのは、準備中・入力待ち・入力済みのときだけ
    public function test_application_status_link_and_cancel(): void
    {
        $expected = [ApplicationStatus::Preparing, ApplicationStatus::AwaitingForm, ApplicationStatus::FormSubmitted];

        $canIssue = array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $s) => $s->canIssueLink());
        $canCancel = array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $s) => $s->canCancel());

        $this->assertSame($expected, array_values($canIssue));
        $this->assertSame($expected, array_values($canCancel));
    }

    /**
     * 端数の処理。マイナス（値引き）は、切り捨て＝小さいほう、四捨五入＝0 から遠いほう、切り上げ＝大きいほう
     *
     * @return array<string, array{Rounding, string|int, int}>
     */
    public static function roundingProvider(): array
    {
        return [
            '切り捨て 42666.5' => [Rounding::Floor, '42666.5', 42666],
            '四捨五入 42666.5' => [Rounding::Round, '42666.5', 42667],
            '切り上げ 42666.5' => [Rounding::Ceil, '42666.5', 42667],
            '四捨五入 42666.4' => [Rounding::Round, '42666.4', 42666],
            '切り上げ 42666.01' => [Rounding::Ceil, '42666.01', 42667],
            '切り捨て -10.5' => [Rounding::Floor, '-10.5', -11],
            '四捨五入 -10.5' => [Rounding::Round, '-10.5', -11],
            '切り上げ -10.5' => [Rounding::Ceil, '-10.5', -10],
            '四捨五入 -10.4' => [Rounding::Round, '-10.4', -10],
            '整数はそのまま' => [Rounding::Floor, 42666, 42666],
            '小数なしの文字' => [Rounding::Ceil, '80000', 80000],
            '0 は 0 のまま' => [Rounding::Round, '0', 0],
            // 小数が21桁以上でも端数を見落とさない
            '切り上げ 小数21桁目だけ端数' => [Rounding::Ceil, '1.000000000000000000001', 2],
            '切り捨て 小数25桁目だけ端数のマイナス' => [Rounding::Floor, '-0.0000000000000000000000001', -1],
            '0 が21桁並ぶだけなら端数なし' => [Rounding::Floor, '5.000000000000000000000', 5],
        ];
    }

    /**
     * 金額として受けつけない形（bcmath が読めない形と、int に入らない大きさ）
     *
     * @return array<string, array{string}>
     */
    public static function invalidAmountProvider(): array
    {
        return [
            '指数の形' => ['1e3'],
            '前に空白' => [' 100'],
            '後ろに空白' => ['100 '],
            '整数部がない' => ['.5'],
            'float から来た指数' => ['1.0E+20'],
            '数字でない' => ['abc'],
            '末尾に改行' => ["100\n"],
            'int の上限を超える' => ['9223372036854775808'],
            'int の下限を下回る' => ['-9223372036854775809.5'],
        ];
    }

    #[DataProvider('invalidAmountProvider')]
    public function test_rounding_apply_rejects_invalid_amount(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Rounding::Floor->apply($value);
    }

    #[DataProvider('roundingProvider')]
    public function test_rounding_apply(Rounding $rounding, string|int $value, int $expected): void
    {
        $this->assertSame($expected, $rounding->apply($value));
    }
}
