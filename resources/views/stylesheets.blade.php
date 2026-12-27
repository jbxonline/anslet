<style>
    :root {
        --primary-light: {{ $branding->primary_light }};
        --primary-dark: {{ $branding->primary_dark }};
        --accent-light: {{ $branding->accent_light }};
        --accent-dark: {{ $branding->accent_dark }};
    }
    @include('anslet::styles')
    @yield('styles')
    @include('anslet::dropdowns')
    @include('anslet::form-validation')
</style>
