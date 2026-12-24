<?php

namespace App\Console\Commands;

use App\Mods\ModCatalog;
use Illuminate\Console\Command;

/**
 * Rewrites one pack of resources/mods.json from its mod list, and the mod tags, keeping the hand-written
 * fields (name, pack_name, logo, description) of every mod already there. The other packs are left as they are.
 */
class RefreshModCatalog extends Command
{
    protected $signature = 'mods:refresh
        {pack : Pack name in Arffornia_Provisioning, for example demo-launcher}
        {modlist : Arffornia_Provisioning config/<pack>/modList.json}
        {tags : Arffornia/docs docs/specs/017-progression-model/mod-tags.json}';

    protected $description = 'Refresh the /mods catalogue from the pack mod list and the mod tags';

    public function handle(): int
    {
        $pack = json_decode(file_get_contents($this->argument('modlist')), true, 512, JSON_THROW_ON_ERROR);
        $tags = json_decode(file_get_contents($this->argument('tags')), true, 512, JSON_THROW_ON_ERROR);
        $path = resource_path(ModCatalog::PATH);
        $current = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $packNames = [];
        foreach ($pack['mods'] as $source) {
            foreach ($source as $mod) {
                $packNames[] = $mod['displayName'];
            }
        }
        $known = array_column($current['mods'], null, 'id');

        $mods = [];
        $inPack = [];
        foreach ($tags['mods'] as $id => $modTags) {
            $mod = $known[$id] ?? null;
            if ($mod === null) {
                $this->warn("{$id} is tagged but has no entry: add its name, pack_name, logo and description to ".ModCatalog::PATH);

                continue;
            }
            if (in_array($mod['pack_name'], $packNames, true)) {
                $inPack[] = $mod;
            }
            $mods[] = ['tags' => $modTags] + $mod;
        }
        usort($mods, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $used = array_column($inPack, 'pack_name');
        $others = array_values(array_unique(array_map(
            fn (string $name) => self::displayName($name),
            array_filter($packNames, fn (string $name) => ! in_array($name, $used, true)),
        )));
        usort($others, 'strcasecmp');

        $current['packs'][$this->argument('pack')] = [
            'count' => count($packNames),
            'mods' => array_column($inPack, 'id'),
            'others' => $others,
        ];
        $current['tags'] = array_keys($tags['tags']);
        $current['mods'] = array_map(fn (array $mod) => [
            'id' => $mod['id'],
            'name' => $mod['name'],
            'pack_name' => $mod['pack_name'],
            'tags' => $mod['tags'],
            'logo' => $mod['logo'],
            'description' => $mod['description'],
        ], $mods);

        file_put_contents($path, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info(sprintf('%d mods in the pack, %d tagged, %d others', count($packNames), count($inPack), count($others)));

        return self::SUCCESS;
    }

    /** Pack names carry loader tags ("Curios API (Forge/NeoForge)"); players do not need them. */
    public static function displayName(string $name): string
    {
        $name = str_ireplace('(Neo)Forge', 'NeoForge', $name);
        $name = preg_replace('/\s*[\(\[][^\)\]]*\b(neo)?forge\b[^\)\]]*[\)\]]/i', '', $name);
        $name = preg_replace('/\s*[\(\[][^\)\]]*\b(fabric|quilt|rift)\b[^\)\]]*[\)\]]/i', '', $name);
        $name = preg_replace('/\s*-\s*(neo)?forge!?$/i', '', $name);

        return trim($name);
    }
}
