<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * 画面を開いたあとに、ほかの管理者が宅建士の登録番号を変えていた。古い画面の番号で上書きしないように、処理を止めるときに投げる。
 * 返し方は CaseChangedException と同じで、画面には、今の番号を確かめてもらう文を出す
 */
class TakkenNumberChangedException extends RuntimeException implements ShouldntReport
{
    public function render(): RedirectResponse
    {
        return back()->with('status', 'takken-number-changed');
    }
}
