<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreBookRequest as WebStoreBookRequest;

/**
 * API の書籍登録リクエスト。ルール・メッセージは Web 版と同じ。
 *
 * 登録者はトークンのユーザーにするため、user_id は受け取らない。
 */
class StoreBookRequest extends WebStoreBookRequest {}
