<?php

namespace App\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

/**
 * イベントとリスナーの対応を登録するサービスプロバイダー。
 */
class EventServiceProvider extends ServiceProvider
{
    /**
     * イベントとリスナーの対応。
     *
     * Registered イベントに SendEmailVerificationNotification を対応させている。
     * User は MustVerifyEmail を使っていないため、確認メールは送られない。
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * イベントの起動時の処理を行う。
     *
     * 現在は何も行わない。
     */
    public function boot(): void
    {
        //
    }

    /**
     * イベントとリスナーを自動で検出するかを判定する。
     *
     * 自動検出は使わず、$listen に書いた対応だけを使う。
     *
     * @return bool 常に false
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
