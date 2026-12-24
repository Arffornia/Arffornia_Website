<?php

// Pages légales : /legal (mentions légales), /privacy (politique de confidentialité),
// /terms (conditions générales d'utilisation). Same shape as lang/en/legal.php.

return [
    'footer' => [
        'notice' => 'Mentions légales',
        'privacy' => 'Confidentialité',
        'terms' => 'CGU',
    ],
    'contact_email' => 'arffornia@gmail.com',
    'older_crash_reports' => 'Les rapports envoyés avant l\'introduction de cette limite de 90 jours sont encore conservés.',
    'updated' => 'Dernière mise à jour : :date',

    'notice' => [
        'title' => 'Mentions légales',
        'sections' => [
            [
                'title' => 'Éditeur',
                'paragraphs' => [
                    'Ce site est édité par TheGostsniperfr, particulier non professionnel publiant sous pseudonyme, pour le serveur Minecraft communautaire Arffornia.',
                    'Directeur de la publication : TheGostsniperfr.',
                    'Contact : arffornia@gmail.com',
                ],
            ],
            [
                'title' => 'Hébergement',
                'paragraphs' => [
                    'Le site et les serveurs de jeu sont auto-hébergés par l\'éditeur, sur ses propres serveurs en France.',
                    'DNS et protection réseau : Cloudflare, Inc., 101 Townsend Street, San Francisco, CA 94107, États-Unis, https://www.cloudflare.com.',
                ],
            ],
            [
                'title' => 'Minecraft',
                'paragraphs' => [
                    'SERVICE MINECRAFT NON OFFICIEL. NON APPROUVÉ PAR MOJANG OU MICROSOFT ET SANS LIEN AVEC EUX.',
                    'Minecraft est une marque de Mojang AB. Arffornia est un serveur communautaire créé par des fans, qui respecte les Minecraft Usage Guidelines et le CLUF de Minecraft.',
                ],
            ],
            [
                'title' => 'Propriété intellectuelle',
                'paragraphs' => [
                    'Le nom Arffornia, les textes et les illustrations appartiennent à leurs auteurs. Le code source des projets Arffornia est publié sur GitHub (https://github.com/Arffornia), chaque dépôt sous la licence qu\'il indique.',
                    'Les mods utilisés sur le serveur appartiennent à leurs auteurs et sont téléchargés depuis leurs sources officielles.',
                ],
            ],
        ],
    ],

    'privacy' => [
        'title' => 'Politique de confidentialité',
        'sections' => [
            [
                'title' => 'Responsable du traitement',
                'paragraphs' => [
                    'Le responsable du traitement est l\'éditeur de ce site, TheGostsniperfr (voir les mentions légales). Pour toute question sur tes données, écris à arffornia@gmail.com.',
                ],
            ],
            [
                'title' => 'Ce que nous collectons, pourquoi et combien de temps',
                'items' => [
                    'UUID et pseudo Minecraft, résultat de la connexion Microsoft : pour créer ton compte et le lier au jeu (exécution des CGU). Conservés jusqu\'à la suppression du compte ; un compte inactif depuis 3 ans reçoit un avis de suppression.',
                    'Argent en jeu, achats, récompenses, nombre de votes, progression et équipe : pour faire fonctionner le jeu (exécution des CGU). Conservés pendant la durée de vie du compte.',
                    'Succès et badges : l\'id, le niveau, la date et la source de chaque déblocage, la progression des compteurs et ta vitrine, pour afficher ton mur de badges et ton score (exécution des CGU). Aucune position, aucun message ni texte libre n\'est enregistré avec. Conservés pendant la durée de vie du compte et supprimés avec lui ; ton profil a un bouton pour cacher tes badges.',
                    'Progression dans les tutoriels : le tutoriel et sa version, l\'étape atteinte, le temps passé sur chaque étape, si tu l\'as passée et où tu as arrêté, avec ton UUID Minecraft, pour repérer les étapes où les joueurs abandonnent et les corriger (intérêt légitime). Aucun message, aucune position ni texte libre n\'est enregistré avec. Conservée 365 jours, puis supprimée.',
                    'Signalements que tu envoies depuis le jeu : ta phrase, ton UUID Minecraft, ta position, l\'objet en main, le bloc regardé et l\'état de sa machine, l\'objectif en cours, les versions, la langue du jeu, les FPS, la mémoire, les dernières lignes d\'erreur du jeu et, seulement si tu coches la case, une capture, pour trouver et corriger le problème (intérêt légitime). Les jetons, adresses et noms de dossiers sont retirés des lignes d\'erreur. Seuls toi et les admins les lisez ; la réponse de l\'équipe est gardée avec le signalement. Conservés 90 jours, puis supprimés.',
                    'Rapports de plantage que tu choisis d\'envoyer depuis le launcher : le fichier de plantage du jeu et la fin de son journal (ils peuvent contenir des messages du chat, des pseudos, des adresses de serveur et des informations sur ton ordinateur), ton commentaire, le code de sortie, la version du launcher, l\'environnement du serveur (production ou test) et ton compte, pour trouver et corriger le plantage (intérêt légitime). Le launcher retire avant l\'envoi les jetons de connexion, ton UUID Minecraft et le chemin de ton dossier personnel. Seuls les admins lisent les fichiers ; tu peux lire ton commentaire et la réponse de l\'équipe sur le site ; ton pseudo, la ligne d\'erreur, ton commentaire, la version du launcher, l\'environnement, la date et le numéro du rapport sont aussi publiés sur le Discord de l\'équipe, où ce message reste. Conservés 90 jours, puis supprimés.:older_crash_reports',
                    'Adresse IP lors d\'un vote : pour détecter la fraude aux votes (intérêt légitime). Conservée 30 jours.',
                    'Adresse IP et navigateur de ta session sur le site : pour la sécurité et la connexion (intérêt légitime). Conservés pendant la durée de la session.',
                    'Adresse IP dans les journaux du site et des serveurs de jeu : pour la sécurité et la lutte contre les abus (intérêt légitime). Conservée 30 jours.',
                    'Messages du chat dans les journaux du jeu et le pont Discord : pour la modération (intérêt légitime). Conservés 30 jours dans les journaux.',
                    'Ta position sur la carte publique : affichée en direct uniquement, jamais enregistrée par la carte.',
                    'Jetons de connexion du launcher : stockés chiffrés sur ton ordinateur uniquement, sous ton contrôle.',
                ],
            ],
            [
                'title' => 'Destinataires',
                'paragraphs' => [
                    'Tes données restent sur les serveurs d\'Arffornia, en France, sauf le résumé des rapports de plantage publié sur notre Discord. Elles ne sont jamais vendues ni partagées à des fins publicitaires.',
                    'Microsoft traite ta connexion selon sa propre politique de confidentialité. Discord traite les messages que tu envoies sur Discord, et ce résumé, selon sa propre politique.',
                    'Certaines pages chargent encore des ressources de tiers, qui reçoivent alors ton adresse IP : Google Fonts (police), minotar.net et mineskin.eu (têtes et skins des joueurs), Discord (widget du serveur) et les hébergeurs d\'icônes de mods (CurseForge, Modrinth). Nous prévoyons de les servir depuis nos propres serveurs.',
                ],
            ],
            [
                'title' => 'Cookies',
                'paragraphs' => [
                    'Le site n\'utilise que des cookies nécessaires à son fonctionnement ; il ne demande donc pas de consentement :',
                ],
                'items' => [
                    'arffornia_website_session : te garde connecté (session).',
                    'XSRF-TOKEN : protège les formulaires contre la falsification de requêtes (session).',
                    'locale : retient la langue choisie (un an).',
                ],
            ],
            [
                'title' => 'Tes droits',
                'paragraphs' => [
                    'Conformément au RGPD, tu peux accéder à tes données, les rectifier, les supprimer et t\'opposer à leur traitement. Pour exercer ces droits, ou supprimer ton compte, écris à arffornia@gmail.com depuis une adresse que nous pouvons relier à ton compte, ou contacte un membre du staff sur Discord.',
                    'Si tu estimes que tes droits ne sont pas respectés, tu peux adresser une réclamation à la CNIL (https://www.cnil.fr).',
                ],
            ],
            [
                'title' => 'Modifications',
                'paragraphs' => [
                    'Les modifications de cette politique sont annoncées dans les actualités et sur Discord.',
                ],
            ],
        ],
    ],

    'terms' => [
        'title' => 'Conditions générales d\'utilisation',
        'rules_link' => 'Lire le règlement du serveur',
        'sections' => [
            [
                'title' => 'Objet',
                'paragraphs' => [
                    'Ces conditions s\'appliquent au site, au launcher et aux serveurs de jeu Arffornia. En créant un compte ou en rejoignant le serveur, tu les acceptes, ainsi que le règlement du serveur.',
                ],
            ],
            [
                'title' => 'Comptes',
                'items' => [
                    'Il faut un vrai compte Minecraft Java Edition et se connecter avec Microsoft.',
                    'Tu es responsable de tout ce qui est fait avec ton compte. Un compte par joueur ; prêter ou partager un compte est interdit.',
                    'Arffornia est gratuit et adapté à tous les âges. Les joueurs de moins de 15 ans doivent avoir l\'accord d\'un parent ou tuteur.',
                ],
            ],
            [
                'title' => 'Règlement du serveur',
                'paragraphs' => [
                    'Le comportement en jeu, sur le site et sur Discord suit le règlement du serveur, qui fait partie de ces conditions.',
                ],
            ],
            [
                'title' => 'Monnaie virtuelle et récompenses',
                'items' => [
                    'L\'argent en jeu, les objets de la boutique, les grades et les récompenses de vote sont virtuels. Ils n\'ont aucune valeur réelle.',
                    'Ils ne peuvent pas être achetés avec de l\'argent réel, ni vendus, échangés contre de l\'argent, remboursés ou transférés en dehors des fonctions officielles du jeu et du site.',
                    'Nous pouvons ajuster les soldes, les prix et les récompenses, par exemple pour corriger un bug ou un abus, ou au lancement d\'une nouvelle saison.',
                ],
            ],
            [
                'title' => 'Modération',
                'paragraphs' => [
                    'Le staff peut avertir, rendre muet, bannir temporairement ou définitivement un joueur, ou retirer des objets et constructions, en cas de non-respect du règlement ou de ces conditions. Tu peux contester une sanction dans le salon support du Discord.',
                ],
            ],
            [
                'title' => 'Disponibilité et responsabilité',
                'paragraphs' => [
                    'Arffornia est un projet communautaire qui tourne sur du matériel personnel. Les serveurs ne sont pas disponibles en permanence et peuvent être arrêtés, réinitialisés ou modifiés à tout moment, sans indemnisation. Nous faisons de notre mieux pour garder des sauvegardes, sans pouvoir garantir qu\'aucune progression ne sera jamais perdue.',
                ],
            ],
            [
                'title' => 'Modifications et droit applicable',
                'paragraphs' => [
                    'Les modifications de ces conditions sont annoncées dans les actualités et sur Discord ; continuer à jouer vaut acceptation. Ces conditions sont soumises au droit français.',
                ],
            ],
            [
                'title' => 'Contact',
                'paragraphs' => [
                    'Questions sur ces conditions : arffornia@gmail.com, ou le salon support du Discord.',
                ],
            ],
        ],
    ],
    'eyebrow' => 'Mentions',
];
