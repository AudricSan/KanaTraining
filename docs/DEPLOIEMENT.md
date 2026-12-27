# Déploiement — KanaTraining (M6)

> L'hébergement OVH expire le 01/01/2027. La cible est Vercel + TiDB Cloud : voir la section 6. Les sections 1 à 4 valent jusqu'à la bascule.

Spécification : décision D17 de `PLAN.md`. Hébergement : OVH **Perso** (mutualisé, sans SSH), site `https://kana.audricrosier.be`.

## 1. Une seule fois — côté OVH

1. **Multisite** : régler leur `kana/public`.
2. **PHP** : version 8.3 ou plus (8.4 si disponible), moteur FPM, pour le site et pour les tâches cron.
3. **Base** : créer une base MySQL dédiée (ne pas réutiliser celle d'un autre site). Noter hôte, nom, utilisateur, mot de passe.
4. **FTP** : créer ou réutiliser un compte limité au dossier `kana/`.
5. **`.env` de production** : créer à la main le fichier `kana/.env` (jamais envoyé ni écrasé par le déploiement) à partir de `.env.example` (section production) : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://kana.audricrosier.be`, `APP_KEY` (générée en local avec `php artisan key:generate --show`), accès base, `LEGAL_*`, clés OAuth ; `MASCOT` est facultatif (`mix` par défaut, ou `kitsune` / `tanuki` pour figer la mascotte).
6. **Dossiers inscriptibles** : `kana/storage/**` et `kana/bootstrap/cache` en écriture (755 ; 775 si nécessaire).
7. **Tâches cron** (Hébergements > Tâches planifiées), PHP 8.3+ :
   - toutes les heures : `kana/scripts/cron-migrer.php` (migrations, jeu de caractères, vidage des caches) ;
   - toutes les heures (ou plus souvent si l'offre le permet) : `kana/scripts/cron-planificateur.php` (planificateur Laravel, dont la sauvegarde quotidienne, au premier passage après 03:00 UTC, puis file d'attente).
8. **OAuth** : déclarer les applications chez Google, Discord et Twitch avec l'URL de retour `https://kana.audricrosier.be/callback`, puis renseigner les clés dans `kana/.env`.

## 2. Dépôt de production neuf (secrets)

Le dépôt public part d'un **historique propre** (décision D17) :

1. Créer le nouveau dépôt GitHub vide.
2. Copier l'arbre de travail (sans `.git`, sans `.env`, sans `.legacy/`), faire un premier commit, pousser.
3. Ne réutiliser aucune clé de l'ancien dépôt : toutes sont considérées comme compromises.
4. Dans GitHub > Settings > Secrets and variables > Actions : `FTP_URL` (ex. `ftp://identifiant:motdepasse@hote/kana/`, caractères spéciaux encodés en pourcent).

## 3. Livrer une version

La livraison part de la fusion d'une PR dans `main` (section « Branches et livraison » de `CLAUDE.md`) : `feat/…` → PR vers `dev` → PR `dev` vers `main`. Le workflow `Déploiement` se lance aussi à la main (Actions > Déploiement > Run workflow). Un tag `vX.Y.Z` posé sur `main` n'est qu'un repère de version : il n'envoie rien, mais le pied de page l'affiche (`git describe`).

Le workflow `Déploiement` lance les tests, installe les dépendances de production, compile le front et envoie le tout par FTPS. Pour `vendor/`, seuls partent les fichiers dont la taille change, plus ceux que `scripts/vendor-meme-taille.sh` trouve modifiés à taille égale depuis la dernière livraison réussie. Les migrations et les corrections du jeu de caractères s'appliquent à la prochaine exécution du cron horaire (ou lancer la tâche à la main depuis le manager OVH). Vérifier ensuite `https://kana.audricrosier.be`.

Retour arrière : `git revert` du commit fautif sur une branche `fix/…`, PR vers `main` ; en urgence, relancer le workflow à la main depuis un ancien commit n'est pas possible (il livre `main`), donc passer par le revert. Les migrations ne se défont pas seules.

## 4. Sauvegardes et restauration

- La commande `backup:database` produit `storage/app/backups/kanatraining-AAAA-MM-JJ-HHMMSS.sql.gz` chaque jour au premier passage du planificateur après 03:00 UTC, avec rotation de 14 jours. Ce dossier n'est pas dans `public/` et n'est pas écrasé par le déploiement.
- OVH conserve en plus des sauvegardes automatiques de la base (manager OVH > base de données > Restaurer).
- **Copier régulièrement une sauvegarde hors de l'hébergement** (téléchargement FTP) : une panne de l'hébergement emporterait aussi `storage/`.
- Restauration : télécharger le `.sql.gz`, le décompresser (`gunzip`), puis l'importer dans une base vide (phpMyAdmin d'OVH ou `mysql base < fichier.sql`). Procédure à tester une fois en local avant la mise en production (critère D17).

## 5. Vérifications avant d'annoncer la v1

- [ ] Tests verts en CI ; déploiement après fusion dans `main` réussi.
- [ ] `php artisan legal:check` : aucune valeur manquante (en local avec le `.env` de production).
- [ ] Parcours invité complet sur le domaine réel (mobile et ordinateur).
- [ ] Connexion OAuth réussie avec chaque fournisseur ; import de la progression invitée.
- [ ] Page `/statistiques` correcte avec un vrai compte.
- [ ] Une sauvegarde produite et restaurée une fois.
- [ ] Mentions légales renseignées (`/mentions-legales`).
- [ ] Débogage coupé : une adresse en erreur (ex. ouvrir `/exercice/reponse` dans le navigateur) affiche une page courte, sans code source.

