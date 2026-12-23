<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

/**
 * 未ログインのリクエストを、ログイン画面へ誘導する認証ミドルウェア。
 */
class Authenticate extends Middleware
{
    /**
     * 未ログインのときのリダイレクト先を返す。
     *
     * JSON を求めるリクエスト（API）はリダイレクトせず、そのまま 401 にする。
     *
     * @param  Request  $request  認証に失敗したリクエスト
     * @return string|null ログイン画面の URL。JSON を求めるリクエストは null
     */
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }
}
