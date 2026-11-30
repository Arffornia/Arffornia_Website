<?php

// FAQ joueurs (/faq). Same shape as lang/en/faq.php.

return [
    'title' => 'FAQ',
    'footer' => 'FAQ',
    'entries' => [
        [
            'id' => 'mac',
            'question' => 'Peut-on jouer sur Mac ?',
            'paragraphs' => [
                'Oui. Le launcher fonctionne sur macOS 12 Monterey ou plus récent, sur Apple Silicon (M1 et suivants) comme sur les Mac Intel. Il installe Java et le modpack pour toi.',
            ],
            'steps' => [
                'Vérifie ta puce : menu Pomme > À propos de ce Mac. « Puce : Apple M… » = Apple Silicon ; « Processeur : Intel » = Intel.',
                'Télécharge le fichier correspondant dans les versions du launcher (https://github.com/Arffornia/Arffornia_Launcher_V.5.2/releases) : le .dmg « arm64 » pour Apple Silicon, le .dmg « x64 » pour Intel.',
                'Ouvre le .dmg et glisse Arffornia dans Applications.',
                'Premier lancement : ouvre Arffornia. macOS indique qu\'il ne peut pas vérifier l\'app, car Arffornia est gratuit et n\'est pas notarié par Apple. Clique sur Terminé.',
                'Ouvre Réglages Système > Confidentialité et sécurité, descends jusqu\'à « Arffornia a été bloqué », clique sur Ouvrir quand même et confirme avec ton mot de passe. À faire une seule fois par version du launcher.',
                'Connecte-toi avec Microsoft et clique sur Jouer. Le premier démarrage télécharge Java 21 pour ton Mac et environ 330 mods : il prend un moment.',
            ],
            'notes' => [
                'Mémoire : le jeu utilise jusqu\'à 8 Go. Un Mac avec 16 Go de mémoire ou plus est recommandé ; avec 8 Go, ferme les autres applications.',
                'Mises à jour : sur macOS, le launcher ne peut pas encore se mettre à jour tout seul. Quand une nouvelle version est annoncée, retélécharge-la et remplace l\'app dans Applications. Tes réglages et mondes restent dans ~/Library/Application Support/Arffornia.',
                'Shaders : Complementary et BSL fonctionnent. Les packs voxel et ray tracing demandent des fonctions graphiques que macOS n\'a pas.',
                'Un problème ? Envoie le fichier ~/Library/Application Support/Arffornia/.Arffornia_V.5.2/launcher_log.txt dans le salon support du Discord.',
            ],
        ],
    ],
    'eyebrow' => 'Aide',
    'lead' => 'Des réponses rapides aux questions des nouveaux joueurs.',
];
