<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateAccountRequest extends StoreAccountRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['email'] = ['bail', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('account'))];
        $rules['password'] = ['nullable', 'required_with:password_confirmation', ...array_diff($rules['password'], ['required'])];
        $rules['role'] = array_values(array_diff($rules['role'], ['sometimes']));

        return $rules;
    }
}
