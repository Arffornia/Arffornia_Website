<?php

// "While you were away" (spec 033, section 4), read in the game chat. Facts only, never what was lost.
return [
    'quote' => '“:text”',
    'and' => ' and ',
    'by' => ' Thanks to :names.',
    'team_milestones' => '{0} Your team completed :milestones.|{1} Your team completed :milestones and :count more goal.|[2,*] Your team completed :milestones and :count more goals.',
    'team_stage' => 'Your team reached stage :stage.',
    'other_stage' => ':name reached stage :stage',
    'other_stages' => '{0} :teams.|{1} :teams. So did :count other team.|[2,*] :teams. So did :count other teams.',
    'a_team' => 'a team',
    'a_solo_player' => 'a solo player',
    'contract' => [
        'open' => 'Contract of the week “:name”: :delivered of :goal shares. One share earns the whole reward.',
        'open_shared' => 'Contract of the week “:name”: :delivered of :goal shares. Yours is in, the reward is yours.',
        'completed' => 'Contract of the week “:name”: filled. A first share still earns the reward.',
        'completed_shared' => 'Contract of the week “:name”: filled, and you were part of it.',
    ],
    'next_step' => 'Next for you: “:milestone”.',
    'next_step_team' => 'Next for your team: “:milestone”.',
];
