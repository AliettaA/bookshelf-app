<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * 信頼するプロキシ（ロードバランサーなど）を指定するミドルウェア。
 */
class TrustProxies extends Middleware
{
    /**
     * 信頼するプロキシ。
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * プロキシの検出に使うヘッダー。
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;
}
