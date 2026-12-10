<?php

namespace App\Http\Requests;

use App\Actions\CreateAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreAccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => Str::lower($email)]);
        }
    }

    public function rules(): array
    {
        return [
            ...CreateAccount::rules(),
            'role' => ['sometimes', 'bail', 'required', 'string', 'in:member,admin'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attributeを入力してください。',
            'string' => ':attributeは文字列で入力してください。',
            'min.string' => ':attributeは:min文字以上で入力してください。',
            'max.string' => ':attributeは:max文字以内で入力してください。',
            'email.email' => 'メールアドレスを正しく入力してください。',
            'email.unique' => 'このメールアドレスはすでに使われています。',
            'password.confirmed' => 'パスワードと確認入力が一致しません。',
            'password.regex' => 'パスワードは72バイト以内で入力してください。NUL文字は使用できません。',
            'role.in' => '一般ユーザーか管理者を選んでください。',
        ];
    }

    public function attributes(): array
    {
        return ['name' => '名前', 'email' => 'メールアドレス', 'password' => 'パスワード', 'role' => '権限'];
    }
}
