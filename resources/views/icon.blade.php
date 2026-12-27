@use('Anslet\Models\Section')
@use('Anslet\Support\FontAwesome')
@php
    $itemSection = $source instanceof Section ? $source : null;
    $defaults = ($itemSection?->type ?? $source)->appearance();
    $color = FontAwesome::color($itemSection?->icon_color) ?? $defaults['color'];
@endphp
<span class="icon colored-icon" style="--icon-color: {{ $color }}"
      @if (in_array($chatVisibility ?? null, ['private', 'public'], true))
          role="img" aria-label="{{ ucfirst($chatVisibility) }} channel" title="{{ ucfirst($chatVisibility) }} channel"
      @else
          aria-hidden="true"
      @endif>
    {{ FontAwesome::svg($itemSection?->icon, $defaults['icon']) }}
</span>
