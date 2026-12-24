<?php

namespace App\Exceptions;

use RuntimeException;

// 画面を開いたあとに、ほかの人が内見日を変えていた。古い画面の日付で上書きしないように、処理を止めるときに投げる
class ViewingDateChangedException extends RuntimeException {}
