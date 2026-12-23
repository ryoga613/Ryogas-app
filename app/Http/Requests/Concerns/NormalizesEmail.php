<?php

namespace App\Http\Requests\Concerns;

/**
 * 入力チェックの前に、メールアドレスを小文字にして前後の空白を取る。
 * そうすると「同じメールアドレスの人がいないか」「止めたアドレスか」も、この形で比べられる。
 * メールアドレスが入ってくる入口（登録・参加・プロフィール・確認メールの画面）で、同じ処理を使う
 */
trait NormalizesEmail
{
    protected function normalizeEmail(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();
    }
}
