<?php

namespace App\Support;

/**
 * Minecraft skin textures, drawn in 3D by x-ui.mc-player. Looked up by UUID when we have one: a name can change
 * hands, and the name-based renderers we used before (mc-heads.net) served stale or default skins.
 */
final class Skin
{
    public static function textureUrl(?string $uuid, string $name): string
    {
        $key = $uuid !== null && preg_match('/^[0-9a-f]{32}$/i', str_replace('-', '', $uuid)) === 1
            ? strtolower(str_replace('-', '', $uuid))
            : $name;

        return 'https://minotar.net/skin/' . rawurlencode($key);
    }
}
