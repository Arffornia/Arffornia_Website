<?php

return [
    'eyebrow' => 'Pour commencer',
    'title' => 'Comment jouer',
    'lead' => 'Arffornia est un serveur Minecraft moddé. On y construit des usines entre amis, étape par étape. Il te faut un compte Minecraft Java et un ordinateur.',
    'footer' => 'Comment jouer',
    'invite' => [
        'title' => 'Demander une invitation',
        'text' => 'Le serveur est en bêta privée : seuls les joueurs invités peuvent entrer. Si on t’a déjà confirmé ton invitation, passe à la suite. Sinon, envoie ton pseudo Minecraft exact à la personne qui t’invite, ou sur Discord. Attends sa réponse avant de cliquer sur Jouer, sinon le serveur te refusera l’entrée.',
        'discord' => 'Ouvrir le Discord',
    ],
    'download' => [
        'title' => 'Installer le launcher',
        'text' => 'Le launcher est le programme qui installe le jeu et tous les mods pour toi. Tu n’as rien d’autre à télécharger.',
        'windows' => 'Télécharger pour Windows',
        'linux_deb' => 'Fichier .deb',
        'linux_appimage' => 'Fichier AppImage',
        'mac_arm' => 'Mac avec puce Apple',
        'mac_intel' => 'Mac Intel',
    ],
    'windows' => [
        'title' => 'Windows',
        'why' => 'Windows affiche un avertissement, car le launcher n’est pas encore signé. C’est attendu. Voici quoi faire :',
        'steps' => [
            'Si ton navigateur bloque le fichier, ouvre la liste des téléchargements et choisis « Conserver ».',
            'Ouvre le fichier téléchargé.',
            'Si une fenêtre dit « Windows a protégé votre ordinateur », clique sur « Informations complémentaires », puis sur « Exécuter quand même ».',
        ],
    ],
    'linux' => [
        'title' => 'Linux',
        'deb' => 'Ubuntu, Debian ou Linux Mint : prends le fichier .deb et ouvre-le pour l’installer.',
        'appimage' => 'Autre distribution : prends l’AppImage. Dans les propriétés du fichier, autorise son exécution, puis ouvre-le.',
    ],
    'mac' => [
        'title' => 'Mac',
        'text' => 'macOS bloque aussi le premier lancement.',
        'link' => 'Voir les étapes pour Mac',
    ],
    'start' => [
        'title' => 'Entrer sur le serveur',
        'steps' => [
            'Ouvre le launcher et connecte-toi avec le compte Microsoft qui possède Minecraft Java.',
            'Clique sur Jouer. Le premier démarrage télécharge le jeu et les mods : il prend un moment.',
            'Dans le menu du jeu, clique sur Jouer. Le tutoriel te guide ensuite.',
        ],
    ],
    'team' => [
        'title' => 'Jouer avec un ami',
        'text' => 'L’équipe se forme en jeu, pas sur le site. Vous devez être connectés tous les deux. Une équipe partage une seule progression.',
        'steps' => [
            'Celui qui rejoint tape /tutorial, clique sur « Rejoindre un ami » et choisit son ami dans la liste.',
            'Son ami reçoit une demande à l’écran et clique sur « Accepter ».',
            'Déjà dans une autre équipe ? Quitte-la d’abord avec /ftbteams party leave.',
        ],
    ],
    'site' => [
        'title' => 'Suivre ta progression ici',
        'guest' => 'Connecte-toi au site avec le même compte Microsoft. Ton compte Minecraft est relié tout seul.',
        'linked' => 'Ton compte Minecraft :name est relié au site. Ta progression s’affichera ici dès que tu auras joué.',
        'progression' => 'Voir la progression',
    ],
];
