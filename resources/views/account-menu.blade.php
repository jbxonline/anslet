@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Http\Middleware\EnsureCanManageRoles')
@use('Anslet\Http\Middleware\EnsureDesktopEnabled')
@use('Anslet\Mcp\SectionAccess')
@use('Anslet\Support\Profile')
@php
    $profile ??= Profile::forUser($user);
    $email = Profile::usesAnslet() ? null : ($user->email ?? null);
    $name = filled($profile->displayName) ? $profile->displayName : ($email ?? 'User');
    $avatar = $profile->avatar;
@endphp
@include('anslet::notifications')
<button type="button" class="account-trigger" popovertarget="account-menu"
        aria-label="{{ $desktop ? 'Open account menu for '.$name : 'Open account menu' }}" @if ($desktop) title="{{ $name }}" @endif>
    @include('anslet::avatar')
    @if ($desktop)
        <span class="account-name">{{ $name }}</span>
    @endif
</button>
<nav id="account-menu" popover aria-label="Account">
    <div class="account-details">
        @include('anslet::avatar')
        <div>
            <p>{{ $name }}</p>
            @if (filled($profile->handle))
                <p>{{ '@'.$profile->handle }}</p>
            @elseif (filled($email) && $email !== $name)
                <p>{{ $email }}</p>
            @endif
        </div>
    </div>
    @unless (Profile::usesAnslet())
        <a href="{{ Profile::editUrl() }}">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="7.5" r="4"/><path d="M4 21v-1a8 6 0 0 1 16 0v1Z"/>
            </svg>
            Profile
        </a>
    @endunless
    <a href="{{ route('anslet.personal.edit') }}" @if (request()->routeIs('anslet.personal.edit', 'anslet.settings.edit')) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M3 6h4m4 0h10M3 12h10m4 0h4M3 18h4m4 0h10"/>
            <circle cx="9" cy="6" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="9" cy="18" r="2"/>
        </svg>
        Settings
    </a>
    <fieldset class="theme">
        <legend>Display mode on this device</legend>
        <div>
            @foreach (['light', 'dark', 'system'] as $theme)
                <label>
                    <input type="radio" name="appearance" value="{{ $theme }}" @checked($theme === 'system')>
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        @if ($theme === 'light')
                            <circle cx="12" cy="12" r="4"/>
                            <path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>
                        @elseif ($theme === 'dark')
                            <path d="M21 13a9 9 0 0 1-10-10 9 9 0 1 0 10 10Z"/>
                        @else
                            <rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-5 0h10"/>
                        @endif
                    </svg>
                    {{ ucfirst($theme) }}
                </label>
            @endforeach
        </div>
    </fieldset>
    @unlessansletDesktop
        @if (EnsureDesktopEnabled::enabled(request()))
            <a href="{{ route('anslet.desktop.devices') }}" @if (request()->routeIs('anslet.desktop.devices')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-5 0h10"/>
                </svg>
                Connected devices
            </a>
        @endif
        @if (SectionAccess::showMenu())
            <a href="{{ route('anslet.agents.index') }}" @if (request()->routeIs('anslet.agents.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M8 7V3m8 4V3M5 7h14v4a7 7 0 0 1-14 0zM12 18v3"/>
                </svg>
                Agent connections
            </a>
        @endif
    @endansletDesktop
    @if (EnsureAdmin::allowed($user))
        <a href="{{ route('anslet.dashboard') }}" @if (request()->routeIs('anslet.dashboard')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>
            </svg>
            {{ $branding->app_title }} Dashboard
        </a>
        <a href="{{ route('anslet.branding.edit') }}" @if (request()->routeIs('anslet.branding.edit')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 3a9 9 0 1 0 0 18 2 2 0 0 0 1.6-3.2 2.4 2.4 0 0 1 1.9-3.8H18a3 3 0 0 0 3-3c0-4.4-4-8-9-8Z"/>
                <circle cx="7" cy="12" r="1"/><circle cx="10" cy="8" r="1"/><circle cx="15" cy="8" r="1"/>
            </svg>
            Branding
        </a>
        @if (EnsureCanManageRoles::allowed())
            <a href="{{ route('anslet.roles.index') }}" @if (request()->routeIs('anslet.roles.index')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M12 2 4 5v6c0 5 3 8 8 11 5-3 8-6 8-11V5Z"/>
                    <path d="m8.5 11.5 2.5 2.5 4.5-5"/>
                </svg>
                Roles
            </a>
        @endif
    @endif
    @unlessansletDesktop
        <a href="{{ url(config('anslet.header.back_url')) }}">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M20 12H4m7-7-7 7 7 7"/>
            </svg>
            Back to {{ config('app.name') }}
        </a>
    @endansletDesktop
</nav>
