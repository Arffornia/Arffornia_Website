<?php

// Pages d'erreur (resources/views/errors). Courtes, sympas et adaptées à tous.
return [
    'eyebrow' => 'Erreur :code',
    'home' => "Retour à l'accueil",
    'wiki' => 'Ouvrir le wiki',
    'not_found' => [
        'title' => 'Perdu dans les grottes',
        'text' => "Nous avons fouillé tous les chunks sans trouver cette page. Elle a peut-être déménagé, ou le lien contient une faute de frappe.",
    ],
    'forbidden' => [
        'title' => 'Ce coffre est verrouillé',
        'text' => "Il faut la bonne clé pour ouvrir cette page. Connectez-vous avec un compte qui y a accès, ou revenez à l'accueil.",
    ],
    'page_expired' => [
        'title' => "Cette page s'est endormie",
        'text' => 'Elle est restée ouverte si longtemps que votre session a expiré. Rechargez la page et réessayez.',
    ],
    'too_many_requests' => [
        'title' => 'Votre pioche surchauffe',
        'text' => 'Beaucoup de clics en peu de temps. Faites une petite pause et réessayez dans une minute.',
    ],
    'server_error' => [
        'title' => "Un creeper s'est glissé dans la salle des serveurs",
        'text' => 'Quelque chose a cassé de notre côté, pas du vôtre. Réessayez dans un instant.',
    ],
    'unavailable' => [
        'title' => 'Chantier en cours',
        'text' => 'Le site est en maintenance le temps de poser quelques blocs. Revenez dans quelques minutes.',
    ],
    'client' => [
        'title' => "Ça n'a pas marché",
        'text' => "Cette demande n'a pas pu aboutir. Revenez à l'accueil et réessayez.",
    ],
    'server' => [
        'title' => 'Le serveur a trébuché sur un bloc',
        'text' => 'Quelque chose a mal tourné de notre côté. Réessayez dans un instant.',
    ],
];
