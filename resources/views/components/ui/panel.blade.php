{{-- Chamfered panel; `lines` adds the faint white-line texture. --}}
@props(['lines' => false, 'as' => 'div'])

<{{ $as }} {{ $attributes->merge(['class' => 'ui-panel' . ($lines ? ' ui-panel--lines' : '')]) }}>{{ $slot }}</{{ $as }}>
