<?php

$currency = require __DIR__.'/currency.php';

// Weekly contract (spec 033): reward label and home page block, public page.

return [
    'reward_label' => 'Contrat orbital : :name',
    'eyebrow' => 'Contrat de la semaine',
    'one_share' => 'Une part, c’est',
    'how' => 'Fais-le n’importe où sur le serveur. Le jeu compte tout seul, il n’y a rien à livrer. Une seule part te donne toute la récompense.',
    'progress' => 'Parts faites ensemble',
    'reading' => ':current sur :max',
    'players' => '{0} Personne n’a encore commencé.|{1} :count joueur a déjà aidé.|[2,*] :count joueurs ont déjà aidé.',
    'covered' => 'Objectif atteint ! La récompense arrive :date à :time (heure de Paris).',
    'covered_extra' => 'Objectif atteint ! Le contrat sera validé :date à :time (heure de Paris).',
    'ends' => 'Jusqu’à :date, :time (heure de Paris). Pas fini à temps ? Une semaine de plus.',
    'ends_extra' => 'Semaine supplémentaire : fin :date à :time (heure de Paris).',
    'done' => 'Rempli ensemble',
    'done_text' => 'Pas encore de part ? Une seule donne toujours la récompense, jusqu’au prochain contrat.',
    'reward' => 'La récompense',
    'reward_lead' => 'La même pour tout le monde, dès ta première part.',
    'arffs' => ':count '.$currency['name'],
    'arffs_hint' => 'des pièces pour changer de look à la boutique',
    'item' => ':count × :item',
    'item_hint' => 'blocs de décoration',
    'xp' => ':count points',
    'xp_hint' => 'pour ta voie, si tu en as choisi une',
    'mine' => 'Toi',
    'mine_none' => 'Pas encore de part. La première te donne la récompense.',
    'mine_some' => '{1} :count part faite, la récompense est à toi.|[2,*] :count parts faites, la récompense est à toi.',
    'mine_when' => 'Elle arrive au plus tard :monday.',
    'mine_paid' => 'Ta récompense est arrivée en jeu. Pas encore prise ? Tape',
    'claim_command' => '/arffornia shop claim_reward',
    'rules' => [
        'share' => ['title' => 'L’objectif se fait à plusieurs', 'text' => 'Un joueur compte pour :share parts au plus. À deux, c’est toujours possible.'],
        'evening' => ['title' => 'Une étape chaque soir', 'text' => 'Chaque jour à :time (heure de Paris), un tiers de l’objectif au plus est validé. Un contrat dure au moins trois soirs.'],
    ],
    'next' => 'Prochain contrat : :name, à partir de :date à :time (heure de Paris) si celui-ci est rempli.',
    'next_sure' => 'Prochain contrat : :name, :date à :time (heure de Paris).',
    'filled' => '{1} :count contrat rempli ensemble jusqu’ici.|[2,*] :count contrats remplis ensemble jusqu’ici.',
    'empty' => 'Le prochain contrat ouvre bientôt',
    'empty_text' => 'Un petit objectif pour tout le serveur, chaque semaine. Tous ceux qui aident reçoivent la même récompense.',
    'archive' => [
        'title' => 'Contrats remplis',
        'lead' => 'Ce que le serveur a fait ensemble.',
        'empty' => 'Aucun contrat rempli pour l’instant. Le premier restera sur cette page.',
        'shares' => '{0,1} :count part|[2,*] :count parts',
        'players' => '{0,1} :count joueur|[2,*] :count joueurs',
        'pages' => 'Pages des contrats remplis',
        'newer' => 'Plus récents',
        'older' => 'Plus anciens',
    ],
];
