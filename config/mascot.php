<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mascotte (PLAN.md D25, D26)
    |--------------------------------------------------------------------------
    |
    | « mix » tire au hasard un jeu à chaque affichage, sans persistance ;
    | « kitsune » ou « tanuki » fige un des deux jeux. Toute autre valeur vaut « mix ».
    |
    */

    'mode' => env('MASCOT', 'mix'),

    // Jeux disponibles : sous-dossiers de public/assets/img/mascot/.
    'sets' => ['kitsune', 'tanuki'],

];
