<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** An unlock and its custom recipe, sent by the in-game `/progression addunlock` command. */
class StoreGameUnlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'item_id' => 'required|string|max:255',
            'display_name' => 'required|string|max:255',
            'image_path' => 'required|string|max:255',
            'recipes_to_ban' => 'present|array',
            'recipes_to_ban.*' => 'string|distinct',
            'ingredients' => 'required|array',
            'result' => 'required|array',
            'machine' => 'nullable|string|max:191',
            'energy' => 'nullable|integer|min:0',
            'time' => 'nullable|integer|min:0',
        ];
    }
}
