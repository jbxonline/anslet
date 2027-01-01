<?php

namespace Anslet\Http\Controllers;

use Anslet\Mcp\SectionAccess;
use Anslet\Models\McpConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class McpConnectionController
{
    public function index(Request $request): Response
    {
        abort_unless(config('anslet.mcp.enabled') === true, 404);
        $access = SectionAccess::available();
        $connections = McpConnection::ownedBy($request->user())->latest('id')->get();
        abort_if($access->isEmpty() && $connections->isEmpty(), 403);

        return response()->view('anslet::agents', compact('access', 'connections'))
            ->header('X-Frame-Options', 'DENY')
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, string $connection): RedirectResponse
    {
        abort_unless(config('anslet.mcp.enabled') === true, 404);
        McpConnection::ownedBy($request->user())->findOrFail($connection)->delete();

        return SectionAccess::showMenu()
            ? to_route('anslet.agents.index')->with('anslet.revoked', true)
            : redirect()->to(config('anslet.header.back_url'));
    }
}
