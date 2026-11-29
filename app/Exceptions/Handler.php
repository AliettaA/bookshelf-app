<?php

namespace App\Exceptions;

use App\Models\Book;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // 存在しない書籍の 404 だけを日本語にする（存在しない URL の 404 は標準のまま）
        $this->renderable(function (NotFoundHttpException $e, Request $request) {
            $previous = $e->getPrevious();

            if ($request->is('api/*')
                && $previous instanceof ModelNotFoundException
                && $previous->getModel() === Book::class) {
                return response()->json(['message' => '書籍が見つかりませんでした。'], 404);
            }
        });

        // API の 403 だけを日本語にする（Web の 403 は標準のエラー画面のまま）。
        // Policy の AuthorizationException は、ここに来る前に AccessDeniedHttpException に変換される
        $this->renderable(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'この操作を実行する権限がありません。'], 403);
            }
        });
    }

    /**
     * エラーを JSON で返すかどうかを判定する。
     *
     * api/* へのリクエストは、Accept ヘッダーに関係なく JSON で返す。
     * 存在しない URL の 404 や 405 はルートを探す段階で発生し、api グループの ForceJsonResponse が実行されないため、ここで判定する。
     * それ以外は Laravel 標準の判定（Accept ヘッダーなど）に従う。
     *
     * @param  Request  $request  エラーになったリクエスト（親クラスの引数に型がないため、型宣言は mixed にする）
     * @param  Throwable  $e  発生した例外
     * @return bool JSON で返す場合は true
     */
    protected function shouldReturnJson(mixed $request, Throwable $e): bool
    {
        return $request->is('api/*') || parent::shouldReturnJson($request, $e);
    }
}
