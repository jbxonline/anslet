<?php

namespace Anslet\Http\Controllers;

use Anslet\Mcp\OAuth\Endpoint;
use Anslet\Mcp\OAuth\Scope;
use Anslet\Mcp\OAuth\Server;
use Anslet\Models\McpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use League\OAuth2\Server\Exception\OAuthServerException;
use Random\RandomException;
use Throwable;

final class McpOAuthController
{
    private const array METHODS = ['none', 'client_secret_post', 'client_secret_basic'];

    private const array GRANTS = ['authorization_code', 'refresh_token'];

    public function resource(): JsonResponse
    {
        return response()->json([
            'resource' => route('anslet.mcp'),
            'authorization_servers' => [route('anslet.mcp')],
            'scopes_supported' => [Scope::Connect->value],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    public function metadata(): JsonResponse
    {
        return response()->json([
            'issuer' => route('anslet.mcp'),
            'authorization_endpoint' => route('anslet.mcp.authorize'),
            'registration_endpoint' => route('anslet.mcp.register'),
            'token_endpoint' => route('anslet.mcp.token'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => self::GRANTS,
            'token_endpoint_auth_methods_supported' => self::METHODS,
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
            'scopes_supported' => [Scope::Connect->value],
        ]);
    }

    /** @throws RandomException */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->json()->all(), [
            'client_name' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/\p{C}/u'],
            'redirect_uris' => ['required', 'array', 'list', 'max:10'],
            'redirect_uris.*' => ['bail', 'required', 'string', 'max:1024', 'distinct', function ($attribute, $uri, $fail) {
                if (! Endpoint::allows($uri)) {
                    $fail('Invalid redirect URI.');
                }
            }],
            'token_endpoint_auth_method' => ['sometimes', 'string', Rule::in(self::METHODS)],
            'grant_types' => ['sometimes', 'list', 'max:2', 'contains:authorization_code'],
            'grant_types.*' => ['string', 'distinct', Rule::in(self::GRANTS)],
            'response_types' => ['sometimes', 'list', 'size:1'],
            'response_types.*' => ['string', 'in:code'],
            'scope' => ['sometimes', 'string', Rule::in([Scope::Connect->value])],
        ]);
        if (! $request->isJson() || $validator->fails()) {
            $redirect = $validator->errors()->hasAny(['redirect_uris', 'redirect_uris.*']);

            return response()->json(['error' => $redirect ? 'invalid_redirect_uri' : 'invalid_client_metadata'], 400);
        }

        $input = $validator->validated();
        $client = new McpClient;
        $client->redirect_uris = $input['redirect_uris'];
        $client->name = $input['client_name'] ?? parse_url($client->redirect_uris[0], PHP_URL_HOST);
        // RFC 7591 section 2 defaults for registrations that omit these fields.
        $client->auth_method = $input['token_endpoint_auth_method'] ?? 'client_secret_basic';
        $grants = $input['grant_types'] ?? ['authorization_code'];
        $client->refreshable = in_array('refresh_token', $grants, true);
        $credentials = [];
        if ($client->isConfidential()) {
            $secret = bin2hex(random_bytes(32));
            $client->secret_hash = hash('sha256', $secret);
            $credentials = ['client_secret' => $secret, 'client_secret_expires_at' => 0];
        }
        $client->save();

        return response()->json([
            'client_id' => $client->id,
            'client_id_issued_at' => $client->created_at->timestamp,
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => $grants,
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $client->auth_method,
            'scope' => Scope::Connect->value,
        ] + $credentials, 201)->header('Pragma', 'no-cache');
    }

    /** @throws Throwable */
    public function token(Request $request, Server $server): JsonResponse
    {
        $body = $request->request->all();
        if ($request->getContentTypeFormat() !== 'form' || array_filter($body, fn ($value) => ! is_string($value))
            || ($request->hasHeader('Authorization') && (isset($body['client_id']) || isset($body['client_secret'])))) {
            return response()->json(['error' => 'invalid_request'], 400);
        }
        if (($body['resource'] ?? null) !== route('anslet.mcp')) {
            return response()->json(['error' => 'invalid_target'], 400);
        }
        if (isset($body['scope']) && $body['scope'] !== Scope::Connect->value) {
            return response()->json(['error' => 'invalid_scope'], 400);
        }
        try {
            return response()->json($server->exchange($request))->header('Pragma', 'no-cache');
        } catch (OAuthServerException $exception) {
            $response = response()->json(['error' => $exception->getErrorType()], $exception->getHttpStatusCode());
            if ($response->getStatusCode() === 401) {
                $response->header('WWW-Authenticate', 'Basic realm="Anslet MCP"');
            }

            return $response;
        }
    }
}
