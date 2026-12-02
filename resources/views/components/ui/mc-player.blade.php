{{--
    A Minecraft player drawn in CSS 3D from their skin texture: isometric and crisp at any size, pose "head" or "body".
    Each part is a cuboid of six faces cut from the texture; the geometry lives in ui.css (.ui-mc).
    resources/js/mc-skin.ts adapts old 64x32 skins and slim arms once the texture has loaded.
    Decorative: the link or text around it names the player.
--}}
@props(['uuid' => null, 'name', 'pose' => 'head'])

@php
    $texture = \App\Support\Skin::textureUrl($uuid, $name);
    $faces = '<i class="ui-mc__f"></i><i class="ui-mc__k"></i><i class="ui-mc__r"></i><i class="ui-mc__l"></i><i class="ui-mc__t"></i><i class="ui-mc__b"></i>';
    $parts = $pose === 'body' ? ['head', 'body', 'rarm', 'larm', 'rleg', 'lleg'] : ['head'];
@endphp
<span {{ $attributes->merge(['class' => 'ui-mc ui-mc--' . ($pose === 'body' ? 'body' : 'head')]) }} style="--skin: url('{{ $texture }}')" data-mc-skin="{{ $texture }}" aria-hidden="true">
    <span class="ui-mc__rig">
        @foreach ($parts as $part)
            <span class="ui-mc__box ui-mc__box--{{ $part }}">{!! $faces !!}</span><span class="ui-mc__box ui-mc__box--{{ $part }} is-outer">{!! $faces !!}</span>
        @endforeach
    </span>
</span>
