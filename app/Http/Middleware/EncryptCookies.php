<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

/**
 * Cookie を暗号化・復号するミドルウェア。
 */
class EncryptCookies extends Middleware
{
    /**
     * 暗号化しない Cookie の名前。
     *
     * @var array<int, string>
     */
    protected $except = [
        //
    ];
}
