# KanaTraining

Application web d'entraînement à l'écriture japonaise : **hiragana, katakana et kanji JLPT (N5 à N1)**. Sessions courtes, retour immédiat, progression mesurée par caractère. Interface en français (anglais disponible).

> « Un caractère à la fois. »

## Fonctionnalités

- **Jeux de caractères combinables** : hiragana, katakana (base, combinaisons, dakuten), kanji JLPT.
- **3 modes d'exercice** : saisie, QCM (4 choix) et inverse.
- **Sessions** libres, de 10 ou de 20 questions, avec récapitulatif et relance sur les erreurs.
- **Statistiques par caractère** et tirage pondéré vers les caractères faibles.
- **Comptes via OAuth** (Twitch, Google, Discord) : la progression est conservée côté serveur.
- **Mode invité** : entraînement sans compte, progression en `localStorage`, importée à la création du compte.
- Thème clair/sombre, interface adaptée au mobile.

## Pile technique

| Couche   | Choix                                                  |
| -------- | ------------------------------------------------------ |
| Backend  | PHP 8.3+ (testé en 8.4), Laravel 12                    |
| Base     | MySQL/MariaDB (développement), SQLite en mémoire (tests) |
| Front    | Blade, JavaScript en modules ES, SCSS, Vite            |
| Auth     | Laravel Socialite (Twitch, Google, Discord)            |
| Tests    | PHPUnit, `node --test`, PHPStan                        |
| Hébergement | OVH mutualisé (livraison par FTP via GitHub Actions) ; bascule prévue vers Vercel et TiDB Cloud (`docs/DEPLOIEMENT.md`, section 6) |

## Prérequis

- PHP 8.3 ou plus, Composer
- Node.js 22 et npm
- MySQL/MariaDB (ou SQLite en changeant `DB_CONNECTION` dans `.env`)

## Installation

1. Créer la base MySQL `kanatraining` (ou choisir SQLite dans `.env`).
2. Lancer l'installation complète : dépendances, `.env`, clé d'application, migrations, build du front.

   ```bash
   composer setup
   ```

3. Renseigner dans `.env` les identifiants OAuth (`GOOGLE_*`, `DISCORD_*`, `TWITCH_*`) pour activer la connexion. Sans eux, le mode invité reste utilisable.
4. Importer les caractères :

   ```bash
   php artisan characters:validate
   php artisan characters:import
   ```

> Sous XAMPP/Windows, PHP est `D:\audri\Xamp\php\php.exe` s'il n'est pas dans le `PATH`.

## Commandes utiles

| Commande                          | Rôle                                                          |
| --------------------------------- | ------------------------------------------------------------- |
| `composer dev`                    | Serveur, file d'attente, logs et Vite en parallèle            |
| `composer check`                  | Tout vérifier avant une PR (style, analyse, tests, failles)   |
| `composer test`                   | Lance les tests PHPUnit                                       |
| `npm test`                        | Lance les tests JavaScript (`tests/js/`)                      |
| `composer stan`                   | Analyse statique (PHPStan)                                    |
| `vendor/bin/pint`                 | Applique le style (`--test` pour vérifier sans modifier)      |
| `npm run build`                   | Compile le front pour la production                           |
| `php artisan characters:validate` | Valide le jeu de données (doublons, comptes JLPT)             |
| `php artisan characters:import`   | Importe les caractères en base                                |
| `php artisan backup:database`     | Sauvegarde compressée de la base (rotation de 14 jours)       |
| `php artisan legal:check`         | Vérifie que les mentions légales sont renseignées             |

## Structure du dépôt

```
app/
  Console/Commands/   Import, validation, sauvegarde, mentions légales
  Http/Controllers/   Exercice, statistiques, progression, connexion
  Services/           Données de caractères, sauvegarde, comptes sociaux
database/data/        Jeu de données versionné (kana.json, kanji.json) et SOURCES.md
resources/            Vues Blade, JavaScript, SCSS
docs/                 PLAN.md, DEPLOIEMENT.md, POLICES.md (images et maquettes non versionnées)
scripts/              Tâches cron pour l'hébergement mutualisé
tests/                Tests PHPUnit
.github/workflows/    CI des tests (PR) et déploiement (fusion dans main)
.legacy/              Ancien code, référence fonctionnelle uniquement
```

## Principes de conception

1. Une seule source de vérité pour les caractères : jeu de données versionné, validé par script, importé en base.
2. Logique métier hors des contrôleurs (scoring, tirage, SRS), testable sans HTTP.
3. Moteur d'exercice fait de fonctions pures.
4. Pas de fonctionnalité sans critère d'acceptation écrit dans le plan.
5. Aucun secret dans le dépôt : `.env` hors versionnement, `.env.example` à jour.

## Documentation

- [`docs/PLAN.md`](docs/PLAN.md) : source de vérité (périmètre, architecture, jalons, journal des décisions).
- [`docs/DEPLOIEMENT.md`](docs/DEPLOIEMENT.md) : mise en production, sauvegardes et restauration.
- [`docs/POLICES.md`](docs/POLICES.md) : polices utilisées et licences.
- [`database/data/SOURCES.md`](database/data/SOURCES.md) : origine des données pédagogiques.
- [`CLAUDE.md`](CLAUDE.md) : guide pour les agents de code.

## Contribuer

Le périmètre est fixé par `docs/PLAN.md` : tout changement de périmètre s'y écrit d'abord (section « Journal des décisions »). Un jalon à la fois. Les textes d'interface et les commentaires sont en français, avec les accents.

## Licence

Code sous licence **GNU AGPL 3.0 ou ultérieure** (voir [`LICENSE`](LICENSE)). Les données et polices tierces conservent leurs licences propres, détaillées dans [`database/data/SOURCES.md`](database/data/SOURCES.md) et [`docs/POLICES.md`](docs/POLICES.md).
