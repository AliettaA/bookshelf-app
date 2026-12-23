<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * レビューを、公開 API（v1）の JSON の形に整える API リソース。
 */
class ReviewResource extends JsonResource
{
    /**
     * レビューを API のレスポンスの配列に変換する。
     *
     * 投稿者は名前のみ（ID・メールアドレスは含めない）。
     *
     * @param  Request  $request  リクエスト
     * @return array<string, mixed> レビューの項目（user_name は投稿者の名前）
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'user_name' => $this->user->name,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
