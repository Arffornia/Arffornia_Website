<?php

namespace App\Cosmetics;

use App\Content\PackVisibility;
use App\Economy\QuestEffort;
use App\Models\Cosmetic;
use Illuminate\Support\Facades\App;

/** The cosmetics priced in the shop, by family, with a picture only where a finished model exists. */
final class Showcase
{
    private const FAMILIES = [
        'hat' => ['hat', 'back', 'outfit'],
        'pet' => ['pet'],
        'title' => ['title', 'name_colour'],
        'trail' => ['trail'],
        'rocket' => ['rocket_livery', 'capsule_livery'],
        'machine' => ['machine_finish'],
    ];

    public function __construct(private readonly PackVisibility $visibility) {}

    /** @return array<string, list<array{id: string, slot: string, name: string, description: string, price: int, hours: int, image: string|null, for_sale: bool}>> */
    public function families(): array
    {
        $locale = App::getLocale() === 'fr' ? 'fr' : 'en';
        $priced = Cosmetic::published()->whereNotNull('price')->where('event_only', false)->orderBy('price')->orderBy('key')->get()
            ->filter(fn (Cosmetic $c) => $this->visibility->showsCosmetic($c));

        $families = [];
        foreach (self::FAMILIES as $family => $slots) {
            $families[$family] = $priced->whereIn('slot', $slots)->map(function (Cosmetic $c) use ($locale) {
                $id = substr($c->key, strrpos($c->key, '/') + 1);
                $image = "images/cosmetics/{$id}.webp";

                return [
                    'id' => $id,
                    'slot' => $c->slot,
                    'name' => $c->name[$locale],
                    'description' => $c->description[$locale],
                    'price' => (int) $c->price,
                    'hours' => QuestEffort::hours((int) $c->price),
                    'image' => is_file(public_path($image)) ? asset($image) : null,
                    'for_sale' => $c->isForSale(),
                ];
            })->values()->all();
        }

        return array_filter($families);
    }
}
