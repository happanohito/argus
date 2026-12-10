<?php

namespace App\Http\Controllers;

use App\Actions\CreateAccount;
use App\Http\Requests\StoreAccountRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function create(Request $request): View
    {
        $name = $request->old('name');
        $email = $request->old('email');

        return view('app', [
            'page' => 'account-create',
            'props' => [
                'csrfToken' => csrf_token(),
                'formAction' => route('accounts.store', absolute: false),
                'name' => is_string($name) ? $name : '',
                'email' => is_string($email) ? $email : '',
                'role' => $request->old('role') === 'admin' ? 'admin' : 'member',
                'errors' => (object) ($request->session()->get('errors')?->getMessages() ?? []),
                'status' => $request->session()->get('status', ''),
            ],
        ]);
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        try {
            CreateAccount::create($request->validated(), $request->validated('role') === 'admin');
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'このメールアドレスはすでに使われています。']);
        }

        return to_route('accounts.create')->with('status', 'アカウントを作成しました。');
    }
}
