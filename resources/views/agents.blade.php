@extends('anslet::layout')
@use('Anslet\Mcp\Permission')

@section('title', 'Agent connections')

@section('styles')
    .agents .panel { margin-bottom: 20px }
    .agents section.panel { padding: var(--pad); gap: 10px }
    .agents .hint { margin: 4px 0 0 }
    .agents .connection { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 16px; border-top: 1px solid var(--line); padding-top: 14px; margin-top: 14px }
    .agents .connection > div { flex: 1 1 190px; min-width: 0; overflow-wrap: anywhere }
    .agents .connection button { font-size: 14px; padding: 8px 14px }
    .agents .connection ul { margin: 6px 0 0; padding-left: 18px; font-size: 14px }
@endsection

@section('content')
    <div class="section-editor agents">
        <div class="title"><h1>Agent connections</h1></div>
        @if ($access->isNotEmpty())
            <section class="panel">
                <h2>Connect an agent</h2>
                <p>In your agent, add a remote MCP server using Streamable HTTP and the URL below. Choose OAuth, sign in to Anslet and select the sections your agent can access.</p>
                <x-anslet::copy-url id="server-url" label="Server URL" :url="route('anslet.mcp')" />
            </section>
        @endif
        @if (session('anslet.revoked'))
            <p class="panel notice" role="status">Connection revoked.</p>
        @endif
        @if ($connections->isNotEmpty())
            <section class="panel">
                <h2>Your connections</h2>
                @foreach ($connections as $connection)
                    <form class="connection" method="post" action="{{ route('anslet.agents.destroy', $connection) }}">
                        @csrf
                        @method('DELETE')
                        <div>
                            <strong><bdi>{{ $connection->name }}</bdi></strong>
                            <p class="hint">{{ $connection->redirect_uri }}</p>
                            <p class="hint">{{ $connection->expires_at->isPast() ? 'Expired' : 'Expires' }} {{ $connection->expires_at->toFormattedDateString() }}
                                · {{ $connection->last_used_at ? 'Last used '.$connection->last_used_at->diffForHumans() : 'Never used' }}</p>
                            <ul>
                                @foreach ($connection->permissions as $id => $grant)
                                    @php($item = $access->get($id)?->restrictedTo($grant))
                                    <li>
                                        {{ $item?->section->name ?? 'Section unavailable' }} · {{ Permission::from($grant)->label() }}
                                        @if ($item && $item->permission->value !== $grant)
                                            (currently read only)
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <button class="danger" type="submit" aria-label="Revoke {{ $connection->name }}">Revoke</button>
                    </form>
                @endforeach
            </section>
        @endif
    </div>
@endsection
