<?php

$currency = require __DIR__.'/currency.php';

return [
    'eyebrow' => 'Boutique',
    'title' => ucfirst($currency['name']).' et pack soutien',
    'lead' => 'Les '.$currency['name'].' n’achètent que des cosmétiques. Chaque cosmétique peut aussi se gagner en jouant : acheter est un raccourci, jamais une barrière.',
    'effort' => 'Environ :hours heures de quêtes (estimation)',
    'arffs' => ':arffs '.$currency['name'],
    'price' => ':price €',
    'vat_included' => 'TVA incluse',
    'buy' => 'Acheter',
    'login' => 'Connecte-toi pour acheter',
    'cap' => 'Les dépenses sont plafonnées à :cap € par compte et par mois civil.',
    'waiver' => 'Je demande la livraison immédiate et je comprends que je perds mon droit de rétractation une fois les '.$currency['name'].' livrés.',
    'supporter_note' => 'Achat unique : le titre Soutien, une couleur de nom dorée, le casque de chantier doré, le Chiot capsule aux couleurs du soutien (même capacité que le gratuit), un kit de décoration et 1 500 '.$currency['name'].'.',
    'history' => 'Tes achats',
    'history_empty' => 'Aucun achat pour l’instant.',
    'history_date' => 'Date',
    'history_product' => 'Produit',
    'history_amount' => 'Montant',
    'history_status' => 'État',
    'status' => [
        'paid' => 'Payé',
        'failed' => 'Échoué',
        'refunded' => 'Remboursé',
        'disputed' => 'Contesté',
        'review' => 'En vérification',
    ],
    'products' => [
        'arffs_small' => 'Petit pack '.$currency['of_name'],
        'arffs_medium' => 'Pack moyen '.$currency['of_name'],
        'arffs_large' => 'Grand pack '.$currency['of_name'],
        'supporter' => 'Pack soutien',
    ],
    'refused' => [
        'disabled' => 'Les ventes ne sont pas encore ouvertes.',
        'unknown_product' => 'Ce produit n’existe pas.',
        'waiver_required' => 'Coche la case de livraison immédiate pour continuer.',
        'no_minecraft_account' => 'Relie d’abord ton compte Minecraft.',
        'shop_locked' => 'Ta boutique est bloquée tant qu’un paiement est contesté ou que ton solde '.$currency['of_name'].' est négatif.',
        'supporter_owned' => 'Tu as déjà le pack soutien.',
        'monthly_cap' => 'Cet achat dépasserait le plafond de dépenses mensuel.',
        'unavailable' => 'Les paiements sont indisponibles pour le moment. Rien n’a été débité ; réessaie plus tard.',
    ],
    'toast' => [
        'paid' => 'Merci ! :arffs '.$currency['name'].' sont sur ton compte.',
        'pending' => 'Ton paiement est en cours de confirmation. Les '.$currency['name'].' arrivent dans un instant.',
    ],
];
