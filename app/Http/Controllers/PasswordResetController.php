<?php

namespace App\Http\Controllers;

use App\Actions\ResetAccountPassword;
use App\Http\Requests\ResetPasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use SensitiveParameter;

class PasswordResetController extends Controller
{
    public function requestLink(Request $request): Response
    {
        return $this->page($request);
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['bail', 'required', 'string', 'email', 'max:255']], [
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => 'メールアドレスを正しく入力してください。',
        ]);

        if (! ResetAccountPassword::sendLink($validated['email'])) {
            return to_route('password.request')->withErrors(['request' => '再設定メールを送信できる設定がありません。']);
        }

        return to_route('password.request')->with('status', '登録済みのメールアドレスであれば、再設定リンクを送信しました。');
    }

    public function edit(Request $request, #[SensitiveParameter] string $token): Response
    {
        return $this->page($request, $token);
    }

    public function update(ResetPasswordRequest $request, #[SensitiveParameter] string $token): RedirectResponse
    {
        $credentials = $request->validated();
        $credentials['email'] = Str::lower($credentials['email']);
        $credentials['token'] = $token;

        if (ResetAccountPassword::reset($credentials) !== Password::PasswordReset) {
            return to_route('password.reset', ['token' => $token, 'email' => $credentials['email']])
                ->withErrors(['request' => 'この再設定リンクは使用できません。ログイン画面から新しいリンクを申請してください。']);
        }

        $request->session()->regenerate(true);

        return to_route('login')->with('status', 'パスワードを再設定しました。新しいパスワードでログインしてください。');
    }

    private function page(Request $request, #[SensitiveParameter] ?string $token = null): Response
    {
        $email = $request->old('email', $request->query('email', ''));

        return response()->view('app', [
            'page' => 'password-reset',
            'props' => [
                'csrfToken' => csrf_token(),
                'resetting' => $token !== null,
                'email' => is_string($email) ? $email : '',
                'formAction' => $token === null
                    ? route('password.email', absolute: false)
                    : route('password.update', ['token' => $token], absolute: false),
                'errors' => (object) ($request->session()->get('errors')?->getMessages() ?? []),
                'status' => $request->session()->get('status', ''),
            ],
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
