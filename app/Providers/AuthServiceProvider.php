<?php

namespace App\Providers;

use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Policies\BookPolicy;
use App\Policies\ReadingPlanPolicy;
use App\Policies\ReviewPolicy;
// use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

/**
 * モデルと Policy の対応を登録するサービスプロバイダー。
 */
class AuthServiceProvider extends ServiceProvider
{
    /**
     * モデルと Policy の対応（Book・Review・ReadingPlan）。
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Book::class => BookPolicy::class,
        Review::class => ReviewPolicy::class,
        ReadingPlan::class => ReadingPlanPolicy::class,
    ];

    /**
     * 認証・認可の起動時の処理を行う。
     *
     * 現在は何も行わない。
     */
    public function boot(): void
    {
        //
    }
}