## 6. Bascule vers Vercel + TiDB Cloud

Décision D41 de `PLAN.md`. OVH continue de servir le site jusqu'à l'étape 6 : rien n'est coupé avant.

1. **Sauvegarde OVH** : télécharger par FTP le dernier `kana/storage/app/backups/*.sql.gz` (ou exporter la base depuis phpMyAdmin). En garder une copie hors d'OVH.
2. **TiDB Cloud** : créer un cluster Starter à Tokyo et une base `kanatraining`. Sur le poste, créer un fichier `.env.tidb` (ignoré par Git) à partir de `.env`, avec les accès TiDB :
   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=…
   DB_PORT=4000
   DB_DATABASE=kanatraining
   DB_USERNAME=…
   DB_PASSWORD=…
   MYSQL_ATTR_SSL_CA=D:/audri/Xamp/apache/bin/curl-ca-bundle.crt
   ```
3. **Données, dans cet ordre** : restaurer la sauvegarde, **puis** mettre à jour. Un import dans une base vide donnerait d'autres identifiants aux caractères, et la progression gardée dans le navigateur des invités serait attribuée aux mauvais caractères.
   - Décompresser le `.sql.gz`, puis importer le `.sql` dans TiDB (client `mysql` avec `--ssl-ca`, ou HeidiSQL).
   - `php artisan site:update --env=tidb` : migrations manquantes et jeu de caractères.
   - Vérifier la version avec `SELECT VERSION()`. La v8.5.8 a un défaut (dans une transaction, `ORDER BY id` ignore les lignes qu'elle vient d'insérer). L'application n'utilise pas ce cas, mais toute nouvelle migration doit l'éviter.
4. **Projet Vercel** : importer le dépôt GitHub (`vercel.json` choisit le conteneur et la région). Vercel construit la production depuis `main` par défaut ; il faut donc que la branche choisie contienne le `Dockerfile` :
   - **sans toucher à OVH** : régler la branche de production du projet Vercel sur `dev` pendant l'essai, puis la remettre sur `main` à la bascule ;
   - **ou** fusionner d'abord `dev` dans `main`, ce qui livre aussi sur OVH (section 3).

   Variables d'environnement, à saisir dans Vercel uniquement :

   | Variable | Valeur |
   |---|---|
   | `APP_KEY` | celle d'OVH, pour ne pas déconnecter les comptes |
   | `APP_URL` | l'adresse de test, puis `https://kana.audricrosier.be` à la bascule |
   | `APP_LOCALE`, `APP_FALLBACK_LOCALE` | `fr` |
   | `TRUSTED_PROXIES` | `*` |
   | `DB_*` | accès TiDB, `DB_PORT=4000` |
   | `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
   | `SESSION_DRIVER`, `CACHE_STORE` | `database` |
   | `SESSION_SECURE_COOKIE` | `true` |
   | `QUEUE_CONNECTION` | `sync` |
   | `LOG_LEVEL` | `warning` |
   | `GOOGLE_*`, `DISCORD_*`, `TWITCH_*` | clés OAuth |
   | `LEGAL_PUBLISHER_NAME` | nom ou pseudonyme de l'éditeur |
   | `LEGAL_PUBLISHER_ADDRESS` | adresse affichée, par exemple « Ville, pays » |
   | `LEGAL_CONTACT_URL` | page de contact (ou `LEGAL_CONTACT_EMAIL`, affiché seulement sans page de contact) |
   | `LEGAL_HOST_NAME` | `Vercel Inc.` |
   | `LEGAL_HOST_ADDRESS` | `440 N Barranca Avenue #4133, Covina, CA 91723, États-Unis` (vérifiée sur vercel.com le 2026-12-24) |
   | `APP_SOURCE_URL` | adresse du dépôt public |

   `APP_ENV`, `APP_DEBUG`, `LOG_CHANNEL` et les chemins d'écriture sont déjà fixés par l'image. Réserver ces variables à l'environnement « Production » : les aperçus ne doivent pas écrire dans la vraie base.
5. **Essai sur l'adresse Vercel** : ajouter `APP_URL/callback` aux trois applications OAuth, puis dérouler la section 5. Vérifier aussi que la fonction tourne bien à Tokyo (`hnd1`).
6. **Bascule** : fusionner `dev` dans `main` et remettre la branche de production Vercel sur `main` si ce n'est pas fait, refaire les étapes 1 et 3 avec une sauvegarde fraîche (les réponses données entre-temps sur OVH seraient perdues), mettre `APP_URL` à sa valeur finale, redéployer, ajouter le domaine dans Vercel, puis changer l'enregistrement DNS `kana`. Retour arrière : remettre l'ancien enregistrement, tant qu'OVH répond.
7. **Après la bascule** : retirer `deploy.yml`, `scripts/cron-*.php` et le secret `FTP_URL`.

Livrer ensuite une version : la fusion dans `main` construit et publie l'image. Si elle contient une migration ou une correction du jeu de caractères, lancer `php artisan site:update --env=tidb` depuis le poste.

**Sauvegardes** : le disque d'un conteneur Vercel est effacé à chaque arrêt, donc rien n'y est planifié. Lancer `php artisan backup:database --env=tidb` depuis le poste (fichier dans `storage/app/backups`), par exemple avec le Planificateur de tâches de Windows. Ne jamais déposer ce fichier sur GitHub : il contient des adresses e-mail et le dépôt est public.
