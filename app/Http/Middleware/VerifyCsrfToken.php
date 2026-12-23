<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

/**
 * CSRF トークンを検証するミドルウェア。
 */
class VerifyCsrfToken extends Middleware
{
    /**
     * CSRF トークンの検証から除外する URI。
     *
     * @var array<int, string>
     */
    protected $except = [
        //
    ];
}
