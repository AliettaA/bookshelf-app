<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

/**
 * 信頼するホスト名を指定するミドルウェア。Kernel ではコメントアウトしているため、現在は使っていない。
 */
class TrustHosts extends Middleware
{
    /**
     * 信頼するホスト名のパターンを返す。
     *
     * アプリケーションの URL（APP_URL）のサブドメインすべてを信頼する。
     *
     * @return array<int, string|null> 信頼するホスト名のパターン
     */
    public function hosts(): array
    {
        return [
            $this->allSubdomainsOfApplicationUrl(),
        ];
    }
}
