<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Which purchase of the item the player confirmed giving back. */
class RefundCosmeticRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['purchase' => ['required', 'integer', 'min:1']];
    }
}
