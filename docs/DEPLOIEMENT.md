# Déploiement — KanaTraining (M6)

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

Le workflow `Déploiement` lance les tests, installe les dépendances de production, compile le front et envoie le tout par FTPS. Les migrations et les corrections du jeu de caractères s'appliquent à la prochaine exécution du cron horaire (ou lancer la tâche à la main depuis le manager OVH). Vérifier ensuite `https://kana.audricrosier.be`.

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
