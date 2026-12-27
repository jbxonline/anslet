@use('Anslet\Models\Section')
@use('Anslet\Support\FontAwesome')
@php($defaults = ($source instanceof Section ? $source->type : $source)->appearance())
<span class="icon colored-icon" style="--icon-color: {{ $defaults['color'] }}"
      @if (in_array($chatVisibility ?? null, ['private', 'public'], true))
          role="img" aria-label="{{ ucfirst($chatVisibility) }} channel" title="{{ ucfirst($chatVisibility) }} channel"
      @else
          aria-hidden="true"
      @endif>
    {{ FontAwesome::svg(null, $defaults['icon']) }}
</span>
