<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance as Middleware;

/**
 * メンテナンスモード中のリクエストを止めるミドルウェア。
 */
class PreventRequestsDuringMaintenance extends Middleware
{
    /**
     * メンテナンスモード中でもアクセスできる URI。
     *
     * @var array<int, string>
     */
    protected $except = [
        //
    ];
}
