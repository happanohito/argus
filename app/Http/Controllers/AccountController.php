<?php

namespace App\Http\Controllers;

use App\Actions\CreateAccount;
use App\Http\Requests\StoreAccountRequest;
use App\Http\Requests\UpdateAccountRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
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

        try {
            DB::transaction(function () use ($account, $actor, $attributes, $passwordChanged): void {
                // Lock administrators in the same order so concurrent changes cannot remove the last one.
                $accounts = User::query()
                    ->where('is_admin', true)
                    ->orWhereKey([$actor->getKey(), $account->getKey()])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                abort_unless($accounts->get($actor->getKey())?->is_admin, 403);
                $target = $accounts->get($account->getKey());
                abort_if($target === null, 404);

                $isAdmin = $attributes['role'] === 'admin';
                if ($target->is_admin && ! $isAdmin && $accounts->where('is_admin', true)->count() === 1) {
                    throw ValidationException::withMessages(['role' => '最後の管理者は一般ユーザーに変更できません。']);
                }

                if ($target->email !== $attributes['email'] || $passwordChanged) {
                    Password::deleteToken($target);
                    $target->remember_token = Str::random(60);
                }

                $target->forceFill([
                    'name' => $attributes['name'],
                    'email' => $attributes['email'],
                    'is_admin' => $isAdmin,
                ]);

                if ($passwordChanged) {
                    $target->password = Hash::make($attributes['password']);
                    if (config('session.driver') === 'database') {
                        DB::connection(config('session.connection'))->table(config('session.table'))
                            ->where('user_id', $target->getKey())
                            ->delete();
                    }
                }

                $target->save();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'このメールアドレスはすでに使われています。']);
        }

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
