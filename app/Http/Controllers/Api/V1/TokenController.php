<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * 公開 API の認証に使うトークン（Sanctum）を扱うコントローラー。
 */
class TokenController extends Controller
{
    /** 発行するトークンに付ける名前（personal_access_tokens.name） */
    private const TOKEN_NAME = 'api';

    /**
     * ログイン情報を確認して、そのユーザーのトークンを発行する。
     *
     * トークンに有効期限は設けない。発行済みのトークンは残り、呼び出すたびに新しいトークンが増える。
     * 平文のトークンはこのレスポンスでしか取得できない（DB にはハッシュ値だけを保存する）。
     *
     * @param  IssueTokenRequest  $request  検証済みの発行リクエスト（email・password）
     * @return JsonResponse 発行したトークン（{"token": "..."}）。ステータスは 201
     *
     * @throws ValidationException ログイン情報が一致しない場合（422）
     */
    public function store(IssueTokenRequest $request): JsonResponse
    {
        $token = $request->authenticate()->createToken(self::TOKEN_NAME);

        return response()->json(['token' => $token->plainTextToken], 201);
    }
}
