<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\UpdateBookRequest as WebUpdateBookRequest;

/**
 * API の書籍更新リクエスト。ルール・メッセージは Web 版と同じ。
 *
 * PUT は全体更新のため、送られなかった任意項目は null にする。
 * 登録者は変更しないため、user_id は受け取らない。
 */
class UpdateBookRequest extends WebUpdateBookRequest
{
    /** 送られなかった場合に null にする任意項目（ISBN は必須のため含まない） */
    private const OPTIONAL_FIELDS = [
        'published_date',
        'description',
        'image_url',
    ];

    /**
     * バリデーションの前に、送られなかった任意項目を null として補う。
     *
     * 補った項目も検証済みデータ（validated）に含まれるため、更新すると DB の値が null になる。
     * 送られた項目の値は変えない。
     */
    protected function prepareForValidation(): void
    {
        $this->merge(
            collect(self::OPTIONAL_FIELDS)
                ->mapWithKeys(fn (string $field): array => [$field => $this->input($field)])
                ->all()
        );
    }
}
