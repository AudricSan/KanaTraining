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
- **Tout vérifier avant une PR : `composer check`** (style, PHPStan, tests PHP, tests JavaScript, failles connues).
- Tests : `composer test` ; un seul fichier : `php artisan test tests/Feature/HomeTest.php` ; JavaScript : `npm test` (`tests/js/`).
- Tests sur MySQL/MariaDB : définir `DB_CONNECTION=mysql` et une base **dédiée** (`DB_DATABASE=kanatraining_test`) dans l'environnement du terminal. La base est vidée, et une base `…_restore` est créée.
- Analyse statique : `composer stan` (PHPStan niveau 5, `phpstan.neon`).
- Style : `vendor/bin/pint` corrige, `composer lint` vérifie.
- Sous XAMPP/Windows, PHP est `D:\audri\Xamp\php\php.exe` s'il n'est pas dans le PATH.

## Principes de conception (voir PLAN.md §4)

1. Une seule source de vérité pour les caractères : jeu de données versionné, validé par script, importé en base.
2. Logique métier hors des contrôleurs (scoring, tirage, SRS) : classes testables sans HTTP.
3. Le moteur d'exercice est fait de fonctions pures testables.
4. Pas de fonctionnalité sans critère d'acceptation écrit dans PLAN.md §7.
5. Aucun secret dans le dépôt : `.env` hors versionnement, `.env.example` à jour.
6. `AGENTS.md` n'est qu'un pointeur vers ce fichier.

## Branches et livraison

- `main` : production. Chaque fusion déclenche le workflow `Déploiement` (tests, build, envoi FTP). Jamais de commit direct.
- `dev` : intégration. Les branches thématiques y arrivent par PR ; une PR `dev` → `main` livre le lot.
- Branches thématiques, créées depuis `dev`, en minuscules avec un préfixe : `feat/…` (fonctionnalité), `fix/…` (correctif), `docs/…`, `ci/…` (workflows, déploiement), `chore/…`. Un sujet par branche.
- Une PR n'est fusionnée qu'avec les jobs `tests` (Pint, PHPStan, PHPUnit, tests JavaScript), `tests-mariadb` et `tests-tidb` verts ; commit de fusion, jamais de force-push sur `main` ni `dev`.
- Correctif urgent : `fix/…` depuis `main`, PR vers `main`, puis `main` fusionné dans `dev`.
- Les tags `vX.Y.Z` posés sur `main` sont de simples repères : la version du pied de page vient de `git describe`.

## Règles de travail

- Commits, push et PR uniquement sur demande explicite.
- Texte d'interface et commentaires en français, avec les accents.
- Secrets dans l'historique Git : sujet gelé, à traiter avant toute publication (PLAN.md §8).
