<?php

namespace App\Rules;

use App\Models\BlockedEmail;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 「知らない人」と報告されて止めたメールアドレスでは、登録・参加できないようにする。
 * 大文字小文字は区別しない
 */
final class NotBlockedEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $blocked = BlockedEmail::query()->where('email', strtolower(trim($value)))->exists();

        if ($blocked) {
            $fail('このメールアドレスは登録できません');
        }
    }
}
