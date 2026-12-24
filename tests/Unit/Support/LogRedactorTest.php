<?php

namespace Tests\Unit\Support;

use App\Support\LogRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LogRedactorTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function sensitive(): array
    {
        $jwt = 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl';

        return [
            'jwt' => ["login {$jwt} failed", $jwt],
            'website token' => ['token 12|abcdefghijklmnopqrstuvwxyz0123 refused', 'abcdefghijklmnopqrstuvwxyz0123'],
            'bearer header' => ['Authorization: Bearer abc.def-123', 'abc.def-123'],
            'basic header' => ['Authorization: Basic amVhbjpodW50ZXIyMjIy', 'amVhbjpodW50'],
            'launch argument list' => ['args [--username, Steve, --accessToken, abcdef0123456789abcdef0123456789, --version]', 'abcdef0123456789'],
            'escaped json' => ['{\\"accessToken\\":\\"abcdefghij0123456789\\"}', 'abcdefghij0123456789'],
            'launch argument' => ['args --accessToken 0123456789abcdef0123 --version 1.21.1', '0123456789abcdef0123'],
            'json secret' => ['{"client_secret": "hunter two"}', 'hunter two'],
            'password assignment' => ['db password=hunter2, retry', 'hunter2'],
            'email' => ['no account for jean.dupont@example.com', 'jean.dupont@example.com'],
            'IPv4 with port' => ['Connection refused: /192.168.1.20:25565', '192.168.1.20'],
            'IPv6' => ['Connection refused: 2001:db8::8a2e:370:7334 closed', '2001:db8::8a2e:370:7334'],
            'server name with a port' => ["Can't ping jean-dupont.ddns.net:25565: Can't connect to server", 'jean-dupont'],
            'server name before its address' => ['Connection refused: jean-dupont.ddns.net/203.0.113.7:25565', 'jean-dupont'],
            'server name before an IPv6 address' => ['Connection refused: jean-dupont.ddns.net/[2001:db8:0:0:0:0:0:1]:25565', 'jean-dupont'],
            'server name without a dot' => ['Connection refused: jeanserver/192.168.1.20:25565', 'jeanserver'],
            'server name that did not resolve' => ['UnresolvedAddress: jeanserver/<unresolved>:25565', 'jeanserver'],
            'unknown host' => ['Unknown host "jean-dupont.ddns.net"', 'jean-dupont'],
            'linux home' => ['/home/jean/.local/share/arffornia/mods', 'jean'],
            'mac home' => ['/Users/jean/Library/x', 'jean'],
            'windows home with a space' => ['C:\\Users\\Jean Dupont\\AppData\\Local\\Arffornia', 'Dupont'],
            'windows home alone' => ['cannot read C:\\Users\\Jean', 'Jean'],
            'windows home with a space and no path' => ['FileNotFoundException: C:\\Users\\Jean Dupont (Access is denied)', 'Dupont'],
            'long key without a label' => ['key 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822c', '9f86d081884c7d65'],
        ];
    }

    #[DataProvider('sensitive')]
    public function test_it_removes_sensitive_values(string $line, string $value): void
    {
        $this->assertStringNotContainsString($value, LogRedactor::redact($line));
    }

    /** @return array<string, array{string}> */
    public static function useful(): array
    {
        return [
            'log time' => ['[21:00:01] [Render thread/ERROR]: boom'],
            'stack frame' => ['at net.minecraft.client.renderer.LevelRenderer.renderLevel(LevelRenderer.java:1042)'],
            'resource id' => ['Missing texture arffornia:textures/block/smelter_front.png'],
            'versions' => ['NeoForge 21.1.77 for Minecraft 1.21.1'],
            'java class path' => ['Mixin apply failed net/minecraft/world/level/block/entity/AbstractFurnaceBlockEntity2'],
        ];
    }

    #[DataProvider('useful')]
    public function test_it_keeps_what_helps_to_debug(string $line): void
    {
        $this->assertSame($line, LogRedactor::redact($line));
    }
}
