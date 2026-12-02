<?php

namespace App\Http\Requests;

/** Moves an unlock or a requirement between milestones, sent by the in-game `/progression moveitem` command. */
class MoveMilestoneItemRequest extends JsonErrorsOnlyRequest
{
    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'from_milestone_id' => 'required|integer|exists:milestones,id',
            'to_milestone_id' => 'required|integer|exists:milestones,id|different:from_milestone_id',
            'item_id' => 'required|string',
        ];
    }
}
