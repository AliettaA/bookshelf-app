<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 書籍を、公開 API（v1）の JSON の形に整える API リソース。
 */
class BookResource extends JsonResource
{
    /**
     * 書籍を API のレスポンスの配列に変換する。
     *
     * 登録者（user）は含めない。reviews は読み込み済みの場合（詳細・登録・更新）のみ含める。
     * average_rating は小数第1位までに丸め、レビューがない書籍は null にする。
     *
     * @param  Request  $request  リクエスト
     * @return array<string, mixed> 書籍の項目（genres・reviews は読み込み済みの場合のみ）
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'isbn' => $this->isbn,
            'published_date' => $this->published_date?->format('Y-m-d'),
            'description' => $this->description,
            'image_url' => $this->image_url,
            'average_rating' => $this->reviews_avg_rating !== null
                ? round((float) $this->reviews_avg_rating, 1)
                : null,
            'reviews_count' => $this->reviews_count,
            'genres' => GenreResource::collection($this->whenLoaded('genres')),
            'reviews' => ReviewResource::collection($this->whenLoaded('reviews')),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
