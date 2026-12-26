<?php

namespace App\Actions\Cases;

use App\Enums\Counterpart;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Models\CustomerCase;
use App\Models\Message;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * 連絡の記録をつける。「連絡あり」の印（has_new_contact）も、同じトランザクションで変える
 * （別々に変えると、2人が同時に押したときに、記録と印がずれる）
 */
final class RecordMessage
{
    // 「連絡あり」：お客さんから LINE が来た。印をつける
    public function contact(CustomerCase $case, User $by, ?string $body): Message
    {
        return $this->record($case, $by, [
            'channel' => MessageChannel::Line, 'direction' => MessageDirection::In, 'counterpart' => Counterpart::Customer,
            'body' => $body ?? '連絡あり',
        ], hasNewContact: true)[0];
    }

    /**
     * 「返信した」：お客さんに LINE を返した。印を外す
     *
     * @return array{Message, bool} つけた記録と、印を外したか（はじめから印がなければ false）
     */
    public function reply(CustomerCase $case, User $by): array
    {
        return $this->record($case, $by, [
            'channel' => MessageChannel::Line, 'direction' => MessageDirection::Out, 'counterpart' => Counterpart::Customer,
            'body' => '返信した',
        ], hasNewContact: false);
    }

    /**
     * メモ：印は変えない
     *
     * @param  array{channel: string, direction: string, counterpart: string, occurred_at: string, body: string}  $data
     */
    public function memo(CustomerCase $case, User $by, array $data): Message
    {
        return $this->record($case, $by, $data)[0];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  bool|null  $hasNewContact  印をどうするか。null なら変えない
     * @return array{Message, bool} つけた記録と、印を変えたか
     */
    private function record(CustomerCase $case, User $by, array $data, ?bool $hasNewContact = null): array
    {
        return DB::transaction(function () use ($case, $by, $data, $hasNewContact): array {
            $locked = CustomerCase::query()->lockForUpdate()->findOrFail($case->id);

            // メモの日時は分まで。同じ分の中で並びが逆にならないように、「連絡あり」なども秒を切り捨てる
            $message = $locked->messages()->create(['occurred_at' => now()->startOfMinute(), ...$data, 'created_by' => $by->id]);

            $locked->has_new_contact = $hasNewContact ?? $locked->has_new_contact;
            $isMarkChanged = $locked->isDirty('has_new_contact');
            $locked->touchLastAction(); // 印の変更も、ここでいっしょに保存する
            Audit::record('case.updated', $locked, $by);

            return [$message, $isMarkChanged];
        });
    }
}
