<?php

namespace Tests\Feature\Cases;

use App\Enums\Counterpart;
use App\Enums\MessageChannel;
use App\Enums\MessageDirection;
use App\Models\CustomerCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 連絡の記録を、つける・直す・消す・元に戻す。営業の佐藤が、担当している田中さんの案件を動かす形で確かめる。
 * 「今」は 2027-12-10 15:00:30
 */
class MessageTest extends TestCase
{
    use RefreshDatabase;

    private const array MEMO = [
        'kind' => 'memo', 'counterpart' => 'management_company', 'direction' => 'in', 'channel' => 'phone',
        'occurred_at' => '2027-12-09T18:20', 'body' => '明日回答',
    ];

    private User $sales;

    private CustomerCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 15:00:30');
        $this->sales = User::factory()->active()->create(['name' => '佐藤']);
        $this->case = CustomerCase::factory()->assignedTo($this->sales)
            ->create(['nickname' => '田中さん', 'has_new_contact' => false, 'last_action_at' => '2027-12-01 10:00']);
    }

    // ---- だれがさわってよいか ----

    /** @param  array<string, mixed>  $input */
    #[DataProvider('operations')]
    public function test_only_people_in_charge_can_touch_messages(string $method, string $path, array $input): void
    {
        $message = $this->message();
        $send = function (?User $by) use ($method, $path, $input, $message): TestResponse {
            $this->flushSession();

            return ($by === null ? $this : $this->actingAs($by))->call($method, $this->path($path, $message), $input);
        };

        $send(null)->assertRedirect(route('login'));
        // 同じ会社でも、担当でない営業は 403。ほかの会社の人には、あるかどうかも教えない
        $send(User::factory()->active()->for($this->sales->company)->create())->assertForbidden();
        $send(User::factory()->active()->admin()->create())->assertNotFound();

        $this->assertUntouched($message);
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('operations')]
    public function test_messages_of_a_deleted_case_are_404(string $method, string $path, array $input): void
    {
        $message = $this->message();
        $this->case->delete();

        $this->actingAs($this->sales)->call($method, $this->path($path, $message), $input)->assertNotFound();

        $this->assertUntouched($message);
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function operations(): array
    {
        return ['記録する' => ['POST', '/cases/CASE/messages', ['kind' => 'replied']], ...self::changes()];
    }

    // 管理者でも、ほかの人が書いた記録は直せない。書いた本人でも、アプリが自動でつけた記録は直せない
    /** @param  array<string, mixed>  $input */
    #[DataProvider('changes')]
    public function test_only_own_handwritten_messages_can_be_changed(string $method, string $path, array $input): void
    {
        $message = $this->message();
        $admin = User::factory()->active()->admin()->for($this->sales->company)->create();
        $this->actingAs($admin)->call($method, $this->path($path, $message), $input)->assertForbidden();
        $this->assertUntouched($message);

        $message->update(['is_auto' => true]);
        $this->flushSession();
        $this->actingAs($this->sales)->call($method, $this->path($path, $message), $input)->assertForbidden();
        $this->assertUntouched($message->refresh());
    }

    // 担当を外れたら、その案件は見られなくなるので、自分の記録もさわれない
    /** @param  array<string, mixed>  $input */
    #[DataProvider('changes')]
    public function test_author_who_left_the_case_cannot_change_messages(string $method, string $path, array $input): void
    {
        $message = $this->message();
        $this->case->assignees()->detach($this->sales->id);

        $this->actingAs($this->sales)->call($method, $this->path($path, $message), $input)->assertForbidden();

        $this->assertUntouched($message);
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function changes(): array
    {
        return [
            '直す' => ['PATCH', '/messages/MESSAGE', self::MEMO],
            '消す' => ['DELETE', '/messages/MESSAGE', []],
            '元に戻す' => ['DELETE', '/messages/MESSAGE/reply', []],
        ];
    }

    public function test_admin_can_record_without_being_assigned(): void
    {
        $admin = User::factory()->active()->admin()->for($this->sales->company)->create();

        $this->actingAs($admin)->post("/cases/{$this->case->id}/messages", self::MEMO)->assertSessionHasNoErrors();

        $this->assertSame($admin->id, $this->case->messages()->sole()->created_by);
    }

    // ---- 記録する ----

    public function test_contact_is_recorded_and_marked(): void
    {
        $this->record(['kind' => 'contact', 'body' => "審査どうなりましたか？\nお願いします"])
            ->assertRedirect()->assertInertiaFlash('success', '「連絡あり」を記録しました。');

        $message = $this->case->messages()->sole();
        $this->assertSame(
            [MessageChannel::Line, MessageDirection::In, Counterpart::Customer, "審査どうなりましたか？\nお願いします", false],
            [$message->channel, $message->direction, $message->counterpart, $message->body, $message->is_auto],
        );
        // メモの日時は分までなので、同じ分の中で並びが逆にならないように、こちらも分までにする
        $this->assertSame('2027-12-10 15:00:00', $message->occurred_at->toDateTimeString());
        $this->assertSame([$this->sales->id, $this->case->company_id], [$message->created_by, $message->company_id]);
        $this->assertCase(true, '2027-12-10 15:00:30');
        $this->assertLogged(1);
    }

    public function test_contact_without_text(): void
    {
        $this->record(['kind' => 'contact', 'body' => ''])->assertSessionHasNoErrors();

        $this->assertSame('連絡あり', $this->case->messages()->sole()->body);
    }

    public function test_reply_clears_the_mark_and_can_be_undone(): void
    {
        $this->case->update(['has_new_contact' => true]);

        $response = $this->record(['kind' => 'replied']);

        $message = $this->case->messages()->sole();
        $response->assertRedirect()->assertInertiaFlash('repliedMessage', $message->id);
        $this->assertSame(
            [MessageChannel::Line, MessageDirection::Out, Counterpart::Customer, '返信した', false],
            [$message->channel, $message->direction, $message->counterpart, $message->body, $message->is_auto],
        );
        $this->assertCase(false, '2027-12-10 15:00:30');

        $this->travelTo('2027-12-10 15:00:35');
        $this->undo($message)->assertRedirect()->assertInertiaFlash('success', '「返信した」を取り消しました。');

        $this->assertModelMissing($message);
        $this->assertCase(true, '2027-12-10 15:00:30');
        $this->assertLogged(2);
    }

    // 印がついていなかったときは、戻すものがない（［元に戻す］で、なかった印がつかないように）
    public function test_reply_without_the_mark_offers_no_undo(): void
    {
        $this->record(['kind' => 'replied'])
            ->assertInertiaFlash('success', '「返信した」を記録しました。')->assertInertiaFlashMissing('repliedMessage');

        $this->assertCase(false, '2027-12-10 15:00:30');
    }

    public function test_memo_does_not_change_the_mark(): void
    {
        $this->case->update(['has_new_contact' => true]);

        $this->record(self::MEMO)->assertInertiaFlash('success', 'メモを記録しました。');

        $message = $this->case->messages()->sole();
        $this->assertSame(
            [MessageChannel::Phone, MessageDirection::In, Counterpart::ManagementCompany, '明日回答', '2027-12-09 18:20:00'],
            [$message->channel, $message->direction, $message->counterpart, $message->body, $message->occurred_at->toDateTimeString()],
        );
        $this->assertCase(true, '2027-12-10 15:00:30');
        $this->assertLogged(1);
    }

    // 画面にない項目を混ぜて送っても、書いた人や会社は変えられない
    public function test_extra_fields_are_ignored(): void
    {
        $this->record([...self::MEMO, 'is_auto' => true, 'created_by' => 'x', 'company_id' => 'x'])->assertSessionHasNoErrors();

        $message = $this->case->messages()->sole();
        $this->assertSame([false, $this->sales->id, $this->case->company_id], [$message->is_auto, $message->created_by, $message->company_id]);
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('invalidMemos')]
    public function test_invalid_memo_is_rejected(array $input, string $field): void
    {
        $message = $this->message();

        $this->record([...self::MEMO, ...$input])->assertSessionHasErrors($field);
        $this->flushSession();
        $this->edit($message, $input)->assertSessionHasErrors($field);

        $this->assertUntouched($message);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidMemos(): array
    {
        return [
            '内容が空' => [['body' => ''], 'body'],
            '内容が空白だけ' => [['body' => " \n　"], 'body'],
            '内容が5001文字' => [['body' => str_repeat('あ', 5001)], 'body'],
            '内容が文字でない' => [['body' => ['x']], 'body'],
            '相手がない' => [['counterpart' => ''], 'counterpart'],
            '知らない向き' => [['direction' => 'up'], 'direction'],
            // form と app は、アプリが自動でつける記録だけが使う
            '選べない経路' => [['channel' => 'app'], 'channel'],
            '日時が空' => [['occurred_at' => ''], 'occurred_at'],
            '日時の形がちがう' => [['occurred_at' => '2027-12-09'], 'occurred_at'],
            '未来の日時' => [['occurred_at' => '2027-12-10T15:06'], 'occurred_at'],
            '年の打ちまちがい' => [['occurred_at' => '1027-12-09T10:00'], 'occurred_at'],
        ];
    }

    // スマホの時計が少し進んでいても、日時を「今」のまま記録できる
    public function test_clock_may_be_a_little_fast(): void
    {
        $this->record([...self::MEMO, 'occurred_at' => '2027-12-10T15:05'])->assertSessionHasNoErrors();
    }

    public function test_invalid_kind_and_too_long_contact_are_rejected(): void
    {
        $this->record(['kind' => 'other'])->assertSessionHasErrors('kind');
        $this->record(['kind' => 'contact', 'body' => str_repeat('あ', 5001)])->assertSessionHasErrors('body');

        $this->assertDatabaseCount('messages', 0);
        $this->assertCase(false, '2027-12-01 10:00:00');
    }

    // ---- 直す・消す・元に戻す ----

    public function test_own_message_can_be_edited(): void
    {
        $message = $this->message();

        $this->edit($message, ['body' => '15日に回答'])
            ->assertRedirect()->assertInertiaFlash('success', '連絡の記録を保存しました。');

        $message->refresh();
        $this->assertSame(['15日に回答', '2027-12-09 18:20:00'], [$message->body, $message->occurred_at->toDateTimeString()]);
        $this->assertCase(false, '2027-12-01 10:00:00');
        $this->assertLogged(1);

        // 同じ内容でもう一度押しても、操作の記録は増えない
        $this->edit($message, ['body' => '15日に回答'])->assertSessionHasNoErrors();
        $this->assertLogged(1);
    }

    public function test_own_message_can_be_deleted_without_changing_the_mark(): void
    {
        $this->case->update(['has_new_contact' => true]);
        $message = $this->message();

        $this->actingAs($this->sales)->delete("/messages/{$message->id}")
            ->assertRedirect()->assertInertiaFlash('success', '連絡の記録を削除しました。');

        $this->assertModelMissing($message);
        $this->assertCase(true, '2027-12-01 10:00:00');
        $this->assertLogged(1);
    }

    // 元に戻す前に、もう一度連絡が来て、だれかが返信していた。もう返信ずみなので、印はつけない
    public function test_undo_keeps_the_mark_cleared_by_a_later_reply(): void
    {
        $this->case->update(['has_new_contact' => true]);
        $this->record(['kind' => 'replied']);
        $first = $this->case->messages()->sole();
        $this->travel(1)->seconds();
        $this->record(['kind' => 'contact', 'body' => '']);
        $this->travel(1)->seconds();
        $this->record(['kind' => 'replied']);

        $this->flushSession();
        // 印を戻さなかったことも知らせる（「取り消しました」だけだと、印が戻ったと思ってしまう）
        $this->undo($first)->assertInertiaFlash('success', '「返信した」を取り消しました。ほかに返信の記録があるので、「連絡あり」の印はつけていません。');

        $this->assertModelMissing($first);
        $this->assertFalse($this->case->refresh()->has_new_contact);
    }

    // まちがえて「返信した」を押したあとに、きのう送った LINE のメモが入った。今回の連絡にはまだ返信していないので、印を戻す
    public function test_undo_restores_the_mark_despite_a_memo_about_the_past(): void
    {
        $this->case->update(['has_new_contact' => true]);
        $this->record(['kind' => 'replied']);
        $reply = $this->case->messages()->sole();
        $this->travel(1)->seconds();
        $this->record([...self::MEMO, 'counterpart' => 'customer', 'direction' => 'out', 'channel' => 'line'])->assertSessionHasNoErrors();

        $this->flushSession();
        $this->undo($reply)->assertInertiaFlash('success', '「返信した」を取り消しました。');

        $this->assertTrue($this->case->refresh()->has_new_contact);
    }

    // 元に戻す前に、もう一度連絡が来た。印はもうついているので、そのまま
    public function test_undo_keeps_the_mark_of_a_later_contact(): void
    {
        $this->case->update(['has_new_contact' => true]);
        $this->record(['kind' => 'replied']);
        $reply = $this->case->messages()->sole();
        $this->travel(1)->seconds();
        $this->record(['kind' => 'contact', 'body' => '']);

        $this->flushSession();
        $this->undo($reply)->assertInertiaFlash('success', '「返信した」を取り消しました。');

        $this->assertTrue($this->case->refresh()->has_new_contact);
    }

    // 「返信した」でない記録を元に戻そうとしても、印はつかない
    public function test_only_replies_can_be_undone(): void
    {
        $message = $this->message();

        $this->undo($message)->assertNotFound();

        $this->assertUntouched($message);
    }

    // ---- 部品 ----

    // 佐藤が手で書いた、管理会社からの電話のメモ
    private function message(): Message
    {
        return $this->case->messages()->create([
            'counterpart' => Counterpart::ManagementCompany, 'direction' => MessageDirection::In, 'channel' => MessageChannel::Phone,
            'occurred_at' => '2027-12-08 10:00', 'body' => '確認中', 'created_by' => $this->sales->id,
        ])->refresh();
    }

    private function path(string $path, Message $message): string
    {
        return strtr($path, ['CASE' => $this->case->id, 'MESSAGE' => $message->id]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function record(array $input): TestResponse
    {
        return $this->actingAs($this->sales)->post("/cases/{$this->case->id}/messages", $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function edit(Message $message, array $input): TestResponse
    {
        return $this->actingAs($this->sales)->patch("/messages/{$message->id}", [...self::MEMO, ...$input]);
    }

    /** @return TestResponse<Response> */
    private function undo(Message $message): TestResponse
    {
        return $this->actingAs($this->sales)->delete("/messages/{$message->id}/reply");
    }

    private function assertCase(bool $hasNewContact, string $lastActionAt): void
    {
        $this->case->refresh();
        $this->assertSame([$hasNewContact, $lastActionAt], [$this->case->has_new_contact, $this->case->last_action_at->toDateTimeString()]);
    }

    private function assertLogged(int $times): void
    {
        $this->assertSame($times, DB::table('audit_logs')->where(['action' => 'case.updated', 'subject_id' => $this->case->id])->count());
        $this->assertDatabaseCount('audit_logs', $times);
    }

    // 記録は渡したときのまま1件だけで、案件も変わっていない
    private function assertUntouched(Message $message): void
    {
        $this->assertSame($message->getAttributes(), Message::withoutGlobalScopes()->sole()->getAttributes());
        $this->assertSame('2027-12-01 10:00:00', DB::table('customer_cases')->where('id', $this->case->id)->value('last_action_at'));
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
