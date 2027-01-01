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
    .agents code { display: block; padding: 10px; background: var(--subtle); border-radius: 8px; overflow-wrap: anywhere; user-select: all; font-size: 14px }
    .agents .credential { display: flex; align-items: center; justify-content: space-between }
    .agents .credential button { font-size: 13px; padding: 5px 12px }
@endsection

@section('content')
    <div class="section-editor agents">
        <div class="title"><h1>Agent connections</h1></div>
        @if ($access->isNotEmpty())
            <section class="panel">
                <h2>Connect an agent</h2>
                <p>In your agent, add a remote MCP server using Streamable HTTP and the URL below. Choose OAuth, sign in to Anslet and select the sections your agent can access.</p>
                <div class="credential">
                    <strong>Server URL</strong>
                    <button type="button" class="button secondary" data-copy="server-url" aria-live="polite" hidden>Copy URL</button>
                </div>
                <code id="server-url">{{ route('anslet.mcp') }}</code>
            </section>
            <script>
                if (navigator.clipboard) {
                    document.querySelectorAll('.agents [data-copy]').forEach(button => {
                        button.hidden = false;
                        const label = button.textContent;
                        button.addEventListener('click', async () => {
                            try {
                                await navigator.clipboard.writeText(document.getElementById(button.dataset.copy).textContent);
                                button.textContent = 'Copied';
                            } catch {
                                button.textContent = 'Select and copy manually';
                            }
                            setTimeout(() => button.textContent = label, 2500);
                        });
                    });
                }
            </script>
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
