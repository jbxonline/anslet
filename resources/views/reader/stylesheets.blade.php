@use('Anslet\Models\Branding')
@php($branding = Branding::current())
<style>
    @include('anslet::reader.host')
    .anslet {
        --accent: var(--anslet-accent, light-dark({{ $branding->accent_light }}, {{ $branding->accent_dark }}));
        --primary: var(--anslet-primary, light-dark({{ $branding->primary_light }}, {{ $branding->primary_dark }}));
        @include('anslet::reader.styles')
        @isset($sidebar)
            @include('anslet::documentation.contents')
            @include('anslet::documentation.host')
        @endisset
        @include('anslet::form-validation')
    }
</style>
