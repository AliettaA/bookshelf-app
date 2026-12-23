<?php

namespace App\Http\Middleware;

use App\Providers\RouteServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ログイン済みのユーザーが、ログイン画面・会員登録画面（guest 向けのルート）へアクセスしたときに、HOME へリダイレクトするミドルウェア。
 */
class RedirectIfAuthenticated
{
    /**
     * ログイン済みの場合は HOME（/）へリダイレクトし、未ログインの場合は次の処理へ渡す。
     *
     * @param  Request  $request  受け取ったリクエスト
     * @param  Closure(Request): (Response)  $next  次の処理
     * @param  string  ...$guards  確認する認証ガード（未指定ならデフォルトのガード）
     * @return Response リダイレクト、または次の処理が返したレスポンス
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $guards = empty($guards) ? [null] : $guards;

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return redirect(RouteServiceProvider::HOME);
            }
        }

        return $next($request);
    }
}
