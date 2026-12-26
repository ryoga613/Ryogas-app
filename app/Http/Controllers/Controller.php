<?php

namespace App\Http\Controllers;

/**
 * 全部のコントローラーの親。
 *
 * 画面から呼ばれる関数の引数は、Laravel が型を見て自動で入れる。種類は、ほとんどが次の4つ
 * - 〇〇Request $request：画面から送られた入力（FormRequest なら、チェック済み）
 * - CustomerCase $case など（モデル）：URL の ID で見つけた1件。名前は、ルートの {case} とそろえる
 * - #[CurrentUser] User $user：今ログインしている人
 * - ChangeCaseStatus $changeStatus など（app/Actions のクラス）：実際の処理をするもの。
 *   同じものを何か所でも使うなら、コンストラクタで受けとる（例：CaseStatusController）
 */
abstract class Controller
{
    //
}
