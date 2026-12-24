<?php

// Weekly contract (spec 033): reward label and home page block.

return [
    'reward_label' => 'Contrat orbital : :name',
    'eyebrow' => 'Contrat de la semaine',
    'one_share' => 'Une part, c’est',
    'how' => 'Fais-le n’importe où sur le serveur. Le jeu compte tout seul, il n’y a rien à livrer.',
    'progress' => 'Parts faites ensemble',
    'reading' => ':current sur :max',
    'players' => '{0} Personne n’a encore commencé.|{1} :count joueur a déjà aidé.|[2,*] :count joueurs ont déjà aidé.',
    'covered' => 'Objectif atteint ! Fin :date à :time (heure de Paris), avec la récompense.',
    'done' => 'Rempli ensemble',
    'done_text' => 'Pas encore de part ? Une seule donne toujours la récompense, jusqu’au prochain contrat.',
    'reward' => 'La récompense',
    'reward_lead' => 'La même pour tout le monde, dès ta première part.',
    'arffs' => ':count Arffs',
    'arffs_hint' => 'des pièces pour changer de look à la boutique',
    'item' => ':count × :item',
    'item_hint' => 'blocs de décoration',
    'xp' => ':count points',
    'xp_hint' => 'pour ta voie, si tu en as choisi une',
    'mine' => 'Toi',
    'mine_none' => 'Pas encore de part. La première te donne la récompense.',
    'mine_some' => '{1} :count part faite. Ta récompense arrive à la fin du contrat, au plus tard :monday.|[2,*] :count parts faites. Ta récompense arrive à la fin du contrat, au plus tard :monday.',
    'mine_paid' => 'Ta récompense est arrivée en jeu. Pas encore prise ? Tape /arffornia shop claim_reward.',
    'rules' => [
        'share' => ['title' => 'Il faut être deux', 'text' => 'Un joueur compte pour :share parts au plus. À deux, c’est toujours possible.'],
        'evening' => ['title' => 'Une étape chaque soir', 'text' => 'Chaque jour à :time (heure de Paris), un tiers de l’objectif au plus est validé. Un contrat dure au moins trois soirs.'],
        'monday' => ['title' => 'Rien ne presse', 'text' => 'Pas fini lundi ? Le contrat reste une semaine de plus.'],
    ],
    'next' => 'Prochain contrat : :name, à partir de :date à :time (heure de Paris) si celui-ci est rempli.',
    'next_sure' => 'Prochain contrat : :name, :date à :time (heure de Paris).',
    'filled' => '{1} :count contrat rempli ensemble jusqu’ici.|[2,*] :count contrats remplis ensemble jusqu’ici.',
    'empty' => 'Le prochain contrat ouvre bientôt',
    'empty_text' => 'Un petit objectif pour tout le serveur, chaque semaine. Tous ceux qui aident reçoivent la même récompense.',
];
