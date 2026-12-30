<?php

$currency = require __DIR__.'/currency.php';

// Messages returned in API JSON bodies. The API locale comes from App\Http\Middleware\SetApiLocale
// (`?locale=`, `locale` cookie, Accept-Language, default `en`). A client that sends no locale
// (mod, proxy) gets the English lines.
// Keys are stable: treat them as message codes (a future `code` field will carry them).

return [
    'forbidden' => 'Forbidden',
    'not_found' => 'Not found.',
    'feature_off' => 'This feature is off on this site.',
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
        'milestone_added' => 'Goal added successfully.',
        'milestone_removed' => 'Goal removed successfully.',
        'reset' => 'Progression reset to a new player\'s.',
        'reset_disabled' => 'Progression reset is off on this site.',
        'reset_failed' => 'The player has no active progression to reset.',
        'reset_paths' => 'Paths, quests and path kits reset to a new player\'s; the progression is kept.',
        'target_updated' => 'Target goal updated successfully.',
        'target_update_failed' => 'Failed to update target goal.',
        'target_refused' => 'The goal cannot be targeted: it is done, unknown or not available yet.',
        'not_found' => 'Progression not found.',
        'retired' => 'This progression belongs to a team that no longer exists.',
        'no_model' => 'No progression model is published yet.',
        'draft_invalid' => 'The document does not follow the progression model schema.',
        'draft_saved' => 'Draft saved.',
        'publish_blocked' => 'The draft has errors; nothing was published.',
        'published' => 'Progression model published.',
    ],
    'stages' => [
        'unlock_exists' => 'An unlock for this item already exists for this goal.',
        'unlock_create_failed' => 'An error occurred while creating the unlock and its recipe.',
        'requirements_updated' => 'Goal requirements have been successfully updated.',
        'item_moved' => ":type ':item' moved successfully from goal :from to :to.",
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
        'unknown_milestone' => 'Goal :key does not exist in the draft.',
        'graph_exists' => 'A graph with the key :key already exists.',
        'graph_not_empty' => 'Graph :key still has goals.',
        'stage_not_empty' => 'Stage :number still has goals.',
        'link_self' => 'A goal cannot require itself.',
        'link_exists' => 'This link already exists.',
        'link_missing' => 'This link does not exist.',
        'item_exists' => ':item is already in the list.',
        'item_missing' => ':item is not in the list.',
        'unlock_locked' => 'The recipes of :item are locked to this goal: switch it out of crafting mode first, or delete it and add the other item.',
        'nothing_to_undo' => 'Nothing to undo.',
        'nothing_to_redo' => 'Nothing to redo.',
        'publish_errors' => 'The draft has errors; nothing was published.',
        'publish_needs_confirmation' => 'The draft has warnings; confirm them to publish.',
        'import_invalid' => 'The file does not follow the progression model schema (:detail).',
    ],
    'wallet' => [
        'insufficient' => 'Not enough '.$currency['name'].'.',
        'key_reused' => 'This idempotency key was already used for another change.',
    ],
    'cosmetic' => [
        'not_for_sale' => 'This cosmetic is not for sale.',
        'already_owned' => 'You already own this cosmetic.',
        'insufficient' => 'Not enough '.$currency['name'].'.',
        'offer_used' => 'This order was already used. Nothing was paid. Check the offer below before you confirm.',
        'price_changed' => 'The price has changed. Nothing was paid. Check the new price before you confirm.',
        'shop_locked' => 'Your shop is locked while your '.$currency['name'].' balance is negative.',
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
    'problem_report' => [
        'too_many' => 'Too many reports. Try again later.',
        'id_taken' => 'This report id is already used.',
        'screenshot' => 'The screenshot must be a JPEG of 512 KB at most.',
    ],
];
