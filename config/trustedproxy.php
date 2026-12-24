<?php

/*
 * Mandataires dont les en-têtes X-Forwarded-* font foi (adresse du visiteur, HTTPS).
 * Vide par défaut : sur un hébergement direct (OVH), un visiteur pourrait sinon les falsifier.
 * Sur Vercel : TRUSTED_PROXIES=* car le conteneur n'est joignable qu'à travers Vercel, qui réécrit ces en-têtes.
 */
return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
