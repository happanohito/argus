<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveServerRequest;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

class ServerController extends Controller
{
    public function index(Request $request): Response
    {
        $canAdminister = $request->user()->can('administer');
        $columns = $canAdminister ? ['id', 'name', 'host', 'notes'] : ['id', 'name', 'notes'];

        return response()->view('app', [
            'page' => 'servers',
            'props' => [
                'csrfToken' => csrf_token(),
                'canAdminister' => $canAdminister,
                'servers' => Server::query()->orderBy('name')->orderBy('id')->get($columns),
                'status' => $request->session()->get('status', ''),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function create(Request $request): View
    {
        return $this->form($request);
    }

    public function edit(Request $request, Server $server): Response
    {
        $encryptedToken = $request->session()->pull("monitoring-token.{$server->id}");
        $token = is_string($encryptedToken) ? Crypt::decryptString($encryptedToken) : null;
        if ($token !== null && hash('sha256', $token) !== $server->monitoring_token_hash) {
            $token = null;
        }

        return response($this->form($request, $server, $token))->header('Cache-Control', 'no-store');
    }

    public function store(SaveServerRequest $request): RedirectResponse
    {
        Server::create($request->validated());

        return to_route('servers.index')->with('status', 'サーバーを登録しました。');
    }

    public function update(SaveServerRequest $request, Server $server): RedirectResponse
    {
        $server->update($request->validated());

        return to_route('servers.index')->with('status', 'サーバー情報を更新しました。');
    }

    public function issueMonitoringToken(Server $server): RedirectResponse
    {
        $token = bin2hex(random_bytes(32));
        $encryptedToken = Crypt::encryptString($token);
        $server->forceFill(['monitoring_token_hash' => hash('sha256', $token)])->save();

        return to_route('servers.edit', $server, 303, ['Cache-Control' => 'no-store'])
            ->withFragment('agent-settings')
            ->with("monitoring-token.{$server->id}", $encryptedToken);
    }

    private function form(Request $request, ?Server $server = null, ?string $token = null): View
    {
        $values = [];
        foreach (['name', 'host', 'notes'] as $field) {
            $value = $request->old($field, $server?->getAttribute($field));
            $values[$field] = is_string($value) ? $value : '';
        }

        return view('app', [
            'page' => 'server-form',
            'props' => [
                'csrfToken' => csrf_token(),
                'editing' => $server !== null,
                'formAction' => $server ? route('servers.update', $server, absolute: false) : route('servers.store', absolute: false),
                'values' => $values,
                'errors' => (object) ($request->session()->get('errors')?->getMessages() ?? []),
                'agentSettings' => $server === null ? null : [
                    'tokenAction' => route('servers.monitoring.token', $server, absolute: false),
                    'hasToken' => $server->monitoring_token_hash !== null,
                    'newToken' => $token,
                    'endpoint' => $request->isSecure() ? route('api.server-metrics.store', $server) : null,
                ],
            ],
        ]);
    }
}
