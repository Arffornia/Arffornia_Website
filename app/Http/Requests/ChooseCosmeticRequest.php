<?php

namespace App\Http\Requests;

use App\Models\Cosmetic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One slot of the signed-in player's own outfit; an empty key clears it. */
class ChooseCosmeticRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'slot' => ['required', 'string', Rule::in(Cosmetic::PLAYER_SLOTS)],
            'key' => ['present', 'nullable', 'string', 'max:128'],
        ];
    }
}
