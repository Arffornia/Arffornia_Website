<?php

// "While you were away" (spec 033, section 4), read in the game chat. Facts only, never what was lost.
return [
    'quote' => '« :text »',
    'and' => ' et ',
    'by' => ' Merci à :names.',
    'team_milestones' => '{0} Ton équipe a terminé :milestones.|{1} Ton équipe a terminé :milestones et :count autre jalon.|[2,*] Ton équipe a terminé :milestones et :count autres jalons.',
    'team_stage' => 'Ton équipe a atteint le palier :stage.',
    'other_stage' => ':name a atteint le palier :stage',
    'other_stages' => '{0} :teams.|{1} :teams. :count autre équipe a aussi avancé.|[2,*] :teams. :count autres équipes ont aussi avancé.',
    'a_team' => 'une équipe',
    'a_solo_player' => 'un joueur en solo',
    'contract' => [
        'open' => 'Contrat orbital « :name » : :delivered caisses sur :goal. Une seule caisse suffit pour gagner la récompense.',
        'open_shared' => 'Contrat orbital « :name » : :delivered caisses sur :goal. Tu as participé, la récompense arrive au dernier envoi.',
        'completed' => 'Contrat orbital « :name » : objectif atteint. Une caisse donne encore la récompense.',
        'completed_shared' => 'Contrat orbital « :name » : objectif atteint, ta récompense est prête.',
    ],
    'next_step' => 'Ta prochaine étape : « :milestone ».',
    'next_step_team' => 'Prochaine étape de ton équipe : « :milestone ».',
];
