<?php

namespace Tests\Unit;

use App\Console\Commands\RefreshModCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RefreshModCatalogTest extends TestCase
{
    public static function names(): array
    {
        return [
            'loader list in brackets' => ['Curios API (Forge/NeoForge)', 'Curios API'],
            'nested loader' => ['FerriteCore ((Neo)Forge)', 'FerriteCore'],
            'dash suffix' => ['Extreme sound muffler - (Neo)Forge', 'Extreme sound muffler'],
            'exclamation suffix' => ['When Dungeons Arise - Forge!', 'When Dungeons Arise'],
            'other loaders' => ['SmartBrainLib (Forge/Fabric/Quilt)', 'SmartBrainLib'],
            'a name that only contains the word' => ['Simple Teleporters Reforged', 'Simple Teleporters Reforged'],
        ];
    }

    #[DataProvider('names')]
    public function test_display_names_drop_loader_tags(string $packName, string $expected): void
    {
        $this->assertSame($expected, RefreshModCatalog::displayName($packName));
    }
}
