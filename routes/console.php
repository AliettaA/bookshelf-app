<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| コンソールルート
|--------------------------------------------------------------------------
|
| クロージャで定義する Artisan コマンドを登録する。
| 各クロージャはコマンドのインスタンスに紐付くため、
| コマンドの入出力メソッドを簡単に使える。
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
