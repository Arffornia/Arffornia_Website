<?php

$currency = require __DIR__.'/currency.php';

// Weekly contract (spec 033): reward label and home page block, public page.

return [
    'reward_label' => 'Orbital contract: :name',
    'eyebrow' => 'Contract of the week',
    'one_share' => 'One share is',
    'how' => 'Do it anywhere on the server. The game counts by itself, there is nothing to hand in. A single share earns the whole reward.',
    'progress' => 'Shares done together',
    'reading' => ':current of :max',
    'players' => '{0} Nobody has started yet.|{1} :count player has helped so far.|[2,*] :count players have helped so far.',
    'covered' => 'Goal reached! The reward arrives :date at :time (Paris time).',
    'covered_extra' => 'Goal reached! The contract is signed off :date at :time (Paris time).',
    'ends' => 'Until :date, :time (Paris time). Not done by then? One more week.',
    'ends_extra' => 'Extra week: it ends :date at :time (Paris time).',
    'done' => 'Completed together',
    'done_text' => 'No share yet? One is still enough for the reward, until the next contract.',
    'reward' => 'The reward',
    'reward_lead' => 'The same for everyone, from your first share.',
    'arffs' => ':count '.$currency['name'],
    'arffs_hint' => $currency['name'].' for looks in the shop',
    'item' => ':count × :item',
    'item_hint' => 'decoration blocks',
    'xp' => ':count points',
    'xp_hint' => 'for your path, if you have picked one',
    'mine' => 'You',
    'mine_none' => 'No share yet. Your first one earns the reward.',
    'mine_some' => '{1} :count share done, the reward is yours.|[2,*] :count shares done, the reward is yours.',
    'mine_when' => 'It arrives on :monday at the latest.',
    'mine_paid' => 'Your reward has arrived in game. Not taken yet? Type',
    'claim_command' => '/arffornia shop claim_reward',
    'rules' => [
        'share' => ['title' => 'The goal is a group effort', 'text' => 'One player counts for :share shares at most. Two are always enough.'],
        'evening' => ['title' => 'A step every evening', 'text' => 'Each day at :time (Paris time), up to a third of the goal is locked in. A contract lasts three evenings at least.'],
    ],
    'next' => 'Next contract: :name, from :date at :time (Paris time) if this one is complete.',
    'next_sure' => 'Next contract: :name, :date at :time (Paris time).',
    'filled' => '{1} :count contract completed together so far.|[2,*] :count contracts completed together so far.',
    'empty' => 'The next contract opens soon',
    'empty_text' => 'One small goal for the whole server, every week. Everyone who helps gets the same reward.',
    'archive' => [
        'title' => 'Completed contracts',
        'lead' => 'What the server has done together.',
        'empty' => 'No contract completed yet. The first one will stay on this page.',
        'shares' => '{0,1} :count share|[2,*] :count shares',
        'players' => '{0,1} :count player|[2,*] :count players',
        'pages' => 'Pages of completed contracts',
        'newer' => 'Newer',
        'older' => 'Older',
    ],
];
