<?php

namespace App\Http\Requests;

/** The full requirement list of a milestone, sent by the in-game `/progression setrequirements` command. */
class SetGameRequirementsRequest extends JsonErrorsOnlyRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'requirements' => 'present|array',
            'requirements.*.item_id' => 'required|string',
            'requirements.*.display_name' => 'required|string',
            'requirements.*.amount' => 'required|integer|min:1',
            'requirements.*.image_path' => 'required|string',
        ];
    }
}
