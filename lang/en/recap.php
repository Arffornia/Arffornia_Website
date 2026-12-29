<?php

// "While you were away" (spec 033, section 4), read in the game chat. Facts only, never what was lost.
return [
    'quote' => '“:text”',
    'and' => ' and ',
    'by' => ' Thanks to :names.',
    'team_milestones' => '{0} Your team completed :milestones.|{1} Your team completed :milestones and :count more goal.|[2,*] Your team completed :milestones and :count more goals.',
    'team_stage' => 'Your team reached stage :stage.',
    'other_stage' => ':name reached stage :stage',
    'other_team_stage' => 'team “:name” reached stage :stage',
    'other_stages' => '{0} :teams.|{1} :teams. 1 other group moved on too.|[2,*] :teams. :count other groups moved on too.',
    'a_team' => 'a team',
    'a_solo_player' => 'a solo player',
    'contract' => [
        'open' => 'Contract of the week “:name”: the server has delivered :delivered of :goal shares. Deliver one and the whole reward is yours.',
        'open_shared' => 'Contract of the week “:name”: the server has delivered :delivered of :goal shares. Yours is in, the reward is yours.',
        'completed' => 'Contract of the week “:name”: completed. A first share still earns the reward.',
        'completed_shared' => 'Contract of the week “:name”: completed, and you were part of it.',
    ],
    'next_step' => 'Next for you: “:milestone”.',
    'next_step_team' => 'Next for your team: “:milestone”.',
];
