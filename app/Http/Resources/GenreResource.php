<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ジャンルを、公開 API（v1）の JSON の形に整える API リソース。
 */
class GenreResource extends JsonResource
{
    /**
     * ジャンルを API のレスポンスの配列に変換する。
     *
     * @param  Request  $request  リクエスト
     * @return array<string, mixed> ジャンルの id と name
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
        ];
    }
}
