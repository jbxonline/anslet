<?php

namespace Anslet\Http\Controllers;

use Anslet\Mcp\OAuth\Endpoint;
use Anslet\Mcp\OAuth\Scope;
use Anslet\Mcp\OAuth\Server;
use Anslet\Mcp\Permission;
use Anslet\Mcp\SectionAccess;
use Anslet\Models\McpConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use League\OAuth2\Server\Exception\OAuthServerException;
use Random\RandomException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class McpAuthorizationController
{
    public function __construct(private Server $server) {}

    /** @throws RandomException */
    public function show(Request $request): Response
    {
        $validator = Validator::make($request->query(), [
            'response_type' => ['required', 'string', 'in:code'],
            'client_id' => ['required', 'string', 'uuid'],
            'redirect_uri' => ['required', 'string', 'max:1024'],
            'state' => ['sometimes', 'string', 'max:1024'],
            'resource' => ['required', 'string'],
            'code_challenge' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{43}\z/'],
            'code_challenge_method' => ['required', 'string', 'in:S256'],
            'scope' => ['sometimes', 'string', 'in:'.Scope::Connect->value],
        ]);
        if ($validator->fails() || ! Endpoint::allows($request->query('redirect_uri'))) {
            return response()->json(['error' => 'invalid_request'], 400);
        }
        $query = $validator->validated();
        if ($query['resource'] !== route('anslet.mcp')) {
            return response()->json(['error' => 'invalid_target'], 400);
        }
        try {
            $authorization = $this->server->validate($query);
        } catch (OAuthServerException) {
            // Never send the browser to an unverified callback.
            return response()->json(['error' => 'invalid_request'], 400);
        }

        $access = SectionAccess::available();
        abort_if($access->isEmpty(), 403);
        $nonce = bin2hex(random_bytes(32));
        $pending = $request->session()->get('anslet.mcp.pending', []);
        $pending[$nonce] = [
            'owner' => McpConnection::ownerHash($request->user()),
            'expires' => now()->addMinutes(10)->timestamp,
            'query' => $query,
        ];
        $request->session()->put('anslet.mcp.pending', array_slice($pending, -5, null, true));

        return response()->view('anslet::authorize', compact('authorization', 'access', 'nonce'));
    }

    /** @throws Throwable */
    public function decide(Request $request): Response
    {
        $nonce = $request->post('nonce');
        $pending = is_string($nonce) ? ($request->session()->get('anslet.mcp.pending', [])[$nonce] ?? null) : null;
        abort_unless($pending && $pending['expires'] > now()->timestamp
            && $pending['owner'] === McpConnection::ownerHash($request->user())
            && $pending['query']['resource'] === route('anslet.mcp'), 403, 'Start a new connection from your agent.');

        // Only the decision and grant choices come from the form. Revalidate the original registration.
        try {
            $authorization = $this->server->validate($pending['query']);
        } catch (OAuthServerException) {
            return response()->json(['error' => 'invalid_request'], 400);
        }
        $key = 'anslet.mcp.pending.'.$nonce;
        if ($request->post('decision') === 'deny') {
            $request->session()->forget($key);
            $uri = $authorization->getRedirectUri();
            $parameters = ['error' => 'access_denied', 'state' => $authorization->getState(), 'iss' => route('anslet.mcp')];

            return redirect()->away($uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($parameters), 303);
        }

        abort_unless($request->post('decision') === 'allow', 400);
        $access = SectionAccess::available();
        abort_if($access->isEmpty(), 403);
        $input = $request->post();
        $permissions = array_filter((array) ($input['permissions'] ?? []), fn ($value) => $value !== null && $value !== '');
        $validator = Validator::make($input, [
            'days' => ['required', 'integer', 'in:7,30,90'],
            'permissions' => ['required', 'array'],
        ])->after(function ($validator) use ($access, $permissions) {
            if (! $permissions) {
                $validator->errors()->add('permissions', 'Choose access for at least one section.');
            }
            foreach ($permissions as $id => $value) {
                $permission = is_string($value) ? Permission::tryFrom($value) : null;
                if (! $permission || ! $access->get($id)?->permission->allows($permission)) {
                    $validator->errors()->add('permissions', 'Choose a permitted access level for each section.');
                    break;
                }
            }
        });
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $messages = $validator->errors();

            return response()->view('anslet::authorize', compact('authorization', 'access', 'nonce', 'input', 'messages'), 422);
        }

        $url = DB::transaction(function () use ($request, $authorization, $permissions, $input) {
            $connection = McpConnection::approve($request->user(), $authorization, $permissions, (int) $input['days']);

            return $this->server->approve($authorization, $connection);
        });
        $request->session()->forget($key);

        return redirect()->away($url, 303);
    }
}
