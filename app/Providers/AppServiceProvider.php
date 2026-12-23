<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * アプリケーション全体のサービスを登録するサービスプロバイダー。現在は登録するサービスも起動時の処理もない。
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * アプリケーションのサービスをコンテナに登録する。
     *
     * 現在は登録するサービスはない。
     */
    public function register(): void
    {
        //
    }

    /**
     * アプリケーションの起動時の処理を行う。
     *
     * 現在は何も行わない。
     */
    public function boot(): void
    {
        //
    }
}
