@use('Anslet\Enums\SectionVisibility')
@switch($section->visibility)
    @case(SectionVisibility::Public)
        Public {{ $kind }} · Anyone can read
        @break
    @case(SectionVisibility::Registered)
        Registered users · Sign-in required
        @break
    @case(SectionVisibility::Private)
        Private {{ $kind }} · {{ $section->roles ? 'Visible to admins and selected roles' : 'Admins only' }}
        @break
    @case(SectionVisibility::Hidden)
        Hidden {{ $kind }} · Admins only
        @break
    @default
        Access managed by the host application
@endswitch
