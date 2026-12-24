<?php

// Pages d'erreur (resources/views/errors). Courtes, sympas et adaptées à tous.
return [
    'eyebrow' => 'Erreur :code',
    'home' => "Retour à l'accueil",
    'wiki' => 'Ouvrir le guide',
    'not_found' => [
        'title' => 'Perdu dans les grottes',
        'text' => 'Nous avons fouillé tous les chunks sans trouver cette page. Elle a peut-être déménagé, ou le lien contient une faute de frappe.',
    ],
    'forbidden' => [
        'title' => 'Ce coffre est verrouillé',
        'text' => "Il faut la bonne clé pour ouvrir cette page. Connecte-toi avec un compte qui y a accès, ou reviens à l'accueil.",
    ],
    'page_expired' => [
        'title' => "Cette page s'est endormie",
        'text' => 'Elle est restée ouverte si longtemps que ta session a expiré. Recharge la page et réessaie.',
    ],
    'too_many_requests' => [
        'title' => 'Ta pioche surchauffe',
        'text' => 'Beaucoup de clics en peu de temps. Fais une petite pause et réessaie dans une minute.',
    ],
    'server_error' => [
        'title' => "Un creeper s'est glissé dans la salle des serveurs",
        'text' => 'Quelque chose a cassé de notre côté, pas du tien. Réessaie dans un instant.',
    ],
    'unavailable' => [
        'title' => 'Chantier en cours',
        'text' => 'Le site est en maintenance le temps de poser quelques blocs. Reviens dans quelques minutes.',
    ],
    'client' => [
        'title' => "Ça n'a pas marché",
        'text' => "Cette demande n'a pas pu aboutir. Reviens à l'accueil et réessaie.",
    ],
    'server' => [
        'title' => 'Le serveur a trébuché sur un bloc',
        'text' => 'Quelque chose a mal tourné de notre côté. Réessaie dans un instant.',
    ],
];
