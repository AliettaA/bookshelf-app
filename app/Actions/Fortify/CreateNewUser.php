<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * 会員登録（Fortify）で、ユーザーを作成するアクション。
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * 会員登録の入力内容を検証して、ユーザーを作成する。
     *
     * name・email・password を検証し、パスワードはハッシュ化して保存する。
     *
     * @param  array<string, string>  $input  会員登録フォームの入力（name・email・password・password_confirmation）
     * @return User 作成したユーザー
     *
     * @throws ValidationException 入力内容が不正な場合
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
        ]);
    }
}
