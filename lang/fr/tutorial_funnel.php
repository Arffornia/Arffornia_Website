<?php

// Page entonnoir des tutoriels des statistiques admin (spec 023 Telemetry) : /admin/tutorials.

return [
    'title' => 'Entonnoir des tutoriels',
    'lead' => 'Où les joueurs abandonnent un tutoriel : une ligne par étape, dans l\'ordre où elles se jouent.',
    'empty_title' => 'Aucun événement de tutoriel pour l\'instant',
    'empty' => 'Le serveur de jeu les envoie dès qu\'un joueur commence un tutoriel.',
    'picker' => 'Tutoriel et version',
    'version' => 'version :version',
    'started' => 'Commencés',
    'started_hint' => 'Joueurs qui ont commencé cette version',
    'completed' => 'Terminés',
    'completed_hint' => ':percent de ceux qui ont commencé',
    'median_total' => 'Temps total médian',
    'median_total_hint' => 'Du début à la dernière étape',
    'skipped_tutorial' => 'Tutoriel passé',
    'skipped_tutorial_hint' => 'Ont utilisé « tout passer » dans le menu',
    'steps_title' => 'Joueurs par étape',
    'steps_hint' => 'Un joueur est compté une fois par étape. Abandon : il est parti pendant cette étape sans jamais finir.',
    'step' => 'Étape',
    'reached' => 'Atteinte',
    'share' => 'Part des joueurs',
    'median_time' => 'Temps médian',
    'skip_rate' => 'Passée',
    'quit' => 'Abandon ici',
    'retention' => 'Ces données sont conservées :days jours, puis supprimées. Elles contiennent l\'étape atteinte, le temps par étape et l\'endroit où le joueur a arrêté, avec son identifiant. Rien sur le chat ni sur les positions.',
];
