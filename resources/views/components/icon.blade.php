@props(['name'])

<svg {{ $attributes->class(['icon']) }} aria-hidden="true" focusable="false">
  <use href="{{ asset('images/lucide.svg') }}#{{ $name }}"/>
</svg>
