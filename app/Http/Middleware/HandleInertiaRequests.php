<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                // 全部の画面でブラウザに届くので、画面で使う列だけを書く。User を丸ごと渡すと、can-use-app が読みこんだ
                // 会社（会社コードなど）まで届いてしまう。列を足すときは、resources/js/types/index.ts の User も直す。
                // role・is_developer は、画面でメニューなどの見た目を分けるためだけに使う。使ってよいかを決めるのは、
                // Laravel の門番（ミドルウェア）と Policy。見せてはいけないデータは、画面でかくさず、ここやコントローラーから渡さない
                'user' => $request->user()?->only(['id', 'name', 'email', 'email_verified_at', 'role', 'is_developer']),
            ],
        ]);
    }
}
