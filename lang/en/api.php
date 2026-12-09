<?php

// Messages returned in API JSON bodies. The API locale comes from App\Http\Middleware\SetApiLocale
// (`?locale=`, `locale` cookie, Accept-Language, default `en`). The English lines are byte-identical to the
// former hardcoded strings: clients that send no locale (mod, proxy) see no change.
// Keys are stable: treat them as message codes (a future `code` field will carry them).

return [
    'forbidden' => 'Forbidden',
    'not_found' => 'Not found.',
    'internal_error' => 'An internal error occurred.',
    'auth' => [
        'not_authenticated' => 'Not authenticated',
        'unauthenticated' => 'Unauthenticated.',
        'failed' => 'Authentication failed. Please try again.',
        'invalid_service_credentials' => 'Invalid service account credentials',
    ],
    'achievement' => [
        'not_found' => 'Achievement not found.',
        'private' => 'This player keeps their badges private.',
    ],
    'player' => [
        'not_found' => 'Player not found.',
        'name_not_found' => 'player name not found.',
    ],
    'user' => [
        'not_found' => 'User not found',
        'create_failed' => 'Failed to create user.',
    ],
    'team' => [
        'synced' => 'Player team synced.',
        'joined' => 'Player joined team successfully.',
        'join_failed' => 'Failed to process player join.',
        'left' => 'Player left team successfully.',
        'leave_failed' => 'Failed to process player leave.',
        'disbanded' => 'Team disbanded successfully.',
        'disband_failed' => 'Failed to disband team.',
    ],
    'progression' => [
        'invalid_milestone_id' => 'Invalid milestone_id.',
        'milestone_added' => 'Milestone added successfully.',
        'milestone_removed' => 'Milestone removed successfully.',
        'target_updated' => 'Target milestone updated successfully.',
        'target_update_failed' => 'Failed to update target milestone.',
        'target_refused' => 'The milestone cannot be targeted: it is done, unknown or not available yet.',
        'not_found' => 'Progression not found.',
        'retired' => 'This progression belongs to a team that no longer exists.',
        'no_model' => 'No progression model is published yet.',
        'draft_invalid' => 'The document does not follow the progression model schema.',
        'draft_saved' => 'Draft saved.',
        'publish_blocked' => 'The draft has errors; nothing was published.',
        'published' => 'Progression model published.',
    ],
    'stages' => [
        'unlock_exists' => 'An unlock for this item already exists for this milestone.',
        'unlock_create_failed' => 'An error occurred while creating the unlock and its recipe.',
        'requirements_updated' => 'Milestone requirements have been successfully updated.',
        'item_moved' => ":type ':item' moved successfully from milestone :from to :to.",
        'item_move_failed' => 'Failed to move item. :error',
        'item_type' => [
            'unlock' => 'Unlock',
            'requirement' => 'Requirement',
        ],
    ],
    'vote' => [
        'user_not_found' => 'User not found, vote ignored.',
        'recorded' => 'Vote recorded successfully.',
    ],
    'reward' => [
        'not_found' => 'Reward not found.',
        'already_claimed' => 'Reward already claimed.',
        'not_claimable' => 'Reward cannot be claimed.',
        'too_many_slots' => 'This reward needs :slots inventory slots; the limit is :max.',
    ],
    'progression_editor' => [
        'conflict' => 'The draft changed in another tab or by another admin. Reload it.',
        'draft_closed' => 'This draft is no longer open.',
        'unknown_action' => 'Unknown editor action.',
        'unknown_version' => 'Version :version does not exist.',
        'unknown_graph' => 'Graph :key does not exist in the draft.',
        'unknown_stage' => 'Stage :number does not exist in the draft.',
        'unknown_milestone' => 'Milestone :key does not exist in the draft.',
        'graph_exists' => 'A graph with the key :key already exists.',
        'graph_not_empty' => 'Graph :key still has milestones.',
        'stage_not_empty' => 'Stage :number still has milestones.',
        'link_self' => 'A milestone cannot require itself.',
        'link_exists' => 'This link already exists.',
        'link_missing' => 'This link does not exist.',
        'item_exists' => ':item is already in the list.',
        'item_missing' => ':item is not in the list.',
        'unlock_locked' => 'The recipes of :item are locked to this milestone: switch it out of crafting mode first, or delete it and add the other item.',
        'nothing_to_undo' => 'Nothing to undo.',
        'nothing_to_redo' => 'Nothing to redo.',
        'publish_errors' => 'The draft has errors; nothing was published.',
        'publish_needs_confirmation' => 'The draft has warnings; confirm them to publish.',
        'import_invalid' => 'The file does not follow the progression model schema (:detail).',
    ],
    'wallet' => [
        'insufficient' => 'Not enough Arffs.',
        'key_reused' => 'This idempotency key was already used for another change.',
    ],
    'cosmetic' => [
        'not_for_sale' => 'This cosmetic is not for sale.',
        'already_owned' => 'You already own this cosmetic.',
        'insufficient' => 'Not enough Arffs.',
        'shop_locked' => 'Your shop is locked while your Arffs balance is negative.',
        'not_undoable' => 'This purchase can no longer be undone.',
        'not_owned' => 'You do not own this cosmetic.',
        'wrong_slot' => 'This cosmetic does not go in that slot.',
        'unknown_slot' => 'Unknown cosmetic slot.',
    ],
    'path' => [
        'cooldown' => 'You can switch path once every 24 hours.',
        'not_active' => 'This quest is not on your active path.',
        'unknown_quest' => 'Unknown quest.',
        'unknown_path' => 'Unknown path.',
        'not_started' => 'The player has not started this path.',
    ],
    'payments' => [
        'bad_signature' => 'Invalid signature.',
        'not_refundable' => 'This payment cannot be refunded.',
    ],
];
