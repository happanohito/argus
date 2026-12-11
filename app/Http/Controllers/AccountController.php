<?php

namespace App\Http\Controllers;

use App\Actions\CreateAccount;
use App\Actions\UpdateAccount;
use App\Http\Requests\StoreAccountRequest;
use App\Http\Requests\UpdateAccountRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AccountController extends Controller
{
    public function index(Request $request): View
    {
        return view('app', [
            'page' => 'accounts',
            'props' => [
                'csrfToken' => csrf_token(),
                'accounts' => User::query()->orderBy('id')->get(['id', 'name', 'email', 'is_admin']),
                'status' => $request->session()->get('status', ''),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request);
    }

    public function edit(Request $request, User $account): View
    {
        return $this->form($request, $account);
    }

    private function form(Request $request, ?User $account = null): View
    {
        $name = $request->old('name', $account?->name ?? '');
        $email = $request->old('email', $account?->email ?? '');
        $role = $request->old('role', $account?->is_admin ? 'admin' : 'member');

        return view('app', [
            'page' => 'account-create',
            'props' => [
                'csrfToken' => csrf_token(),
                'editing' => $account !== null,
                'formAction' => $account === null
                    ? route('accounts.store', absolute: false)
                    : route('accounts.update', $account, absolute: false),
                'name' => is_string($name) ? $name : '',
                'email' => is_string($email) ? $email : '',
                'role' => $role === 'admin' ? 'admin' : 'member',
                'errors' => (object) ($request->session()->get('errors')?->getMessages() ?? []),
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

        return to_route('accounts.index', status: Response::HTTP_SEE_OTHER)
            ->with('status', 'アカウントを作成しました。');
    }

    public function update(UpdateAccountRequest $request, User $account): RedirectResponse
    {
        $attributes = $request->validated();
        $actor = $request->user();
        $passwordChanged = isset($attributes['password']);

        UpdateAccount::update($actor, $account, $attributes);

        if ($actor->is($account)) {
            if ($passwordChanged) {
                auth()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return to_route('login', status: Response::HTTP_SEE_OTHER)
                    ->with('status', 'パスワードを変更しました。新しいパスワードでログインしてください。');
            }

            if ($attributes['role'] === 'member') {
                return to_route('servers.index', status: Response::HTTP_SEE_OTHER);
            }
        }

        return to_route('accounts.index', status: Response::HTTP_SEE_OTHER)
            ->with('status', 'アカウントを更新しました。');
    }
}
