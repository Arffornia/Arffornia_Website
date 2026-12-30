<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The offer the player confirmed: compared with the live one, never used as the amount to charge. */
class BuyCosmeticRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'price' => ['required', 'integer', 'min:0'],
            'purchase' => ['required', 'integer', 'min:1'],
        ];
    }
}
