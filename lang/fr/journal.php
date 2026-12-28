<?php

// The journal of an evening (`evening:journal`, /admin/journal): pasted in the group's chat the next day, so plain text.
return [
    'title' => 'Journal du :day',
    'day_format' => 'dddd D MMMM',
    'goals' => '{1} :count fusée partie, un objectif livré : :goals.|[2,*] :count fusées parties, une par objectif livré : :goals.',
    'goals_among' => '{1} :count fusée partie, un objectif livré : :goals.|[2,*] :count fusées parties, une par objectif livré, dont :goals.',
    'thanks' => ' Merci à :names.',
    'record' => ' C’est un record : jamais autant en une soirée.',
    'stage' => 'étape :stage ouverte par :name',
    'stage_first' => 'étape :stage ouverte par :name, une première sur le serveur',
    'contract' => 'Contrat de la semaine rempli ensemble : « :name ».',
    'first_times' => '{1} Badge gagné pour la première fois sur le serveur : :badges.|[2,*] Badges gagnés pour la première fois sur le serveur : :badges.',
    'badge' => '« :name » (:description)',
    'badge_by' => ' par :name',
    'accident' => 'Petit accident : quelqu’un est tombé de haut. On ne dira pas qui.',
    'quiet' => 'Une soirée calme, rien à raconter cette fois.',
    'next' => 'Pour la prochaine fois : :goal.',

    'invalid_time' => 'Écris la date et l’heure ainsi : 2026-12-28 20:00.',
    'invalid_length' => 'La fin doit venir après le début, :hours heures plus tard au plus.',

    'page' => [
        'title' => 'Journal d’une soirée',
        'lead' => 'Quelques phrases vraies sur la soirée, à coller dans la discussion du groupe. Rien n’est envoyé d’ici.',
        'from' => 'Début',
        'to' => 'Fin',
        'zone' => 'Heure de Paris. Sans rien changer : la soirée d’hier.',
        'show' => 'Écrire le journal',
        'copy' => 'Copier',
        'copied' => 'Copié',
        'text_in' => ['en' => 'En anglais', 'fr' => 'En français'],
    ],
];
