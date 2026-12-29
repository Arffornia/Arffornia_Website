<?php

namespace App\Http\Controllers;

use App\Cosmetics\Closet;
use App\Cosmetics\CosmeticRefused;
use App\Cosmetics\Wardrobe;
use App\Http\Requests\ChooseCosmeticRequest;
use App\Models\Cosmetic;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The signed-in player's own wardrobe. No route names a player, so nobody can change someone else's outfit. */
class WardrobeController extends Controller
{
    public function show(Request $request, Closet $closet): View
    {
        $notDrawn = array_diff(Cosmetic::PLAYER_SLOTS, config('shop.cosmetic_slots_shown_in_game'));

        return view('pages.wardrobe', [
            'player' => $request->user(),
            'closet' => $closet->of($request->user()),
            'isAnythingDrawn' => count($notDrawn) < count(Cosmetic::PLAYER_SLOTS),
            'isAllDrawn' => $notDrawn === [],
        ]);
    }

    public function update(ChooseCosmeticRequest $request, Wardrobe $wardrobe): RedirectResponse
    {
        ['slot' => $slot, 'key' => $key] = $request->validated();

        try {
            $wardrobe->equip($request->user(), $slot, $key);
            Toast::success($key === null ? __('wardrobe.saved_nothing', ['slot' => __("wardrobe.slots.$slot")]) : $this->chosenMessage($key));
        } catch (CosmeticRefused $e) {
            Toast::error($e->playerMessage());
        }

        return redirect()->to(route('wardrobe').'#slot-'.$slot);
    }

    private function chosenMessage(string $key): string
    {
        $cosmetic = Cosmetic::findOrFail($key);
        $name = $cosmetic->name[app()->getLocale() === 'fr' ? 'fr' : 'en'];

        return __($cosmetic->isDrawnInGame() ? 'wardrobe.saved' : 'wardrobe.saved_not_drawn', ['name' => $name]);
    }
}
