<?php

// Progression graph viewer page (/progression). The component's own strings live in packages/progression-graph/src/i18n.ts.

return [
    'title' => 'Progression',
    'player_title' => 'Progression de :name',
    'loading' => 'Chargement…',
    'error' => 'Impossible de charger la progression.',
    'preview' => "Aperçu : l'arbre du 31 juillet 2026 avec des données de démonstration. Ta vraie progression arrivera avec la nouvelle API de progression.",
    'private' => 'Cette progression est privée : son propriétaire la cache.',
    'no_model' => 'Aucun arbre de progression n’est encore publié.',
    'login_cta' => 'Se connecter',
    'login_hint' => 'Connecte-toi pour suivre ta propre progression sur cet arbre.',
    'search' => 'Chercher un objectif, un objet, un mod',
    'next_title' => 'Prochains objectifs',
    'next_empty' => 'Rien de disponible pour l’instant : termine l’étape ouverte pour débloquer la suivante.',
    'privacy_public' => 'Progression publique',
    'privacy_hint' => 'Tout le monde peut voir cette progression. Désactive-la pour la montrer seulement à ton équipe.',
    'privacy_failed' => 'Le réglage n’a pas pu être enregistré. Réessaie.',
    'stats_link' => 'Statistiques',
    'embed' => [
        'no_session' => 'Ouvre cette page depuis le jeu pour voir ta progression.',
        'target_set' => 'Cibler cet objectif',
        'target_clear' => 'Ciblé : clique pour retirer',
        'target_tour' => 'Objectif ciblé. Échap pour revenir',
        'target_done' => 'Déjà fait',
        'target_locked' => 'Pas encore disponible',
        'target_pending' => 'Envoi au serveur…',
        'target_pending_next' => 'Attends quelques secondes. Dès que l’objectif est ciblé, appuie sur Échap pour revenir au jeu.',
        'target_set_next' => 'C’est ta cible. Appuie sur Échap pour revenir au jeu.',
        'target_refused' => 'Ça n’a pas marché. Clique encore sur le bouton. Si ça recommence, appuie sur Échap, puis rouvre le graphe.',
    ],
];
