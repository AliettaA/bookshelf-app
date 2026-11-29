<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * API トークン発行のリクエスト。入力内容のバリデーションと、ログイン情報の確認を行う。
 */
class IssueTokenRequest extends FormRequest
{
    /**
     * このリクエストを実行してよいかを判定する。
     *
     * トークンを持っていない利用者が使うため、常に許可する。
     *
     * @return bool 常に true
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * バリデーションルールを返す。
     *
     * email と password はどちらも必須の文字列（形式や文字数は確認しない）。
     *
     * @return array<string, array<int, string>> 項目名をキー、ルールの配列を値にした連想配列
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * バリデーションエラー時の日本語メッセージを返す。
     *
     * @return array<string, string> エラーメッセージの連想配列
     */
    public function messages(): array
    {
        return [
            'email.required' => 'メールアドレスは必須です。',
            'email.string' => 'メールアドレスは文字列で入力してください。',
            'password.required' => 'パスワードは必須です。',
            'password.string' => 'パスワードは文字列で入力してください。',
        ];
    }

    /**
     * メールアドレスとパスワードが一致するユーザーを返す。
     *
     * どちらが誤っているかは分からないよう、同じメッセージにする。
     *
     * @return User ログイン情報が一致したユーザー
     *
     * @throws ValidationException 一致するユーザーがいない場合（422）
     */
    public function authenticate(): User
    {
        $user = User::where('email', $this->validated('email'))->first();

        if ($user === null || ! Hash::check($this->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        return $user;
    }
}
