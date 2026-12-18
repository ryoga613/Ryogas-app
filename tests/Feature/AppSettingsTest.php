<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppSettingsTest extends TestCase
{
    // アプリの時刻は日本時間で扱う（「今日」「期限切れ」の判定が日本の日付になるように）
    public function test_app_timezone_is_tokyo(): void
    {
        $this->assertSame('Asia/Tokyo', config('app.timezone'));
    }

    // UTC では前の日になる時刻でも、now() は日本の日付を返す
    public function test_now_returns_japan_date_late_at_night(): void
    {
        // 日本時間 2026-01-02 00:30 は、UTC では 2026-01-01 15:30
        $this->travelTo(Carbon::parse('2026-01-01 15:30:00', 'UTC'));

        $this->assertSame('2026-01-02', now()->toDateString());
    }

    // 画面の文字は日本語。テストデータ（Faker）も日本語で作る
    public function test_app_locale_is_japanese(): void
    {
        $this->assertSame('ja', config('app.locale'));
        $this->assertSame('ja_JP', config('app.faker_locale'));
    }

    // バリデーションのエラーメッセージが日本語で返る
    public function test_validation_message_is_japanese(): void
    {
        $response = $this->post('/login', ['email' => '', 'password' => '']);

        $response->assertSessionHasErrors('email');
        $message = session('errors')->first('email');

        // 文言そのものではなく「日本語の文字（ひらがな・カタカナ・漢字）が入っているか」で確かめる
        $this->assertMatchesRegularExpression('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $message);
    }
}
