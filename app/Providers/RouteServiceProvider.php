<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/';

    /**
     * 回数制限を定義して、ルートファイルを読み込む。
     *
     * - api：公開 API 全体。ユーザー（未認証なら IP）ごとに1分60回まで
     * - api-tokens：トークン発行。Web のログイン（Fortify）と同じく、メールアドレスと IP の組み合わせごとに1分5回まで
     *   （成功した回数も数える。Web のログインの回数とは別に数える）
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('api-tokens', function (Request $request): Limit {
            // 回数制限は入力チェックより先に実行されるため、文字列でない email は空文字として扱う
            $email = $request->input('email');
            $email = is_string($email) ? $email : '';

            // 大文字・小文字などの表記を変えて制限を避けられないようにする
            return Limit::perMinute(5)->by(Str::transliterate(Str::lower($email).'|'.$request->ip()));
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
