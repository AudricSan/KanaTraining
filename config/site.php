<?php

/*
 * Informations affichées dans le pied de page.
 * La version vient du fichier VERSION, écrit par le workflow de déploiement (git describe), sinon du commit
 * fourni par Vercel ; en local, elle vaut « dev ».
 */
$versionFile = base_path('VERSION');

return [
    'version' => is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : (substr((string) env('VERCEL_GIT_COMMIT_SHA'), 0, 7) ?: 'dev'),
    'repository' => 'https://github.com/AudricSan/KanaTraining',
    'issues' => 'https://github.com/AudricSan/KanaTraining/issues',
    'author_site' => 'https://audricrosier.be',
];
