<?php

// "While you were away" (spec 033, section 4), read in the game chat. Facts only, never what was lost.
return [
    'quote' => '« :text »',
    'and' => ' et ',
    'by' => ' Merci à :names.',
    'team_milestones' => '{0} Ton équipe a terminé :milestones.|{1} Ton équipe a terminé :milestones et :count autre objectif.|[2,*] Ton équipe a terminé :milestones et :count autres objectifs.',
    'team_stage' => 'Ton équipe a atteint l’étape :stage.',
    'other_stage' => ':name a atteint l’étape :stage',
    'other_team_stage' => 'l’équipe « :name » a atteint l’étape :stage',
    'other_stages' => '{0} :teams.|{1} :teams. :count autre groupe a aussi avancé.|[2,*] :teams. :count autres groupes ont aussi avancé.',
    'a_team' => 'une équipe',
    'a_solo_player' => 'un joueur en solo',
    'contract' => [
        'open' => 'Contrat de la semaine « :name » : le serveur a livré :delivered parts sur :goal. Livres-en une et toute la récompense est à toi.',
        'open_shared' => 'Contrat de la semaine « :name » : le serveur a livré :delivered parts sur :goal. Tu as fait ta part, la récompense est à toi.',
        'completed' => 'Contrat de la semaine « :name » : rempli. Une première part donne encore la récompense.',
        'completed_shared' => 'Contrat de la semaine « :name » : rempli, et tu y as participé.',
    ],
    'next_step' => 'Ton prochain objectif : « :milestone ».',
    'next_step_team' => 'Prochain objectif de ton équipe : « :milestone ».',
];
