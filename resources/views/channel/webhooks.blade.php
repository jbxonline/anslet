@extends('anslet::layout')
@use('Anslet\Support\FontAwesome')

@section('title', 'Incoming webhooks')

@section('styles')
    .webhooks .panel { margin-top: 20px }
    .webhooks section.panel { padding: var(--pad); gap: 10px }
    .webhooks .hint { margin-top: 5px }
    .webhooks .sender { display: flex; align-items: center; gap: 12px; border-top: 1px solid var(--line); padding-top: 12px; margin-top: 6px }
    .webhooks .sender div { flex: 1; min-width: 0 }
    .webhooks .sender .hint { margin: 0; font-size: 13px }
    .webhooks .sender a, .webhooks details button { padding: 7px 12px; font-size: 14px }
    .webhooks .issued { border-color: var(--accent) }
    .webhooks .form-actions, .webhooks .breadcrumbs { flex-wrap: wrap }
    .webhooks summary { cursor: pointer; font-weight: 600 }
    .webhooks details + details { padding-top: 12px; border-top: 1px solid var(--line) }
    .webhooks details button { margin-top: 12px; width: auto }
    .webhooks .revoke { color: var(--danger) }
@endsection

@section('content')
    @php
        $enabled = $section->channelSettings->allow_system;
        $index = route('anslet.webhooks.index', $section);
        $settings = route('anslet.sections.edit', $section);
        $name = old('name', $webhook?->name);
    @endphp
    <div class="section-editor webhooks">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ $settings }}">#{{ $section->name }} settings</a>
            @if ($webhook)
                <span aria-hidden="true">/</span>
                <a href="{{ $index }}">Incoming webhooks</a>
            @endif
        </nav>
        <div class="title"><h1>{{ $webhook ? 'Manage webhook' : 'Incoming webhooks' }}</h1></div>
        @if (! $enabled)
            <section class="panel">
                <h2>Webhooks paused</h2>
                <p>Turn on <strong>Accept system messages</strong> in <a href="{{ $settings }}">channel settings</a> and save to receive updates or create a new URL.</p>
            </section>
        @elseif (! $webhook)
            <p>Give each app its own URL to post updates to <strong>#{{ $section->name }}</strong>. Choose the Slack incoming webhook option in the app. No Slack account is needed.</p>
            <p class="hint">@include('anslet::sections.audience-label', ['kind' => 'channel'])</p>
        @endif

        @if (! $webhook)
            @if ($issued)
                <section class="panel issued">
                    <x-anslet::copy-url id="webhook-url" :label="'Webhook URL for '.$issued->name" :url="$url" />
                    <p role="status"><strong>Copy this URL now.</strong> It’s only shown once. Anyone with it can post to this channel.</p>
                </section>
            @elseif (session('anslet.webhookStatus'))
                <p class="panel notice" role="status">{{ session('anslet.webhookStatus') }}</p>
            @endif
            @if ($webhooks->isNotEmpty())
                <section class="panel">
                    <h2>Connected apps</h2>
                    @foreach ($webhooks as $connection)
                        <div class="sender">
                            <span class="icon">{{ FontAwesome::svg($connection->icon, 'plug', $connection->icon_color) }}</span>
                            <div>
                                <strong><bdi>{{ $connection->name }}</bdi></strong>
                                <p class="hint">
                                    @if ($connection->last_used_at)
                                        Last used <time datetime="{{ $connection->last_used_at->toAtomString() }}" title="{{ $connection->last_used_at->toDayDateTimeString() }}">{{ $connection->last_used_at->diffForHumans() }}</time>
                                    @else
                                        Never used
                                    @endif
                                </p>
                            </div>
                            <a class="button secondary" href="{{ route('anslet.webhooks.edit', [$section, $connection]) }}" aria-label="Manage {{ $connection->name }}">Manage</a>
                        </div>
                    @endforeach
                </section>
            @endif
        @endif

        @if ($enabled || $webhook)
            <form class="panel" method="post" action="{{ $webhook ? route('anslet.webhooks.update', [$section, $webhook]) : route('anslet.webhooks.store', $section) }}">
                @csrf
                @if ($webhook)
                    @method('PUT')
                @endif
                <h2>{{ $webhook ? 'Sender details' : 'New webhook' }}</h2>
                <label for="name">Sender name</label>
                <input type="text" id="name" name="name" maxlength="100" required placeholder="Server Monitoring"
                       value="{{ is_string($name) ? $name : '' }}" aria-describedby="sender-help @error('name') name-error @enderror"
                       @error('name') aria-invalid="true" @enderror>
                <x-anslet::form-error name="name" />
                <p class="hint" id="sender-help">Readers will see this name and icon on new updates.</p>
                <x-anslet::icon-picker class="section-appearance" :defaults="['' => ['icon' => 'plug']]"
                                       :value="old('icon', $webhook?->icon)" :color="old('icon_color', $webhook?->icon_color)" />
                <div class="form-actions">
                    @if ($webhook)
                        <a href="{{ $index }}">Cancel</a>
                    @endif
                    <button type="submit">{{ $webhook ? 'Save changes' : 'Create webhook' }}</button>
                </div>
            </form>
        @endif

        @if ($webhook)
            <section class="panel">
                @if ($enabled)
                    <details>
                        <summary>Regenerate URL</summary>
                        <form method="post" action="{{ route('anslet.webhooks.regenerate', [$section, $webhook]) }}">
                            @csrf
                            <p class="hint">The current URL for {{ $webhook->name }} will stop working immediately. Update the sending app with the new URL.</p>
                            <button class="button secondary" type="submit">Generate new URL</button>
                        </form>
                    </details>
                @endif
                <details>
                    <summary class="revoke">Revoke webhook</summary>
                    <form method="post" action="{{ route('anslet.webhooks.destroy', [$section, $webhook]) }}">
                        @csrf
                        @method('DELETE')
                        <p class="hint">Permanently disconnect {{ $webhook->name }} from this channel. Earlier posts will stay visible.</p>
                        <button class="danger" type="submit">Confirm revocation</button>
                    </form>
                </details>
            </section>
        @endif
    </div>
@endsection
