<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveServerRequest;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ServerController extends Controller
{
    public function index(Request $request): View
    {
        return $this->page($request);
    }

    public function edit(Request $request, Server $server): View
    {
        return $this->page($request, $server);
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

    public function issueMonitoringToken(Request $request, Server $server): Response
    {
        $token = bin2hex(random_bytes(32));
        $server->forceFill(['monitoring_token_hash' => hash('sha256', $token)])->save();

        return response($this->page($request, $server, $token))->header('Cache-Control', 'no-store');
    }

    private function page(Request $request, ?Server $server = null, ?string $token = null): View
    {
        $values = [];
        foreach (['name', 'host', 'notes'] as $field) {
            $value = $request->old($field, $server?->getAttribute($field));
            $values[$field] = is_string($value) ? $value : '';
        }

        return view('app', [
            'page' => 'servers',
            'props' => [
                'csrfToken' => csrf_token(),
                'canAdminister' => $request->user()->can('administer'),
                'servers' => Server::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'host', 'notes']),
                'editing' => $server !== null,
                'formAction' => $server ? route('servers.update', $server, absolute: false) : route('servers.store', absolute: false),
                'values' => $values,
                'errors' => (object) ($request->session()->get('errors')?->getMessages() ?? []),
                'status' => $request->session()->get('status', ''),
                'agentSettings' => $server === null ? null : [
                    'tokenAction' => route('servers.monitoring.token', $server, absolute: false),
                    'hasToken' => $server->monitoring_token_hash !== null,
                    'newToken' => $token,
                    'endpoint' => route('api.server-metrics.store', $server),
                    'endpointPath' => route('api.server-metrics.store', $server, absolute: false),
                ],
            ],
        ]);
    }
}
