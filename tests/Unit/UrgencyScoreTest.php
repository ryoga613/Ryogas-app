<?php

namespace Tests\Unit;

use App\Enums\CaseStatus;
use App\Enums\UserStatus;
use App\Models\CustomerCase;
use App\Support\UrgencyScore;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// 急ぎ順の点数と印（docs/detailed-design.md の6章）。DB は使わない
class UrgencyScoreTest extends TestCase
{
    // どのテストも「今は 2026-12-14 の 10:00」で計算する
    private function now(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-14 10:00:00');
    }

    /** @param  list<string>  $reasons */
    private function assertUrgency(int $score, array $reasons, CustomerCase $case, ?CarbonImmutable $now = null): void
    {
        $now ??= $this->now();

        $this->assertSame($score, UrgencyScore::for($case, $now));
        $this->assertSame($reasons, UrgencyScore::reasons($case, $now));
    }

    // 急ぐ理由が何もなければ0点
    public function test_calm_case_scores_zero(): void
    {
        $this->assertUrgency(0, [], $this->fakeCase($this->now(), dueDates: [null, '2026-12-16']));
    }

    /** @return array<string, array{string, int, list<string>}> */
    public static function dueDateProvider(): array
    {
        return [
            '昨日' => ['2026-12-13', 50, ['overdue']],
            '今日' => ['2026-12-14', 30, ['due_today']],
            '明日（点数だけで、印はない）' => ['2026-12-15', 10, []],
            'あさって' => ['2026-12-16', 0, []],
        ];
    }

    /** @param  list<string>  $reasons */
    #[DataProvider('dueDateProvider')]
    public function test_scores_by_due_date(string $dueDate, int $score, array $reasons): void
    {
        $this->assertUrgency($score, $reasons, $this->fakeCase($this->now(), dueDates: [$dueDate]));
    }

    // 同じ条件のやることが2つあっても、点数は1回だけ足す
    public function test_same_condition_counts_once(): void
    {
        $this->assertUrgency(50, ['overdue'], $this->fakeCase($this->now(), dueDates: ['2026-12-10', '2026-12-13']));
    }

    /** @return array<string, array{CaseStatus, int}> */
    public static function statusProvider(): array
    {
        return [
            '条件ヒアリング' => [CaseStatus::Hearing, 0],
            '物件提案' => [CaseStatus::Proposal, 0],
            '内見' => [CaseStatus::Viewing, 0],
            '申込み' => [CaseStatus::Applying, 20],
            '審査' => [CaseStatus::Screening, 20],
            '契約' => [CaseStatus::Contract, 20],
            '入居済み' => [CaseStatus::MovedIn, 0],
        ];
    }

    #[DataProvider('statusProvider')]
    public function test_scores_by_status(CaseStatus $status, int $score): void
    {
        $this->assertUrgency($score, [], $this->fakeCase($this->now(), $status));
    }

    // 設計書の例：期限切れ50＋連絡あり40＋審査20
    public function test_adds_up_overdue_new_contact_and_screening(): void
    {
        $case = $this->fakeCase($this->now(), CaseStatus::Screening, hasNewContact: true, dueDates: ['2026-12-13']);

        $this->assertUrgency(110, ['overdue', 'new_contact'], $case);
    }

    // 6つの条件が全部そろったとき
    public function test_adds_up_every_condition(): void
    {
        $case = $this->fakeCase(
            $this->now()->subDays(5),
            CaseStatus::Contract,
            hasNewContact: true,
            dueDates: ['2026-12-15', '2026-12-13', '2026-12-14'],
            assignees: [],
        );

        $this->assertUrgency(160, ['overdue', 'new_contact', 'due_today', 'stale', 'no_assignee'], $case);
    }

    // 夜の11時半でも、今日が期限なら「今日」。「期限切れ」になるのは、日付が変わってから
    public function test_today_lasts_until_midnight(): void
    {
        $now = CarbonImmutable::parse('2026-12-14 23:30:00');
        $case = $this->fakeCase($now, dueDates: ['2026-12-14']);

        $this->assertUrgency(30, ['due_today'], $case, $now);
        $this->assertUrgency(50, ['overdue'], $case, CarbonImmutable::parse('2026-12-15 00:00:00'));
    }

    // ちょうど72時間で「3日動きなし」。1分足りなければ、まだつかない
    public function test_becomes_stale_at_exactly_72_hours(): void
    {
        $this->assertUrgency(10, ['stale'], $this->fakeCase($this->now()->subHours(72)));
        $this->assertUrgency(0, [], $this->fakeCase($this->now()->subHours(72)->addMinute()));
    }

    // 入居済みは、動きがないのがふつうなので、「動きなし」にしない
    public function test_moved_in_case_never_becomes_stale(): void
    {
        $this->assertUrgency(0, [], $this->fakeCase($this->now()->subDays(100), CaseStatus::MovedIn));
    }

    // 今使える担当者が1人もいなければ、印だけつける（点数は変えない）
    public function test_marks_case_without_active_assignee(): void
    {
        $this->assertUrgency(0, ['no_assignee'], $this->fakeCase($this->now(), assignees: []));
        $this->assertUrgency(0, ['no_assignee'], $this->fakeCase($this->now(), assignees: [UserStatus::Suspended]));
        $this->assertUrgency(0, [], $this->fakeCase($this->now(), assignees: [UserStatus::Suspended, UserStatus::Active]));
    }

    // 動きのない日数は、24時間ごとに1日（端数は切り捨て）
    public function test_counts_idle_days(): void
    {
        $this->assertSame(0, UrgencyScore::idleDays($this->fakeCase($this->now()), $this->now()));
        $this->assertSame(3, UrgencyScore::idleDays($this->fakeCase($this->now()->subHours(72)), $this->now()));
        $this->assertSame(4, UrgencyScore::idleDays($this->fakeCase($this->now()->subHours(119)), $this->now()));
    }
}
