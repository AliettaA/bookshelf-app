<?php

namespace App\Providers;

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;

/**
 * ブロードキャスト（イベントの配信）のルートとチャンネルを登録するサービスプロバイダー。
 */
class BroadcastServiceProvider extends ServiceProvider
{
    /**
     * ブロードキャストのルートを登録し、routes/channels.php を読み込む。
     */
    public function boot(): void
    {
        Broadcast::routes();

        require base_path('routes/channels.php');
    }
}
