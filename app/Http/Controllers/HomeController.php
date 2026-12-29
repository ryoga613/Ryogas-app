<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\HomePage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// ホーム：急ぐお客さんから順に並べた一覧
class HomeController extends Controller
{
    // __invoke：することが1つだけのコントローラーの書き方。ルートに、メソッド名を書かずに HomeController::class とだけ書ける
    public function __invoke(Request $request, #[CurrentUser] User $user): Response
    {
        // ?scope=all&q=田中。文字でない値（q[]=…）は、なかったことにする
        $scope = $request->query('scope');
        $q = $request->query('q');

        return Inertia::render('home/index', [
            ...HomePage::props(
                user: $user,
                scope: is_string($scope) ? $scope : '',
                q: is_string($q) ? $q : '',
            ),
            // やることを保存しなかった理由（case-changed）。文は画面側に書く
            'status' => $request->session()->get('status'),
        ]);
    }
}
