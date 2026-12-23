<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 書籍更新のリクエスト。入力内容のバリデーションを行う。
 *
 * API 版（Api\V1\UpdateBookRequest）もこのクラスを継承して、同じルールとメッセージを使う。
 */
class UpdateBookRequest extends FormRequest
{
    /**
     * このリクエストを実行してよいかを判定する。
     *
     * 認可の判定はここでは行わず、常に許可する（更新できるかどうかは、コントローラーで Policy を使って判定する）。
     *
     * @return bool 常に true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 書籍更新のバリデーションルールを返す。
     *
     * ISBN は必須（半角数字13桁で、この書籍自身を除いて重複しない）。出版日は任意（入力する場合は日付形式）。
     *
     * @return array<string, array<int, mixed>> 項目名をキーにしたルール
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'isbn' => [
                'required',
                'digits:13',
                Rule::unique('books', 'isbn')->ignore($this->route('book')),
            ],
            'published_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url', 'max:255'],
            'genres' => ['required', 'array', 'min:1'],
            'genres.*' => ['integer', 'distinct', 'exists:genres,id'],
        ];
    }

    /**
     * バリデーションエラーの日本語メッセージを返す。
     *
     * 出版日は任意のため、「必須です」のメッセージは持たない。
     *
     * @return array<string, string> 「項目名.ルール名」をキーにしたメッセージ
     */
    public function messages(): array
    {
        return [
            'title.required' => 'タイトルは必須です。',
            'title.max' => 'タイトルは255文字以内で入力してください。',
            'author.required' => '著者は必須です。',
            'author.max' => '著者は255文字以内で入力してください。',
            'isbn.required' => 'ISBNは必須です。',
            'isbn.digits' => 'ISBNは13桁で入力してください。',
            'isbn.unique' => 'そのISBNは既に使用されています。',
            'published_date.date' => '出版日は有効な日付形式で入力してください。',
            'image_url.url' => '画像URLは有効なURL形式で入力してください。',
            'image_url.max' => '画像URLは255文字以内で入力してください。',
            'genres.required' => 'ジャンルは1つ以上選択してください。',
            'genres.array' => 'ジャンルは1つ以上選択してください。',
            'genres.min' => 'ジャンルは1つ以上選択してください。',
            'genres.*.integer' => '選択されたジャンルは存在しません。',
            'genres.*.distinct' => '選択されたジャンルは存在しません。',
            'genres.*.exists' => '選択されたジャンルは存在しません。',
        ];
    }
}
