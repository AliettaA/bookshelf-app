<?php

use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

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
