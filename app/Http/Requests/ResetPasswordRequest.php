<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ResetPasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attributeを入力してください。',
            'string' => ':attributeは文字列で入力してください。',
            'email.email' => 'メールアドレスを正しく入力してください。',
            'min.string' => ':attributeは:min文字以上で入力してください。',
            'regex' => ':attributeは72バイト以内で入力してください。NUL文字は使用できません。',
            'password.confirmed' => '新しいパスワードと確認入力が一致しません。',
        ];
    }

    public function attributes(): array
    {
        return [
            'email' => 'メールアドレス',
            'password' => '新しいパスワード',
        ];
    }

    protected function getRedirectUrl(): string
    {
        $email = $this->input('email');

        return route('password.reset', [
            'token' => $this->route('token'),
            'email' => is_string($email) ? Str::limit($email, 255, '') : null,
        ]);
    }
}
