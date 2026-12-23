<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

/**
 * リクエストの文字列の前後にある空白を取り除くミドルウェア。
 */
class TrimStrings extends Middleware
{
    /**
     * 前後の空白を取り除かない項目。
     *
     * パスワードは入力どおりに扱うため、対象外にする。
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];
}
