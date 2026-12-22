<?php

// "While you were away" (spec 033, section 4), read in the game chat. Facts only, never what was lost.
return [
    'quote' => '“:text”',
    'and' => ' and ',
    'by' => ' Thanks to :names.',
    'team_milestones' => '{0} Your team completed :milestones.|{1} Your team completed :milestones and :count more milestone.|[2,*] Your team completed :milestones and :count more milestones.',
    'team_stage' => 'Your team reached stage :stage.',
    'other_stage' => ':name reached stage :stage',
    'other_stages' => '{0} :teams.|{1} :teams. So did :count other team.|[2,*] :teams. So did :count other teams.',
    'a_team' => 'a team',
    'a_solo_player' => 'a solo player',
    'contract' => [
        'open' => 'Orbital contract “:name”: :delivered of :goal crates. One crate is enough to earn the reward.',
        'open_shared' => 'Orbital contract “:name”: :delivered of :goal crates. Yours is in, the reward comes with the last lift.',
        'completed' => 'Orbital contract “:name”: goal reached. One crate still earns the reward.',
        'completed_shared' => 'Orbital contract “:name”: goal reached, your reward is ready.',
    ],
    'next_step' => 'Next for you: “:milestone”.',
    'next_step_team' => 'Next for your team: “:milestone”.',
];
