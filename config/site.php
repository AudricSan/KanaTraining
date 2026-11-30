<?php

/*
 * Informations affichées dans le pied de page.
 * La version vient du fichier VERSION, écrit par le workflow de déploiement (git describe) ;
 * absent en local, elle vaut « dev ».
 */
$versionFile = base_path('VERSION');

return [
    'version' => is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : 'dev',
    'repository' => 'https://github.com/AudricSan/KanaTraining',
    'issues' => 'https://github.com/AudricSan/KanaTraining/issues',
    'author_site' => 'https://audricrosier.be',
];
