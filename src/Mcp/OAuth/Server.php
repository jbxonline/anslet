<?php

namespace Anslet\Mcp\OAuth;

use Anslet\Models\McpConnection;
use DateInterval;
use Exception;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Throwable;

final class Server
{
    private AuthorizationServer $server;

    private Tokens $tokens;

    /** @throws Exception */
    public function __construct()
    {
        $clients = new Clients;
        $this->tokens = new Tokens;
        $key = new TokenKey;
        $this->server = new AuthorizationServer($clients, $this->tokens, $clients, $key, $key->derive('refresh'));
        $this->server->setDefaultScope(Scope::Connect->value);
        $code = new AuthCodeGrant($this->tokens, $this->tokens, new DateInterval('PT5M'));
        $this->server->enableGrantType($code, new DateInterval('PT1H'));
        $code->setEncryptionKey($key->derive('code'));
        $this->server->enableGrantType(new RefreshTokenGrant($this->tokens), new DateInterval('PT1H'));
    }

    /** @throws OAuthServerException */
    public function validate(array $query): AuthorizationRequestInterface
    {
        $request = new ServerRequest('GET', route('anslet.mcp.authorize'));

        return $this->server->validateAuthorizationRequest($request->withQueryParams($query));
    }

    public function approve(AuthorizationRequestInterface $authorization, McpConnection $connection): string
    {
        $authorization->setUser($connection);
        $authorization->setAuthorizationApproved(true);

        return $this->server->completeAuthorizationRequest($authorization, new Response)->getHeaderLine('Location')
            .'&iss='.rawurlencode(route('anslet.mcp'));
    }

    /** @throws Throwable */
    public function exchange(Request $request): array
    {
        $psr = (new ServerRequest('POST', route('anslet.mcp.token'), $request->headers->all()))
            ->withParsedBody($request->request->all());
        try {
            $response = DB::transaction(fn () => $this->server->respondToAccessTokenRequest($psr, new Response));
        } catch (OAuthServerException $exception) {
            // The failed exchange rolled back. Invalidate the entire approval on refresh token reuse.
            $this->tokens->replayed?->delete();
            throw $exception;
        }

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR) + ['scope' => Scope::Connect->value];
    }
}
