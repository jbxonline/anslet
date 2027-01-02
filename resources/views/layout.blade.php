@use('Anslet\Enums\SectionNavigation')
@use('Anslet\Models\Branding')
@use('Anslet\Models\Section')
@use('Anslet\Models\UserSettings')
@use('Anslet\Support\Realtime')
@use('Illuminate\Support\Facades\Blade')
@php
    $branding ??= Branding::current();
    $userTheme ??= UserSettings::themeFor(auth()->user());
    $current = request()->route('section');
    $desktop = Blade::check('ansletDesktop');
    $navigation ??= !$desktop && $current instanceof Section && !request()->routeIs('anslet.sections.edit', 'anslet.webhooks.*')
        ? $current->navigation : SectionNavigation::Full;
@endphp
<!doctype html>
<html lang="en" data-navigation="{{ $navigation->value }}" data-theme="{{ $userTheme }}" @ansletDesktop class="desktop" @endansletDesktop>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $branding->app_title }}</title>
    @include('anslet::header-script')
    @include('anslet::form-script')
    @include('anslet::stylesheets')
    @stack('head')
</head>
<body>
@unless ($desktop)
    <header class="bar">
        <div class="brand">
            @include('anslet::logo')
            <span>{{ $branding->app_title }}</span>
        </div>
        @auth
            @include('anslet::account-menu', ['user' => auth()->user()])
        @else
            @if (Route::has('login'))
                <a href="{{ route('login') }}">Sign in</a>
            @endif
        @endauth
    </header>
@endunless

<a class="skip-link" href="#content">Skip to content</a>
@if ($desktop)
    <aside class="desktop-sidebar">
        @if ($navigation !== SectionNavigation::Hidden)
            @include('anslet::desktop.menu-toggle')
            @include('anslet::section-menu', ['collapsed' => false])
        @endif
        <footer class="desktop-account">
            @include('anslet::account-menu', ['user' => auth()->user()])
        </footer>
    </aside>
@elseif ($navigation !== SectionNavigation::Hidden)
    @include('anslet::section-menu', ['collapsed' => $navigation === SectionNavigation::Collapsed])
@endif
@yield('sidebar')

<main id="content" tabindex="-1">
    @yield('content')
</main>
@if ($realtime ?? false)
    @include('anslet::channel.realtime', ['connection' => Realtime::options()])
@endif
</body>
</html>
