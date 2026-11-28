# CLAUDE.md

Guide pour Claude Code (et tout agent) dans ce dépôt.

## Source de vérité

`docs/PLAN.md` fait foi : périmètre, architecture, jalons (M0 à M6) et critères d'acceptation. On ne code rien qui n'y figure pas ; tout changement de périmètre s'écrit d'abord dans le plan (section « Journal des décisions »). **Un jalon à la fois.**

L'ancien code vit dans `.legacy/` : référence fonctionnelle uniquement, jamais réutilisé tel quel. Seules les données pédagogiques (`.legacy/database/data/kana.json`, `kanji.json`) peuvent être reprises, après vérification (jalon M1).

## Pile

PHP 8.3+ (testé en 8.4), Laravel 12, MySQL/MariaDB en développement, SQLite en mémoire pour les tests. Front : Blade + JavaScript en modules ES, SCSS, Vite. Tests : PHPUnit. Interface en français (`APP_LOCALE=fr`).

## Commandes

- Installation en une commande : `composer setup` (dépendances, `.env`, clé, migrations, build front). Créer d'abord la base `kanatraining` (MySQL) ou changer `DB_CONNECTION` dans `.env`.
- Développement : `composer dev` (serveur, file d'attente, logs, Vite).
- Tests : `composer test` (ou `php artisan test`).
- Style : `vendor/bin/pint` (ajouter `--test` pour vérifier sans modifier).
- Sous XAMPP/Windows, PHP est `D:\audri\Xamp\php\php.exe` s'il n'est pas dans le PATH.

## Principes de conception (voir PLAN.md §4)

1. Une seule source de vérité pour les caractères : jeu de données versionné, validé par script, importé en base.
2. Logique métier hors des contrôleurs (scoring, tirage, SRS) : classes testables sans HTTP.
3. Le moteur d'exercice est fait de fonctions pures testables.
4. Pas de fonctionnalité sans critère d'acceptation écrit dans PLAN.md §7.
5. Aucun secret dans le dépôt : `.env` hors versionnement, `.env.example` à jour.
6. `AGENTS.md` n'est qu'un pointeur vers ce fichier.

## Règles de travail

- Commits, push et PR uniquement sur demande explicite.
- Texte d'interface et commentaires en français, avec les accents.
- Secrets dans l'historique Git : sujet gelé, à traiter avant toute publication (PLAN.md §8).
