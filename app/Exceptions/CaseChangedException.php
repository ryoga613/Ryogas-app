<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * 画面を開いたあとに、ほかの人が案件を変えていた。古い画面の内容で上書きしないように、処理を止めるときに投げる。
 * ShouldntReport：アプリの故障ではないので、エラーのログには書かない
 */
class CaseChangedException extends RuntimeException implements ShouldntReport
{
    // この例外が投げられたら、Laravel がこれを呼んで画面に返す（使う側に try〜catch を書かなくてよい）
    public function render(): RedirectResponse
    {
        return back()->with('status', 'case-changed');
    }
}
