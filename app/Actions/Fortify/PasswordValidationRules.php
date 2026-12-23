<?php

namespace App\Actions\Fortify;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * パスワードの検証ルールをまとめたトレイト（会員登録で使う）。
 */
trait PasswordValidationRules
{
    /**
     * パスワードの検証ルールを返す。
     *
     * 必須の文字列で、Laravel 標準のパスワードルール（Password::default()）と、確認用の入力（password_confirmation）との一致を求める。
     *
     * @return array<int, Rule|array<mixed>|string> パスワードの検証ルール
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', Password::default(), 'confirmed'];
    }
}
