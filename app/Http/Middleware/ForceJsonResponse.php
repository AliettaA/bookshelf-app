<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accept ヘッダーがなくても、API を JSON で応答させるミドルウェア。
 */
class ForceJsonResponse
{
    /**
     * Accept ヘッダーがなくても、API は常に JSON で応答する。
     *
     * リクエストの Accept ヘッダーを application/json にしてから、次の処理へ渡す。
     *
     * @param  Request  $request  受け取ったリクエスト
     * @param  Closure(Request): Response  $next  次の処理
     * @return Response 次の処理が返したレスポンス
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
