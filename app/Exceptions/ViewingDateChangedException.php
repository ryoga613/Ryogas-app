<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * 画面を開いたあとに、ほかの人が内見日を変えていた。古い画面の日付で上書きしないように、処理を止めるときに投げる。
 * 返し方は CaseChangedException と同じで、画面には、今の内見日を確かめてもらう文を出す
 */
class ViewingDateChangedException extends RuntimeException implements ShouldntReport
{
    public function render(): RedirectResponse
    {
        return back()->with('status', 'viewing-date-changed');
    }
}
