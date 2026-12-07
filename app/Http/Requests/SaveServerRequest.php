<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SaveServerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'host' => ['bail', 'required', 'string', 'max:255', function (string $attribute, string $value, Closure $fail): void {
                if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                    return;
                }

                if (filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
                    || preg_match('/\A[\d.]+\z/', $value) === 1) {
                    $fail('接続先にはIPアドレスまたはホスト名を入力してください。');
                }
            }],
            'provider' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attributeを入力してください。',
            'string' => ':attributeは文字列で入力してください。',
            'max.string' => ':attributeは:max文字以内で入力してください。',
        ];
    }

    public function attributes(): array
    {
        return ['name' => '表示名', 'host' => '接続先', 'provider' => 'クラウド事業者'];
    }
}
