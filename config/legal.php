<?php

/*
 * Mentions légales : renseignées par .env (LEGAL_*), jamais dans le dépôt public.
 * `php artisan legal:check` liste les valeurs manquantes.
 */
return [
    'publisher' => [
        'name' => env('LEGAL_PUBLISHER_NAME') ?: '',
        'address' => env('LEGAL_PUBLISHER_ADDRESS') ?: '',
    ],
    'contact' => [
        // La page de contact, si elle est renseignée, s'affiche à la place de l'e-mail.
        'url' => env('LEGAL_CONTACT_URL') ?: '',
        'email' => env('LEGAL_CONTACT_EMAIL') ?: '',
    ],
    'host' => [
        'name' => env('LEGAL_HOST_NAME') ?: 'OVH SAS',
        'address' => env('LEGAL_HOST_ADDRESS') ?: '2 rue Kellermann, 59100 Roubaix, France',
    ],
];
