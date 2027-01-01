@extends('anslet::layout')
@use('Anslet\Mcp\Permission')
@use('Anslet\Support\Profile')

@section('title', 'Connect an agent')

@section('styles')
    .agents .hint { margin: 4px 0 0 }
    .agents .client { padding: 14px; background: var(--subtle); border-radius: 8px; overflow-wrap: anywhere }
    .agents .client code { display: block; margin-top: 4px; font-size: 14px }
    .agents .grant { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 16px; border-top: 1px solid var(--line); padding-top: 14px; margin-top: 14px }
    .agents .grant label { flex: 1 1 190px; min-width: 0; overflow-wrap: anywhere }
    .agents .grant select { flex: 1 1 170px; min-width: 0; margin: 0 }
    .agents .grant small { display: block; font-size: 13px; color: var(--muted); font-weight: 400 }
@endsection

@section('content')
    <div class="section-editor agents">
        <div class="title"><h1>Connect an agent</h1></div>
        <form class="panel profile-editor" method="post" action="{{ route('anslet.mcp.decide') }}">
            @csrf
            <input type="hidden" name="nonce" value="{{ $nonce }}">
            <div class="client">
                <strong><bdi>{{ $authorization->getClient()->getName() }}</bdi></strong> wants access to Anslet.
                @php($profile = Profile::forUser(auth()->user()))
                <p>Signed in as <bdi>{{ Profile::usesAnslet() ? $profile->label() : (auth()->user()->email ?? $profile->label()) }}</bdi></p>
                <p class="hint">Anyone can register an agent name. Only continue if you started this connection and trust the return address.</p>
                <code dir="ltr">{{ $authorization->getRedirectUri() }}</code>
            </div>
            <p class="hint">Your current permissions always apply. You can revoke access in Agent connections.</p>
            <label for="days">Connection lifetime</label>
            <select id="days" name="days">
                @foreach ([7, 30, 90] as $days)
                    <option value="{{ $days }}" @selected(($input['days'] ?? 30) == $days)>{{ $days }} days</option>
                @endforeach
            </select>
            <x-anslet::form-error name="days" :message="isset($messages) ? $messages->first('days') : ''" />
            <fieldset>
                <legend>Section access</legend>
                <p class="hint"><strong>Read only</strong> includes published articles and FAQs or private tickets you can see as staff.</p>
                @if ($access->contains('permission', Permission::WriteArticles))
                    <p class="hint"><strong>Write articles</strong> adds access to read, create and edit drafts you manage. You publish them in Anslet.</p>
                @endif
                @if ($access->contains('permission', Permission::RespondToTickets))
                    <p class="hint"><strong>Respond to tickets</strong> lets the agent reply as you on open tickets assigned to you. Customers see these replies.</p>
                @endif
                <x-anslet::form-error name="permissions" :message="isset($messages) ? $messages->first('permissions') : ''" />
                @foreach ($access as $id => $item)
                    <div class="grant">
                        <label for="access-{{ $id }}">{{ $item->section->name }}
                            <small>{{ $item->section->type->label() }} · /{{ $item->section->route_path }}</small>
                        </label>
                        <select id="access-{{ $id }}" name="permissions[{{ $id }}]">
                            <option value="">No access</option>
                            @foreach ($item->permission->options() as $permission)
                                <option value="{{ $permission->value }}" @selected(($input['permissions'][$id] ?? null) === $permission->value)>{{ $permission->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </fieldset>
            <div class="form-actions">
                <button type="submit" name="decision" value="deny" class="button secondary" formnovalidate>Deny</button>
                <button type="submit" name="decision" value="allow">Allow access</button>
            </div>
        </form>
    </div>
@endsection
