<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ValidateSignature as Middleware;

/**
 * 署名付き URL の署名を検証するミドルウェア。
 */
class ValidateSignature extends Middleware
{
    /**
     * 署名の検証で無視するクエリ文字列のパラメーター名。
     *
     * @var array<int, string>
     */
    protected $except = [
        // 'fbclid',
        // 'utm_campaign',
        // 'utm_content',
        // 'utm_medium',
        // 'utm_source',
        // 'utm_term',
    ];
}
