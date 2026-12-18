<?php

namespace App\Enums;

// 案件（お客さん）のステータス。上から順に進む
enum CaseStatus: string
{
    case Hearing = 'hearing';
    case Proposal = 'proposal';
    case Viewing = 'viewing';
    case Applying = 'applying';
    case Screening = 'screening';
    case Contract = 'contract';
    case MovedIn = 'moved_in';

    // 画面に出す表示名
    public function label(): string
    {
        return match ($this) {
            self::Hearing => '条件ヒアリング',
            self::Proposal => '物件提案',
            self::Viewing => '内見',
            self::Applying => '申込み',
            self::Screening => '審査',
            self::Contract => '契約',
            self::MovedIn => '入居済み',
        };
    }

    /**
     * 担当者が手で選べるステータス。
     * 申込み・審査・契約は、申込みの操作に合わせてアプリが自動で変えるので入れない
     *
     * @return list<self>
     */
    public static function manualTargets(): array
    {
        return [self::Hearing, self::Proposal, self::Viewing, self::MovedIn];
    }

    // 申込み・審査・契約の、話が進んでいる段階か
    public function isActiveStage(): bool
    {
        return in_array($this, [self::Applying, self::Screening, self::Contract], true);
    }
}
