<?php

use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API ルート
|--------------------------------------------------------------------------
|
| 公開 API（Api\V1）のルートを定義する。
| このファイルは RouteServiceProvider から読み込まれ、
| すべてのルートに "api" ミドルウェアグループが適用される。
|
*/

// ルート名は api.v1. を付けて、Web 側の books.* と衝突しないようにする
Route::prefix('v1')->name('api.v1.')->group(function () {
    // トークン発行は認証なし。総当たりを防ぐため回数を制限する（RouteServiceProvider の api-tokens）
    Route::post('tokens', [TokenController::class, 'store'])
        ->middleware('throttle:api-tokens')
        ->name('tokens.store');

    // 一覧・詳細は認証なし
    Route::apiResource('books', BookController::class)->only(['index', 'show']);

    // 登録・更新・削除は Bearer トークンが必要
    Route::middleware('auth:sanctum')->group(function () {
        Route::apiResource('books', BookController::class)->only(['store', 'destroy']);

        // apiResource の update は PATCH も受け付けるため、更新は PUT だけを個別に定義する（PATCH は 405）
        Route::put('books/{book}', [BookController::class, 'update'])->name('books.update');
    });
});
