<?php

// Weekly contract (spec 033): reward label and home page block.

return [
    'reward_label' => 'Orbital contract: :name',
    'eyebrow' => 'Contract of the week',
    'one_share' => 'One share is',
    'how' => 'Do it anywhere on the server. The game counts by itself, there is nothing to hand in.',
    'progress' => 'Shares done together',
    'reading' => ':current of :max',
    'players' => '{0} Nobody has started yet.|{1} :count player has helped so far.|[2,*] :count players have helped so far.',
    'covered' => 'Goal reached! It ends :date at :time (Paris time), with the reward.',
    'done' => 'Completed together',
    'done_text' => 'No share yet? One is still enough for the reward, until the next contract.',
    'reward' => 'The reward',
    'reward_lead' => 'The same for everyone, from your first share.',
    'arffs' => ':count Arffs',
    'arffs_hint' => 'coins for looks in the shop',
    'item' => ':count × :item',
    'item_hint' => 'decoration blocks',
    'xp' => ':count points',
    'xp_hint' => 'for your path, if you have picked one',
    'mine' => 'You',
    'mine_none' => 'No share yet. Your first one earns the reward.',
    'mine_some' => '{1} :count share done. Your reward comes when the contract ends, on :monday at the latest.|[2,*] :count shares done. Your reward comes when the contract ends, on :monday at the latest.',
    'mine_paid' => 'Your reward has arrived in game. Not taken yet? Type /arffornia shop claim_reward.',
    'rules' => [
        'share' => ['title' => 'It takes two', 'text' => 'One player counts for :share shares at most. Two are always enough.'],
        'evening' => ['title' => 'A step every evening', 'text' => 'Each day at :time (Paris time), up to a third of the goal is locked in. A contract lasts three evenings at least.'],
        'monday' => ['title' => 'No rush', 'text' => 'Not done by Monday? The contract stays one more week.'],
    ],
    'next' => 'Next contract: :name, from :date at :time (Paris time) if this one is complete.',
    'next_sure' => 'Next contract: :name, :date at :time (Paris time).',
    'filled' => '{1} :count contract completed together so far.|[2,*] :count contracts completed together so far.',
    'empty' => 'The next contract opens soon',
    'empty_text' => 'One small goal for the whole server, every week. Everyone who helps gets the same reward.',
];
