<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

/**
 * Fortify（会員登録・ログイン）の設定を行うサービスプロバイダー。
 */
class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Fortify のサービスをコンテナに登録する。
     *
     * 現在は登録するサービスはない。
     */
    public function register(): void
    {
        //
    }

    /**
     * Fortify の設定を行う。
     *
     * - 会員登録の処理（CreateNewUser）と、2要素認証のリダイレクトを登録する
     * - ログイン画面（auth.login）と会員登録画面（auth.register）を登録する
     * - 回数制限を定義する
     *   - login：メールアドレスと IP の組み合わせごとに1分5回まで
     *   - two-factor：ログイン中のユーザー（セッションの login.id）ごとに1分5回まで
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::registerView(fn () => view('auth.register'));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
