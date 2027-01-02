@use('Anslet\Http\Middleware\EnsureAdmin')
<div class="title">
    <h1>Settings</h1>
</div>
@if (EnsureAdmin::allowed(auth()->user()))
    <nav class="forum-tabs settings-tabs" aria-label="Settings">
        <a href="{{ route('anslet.personal.edit') }}" @if (request()->routeIs('anslet.personal.edit')) aria-current="page" @endif>Personal</a>
        <a href="{{ route('anslet.settings.edit') }}" @if (request()->routeIs('anslet.settings.edit')) aria-current="page" @endif>App settings</a>
    </nav>
@endif
