# Dépôt Mascot : informations pour l'agent de KanaTraining

> Note de transmission écrite le 2026-11-29 depuis la session du dépôt `AudricSan/Mascot`. Elle complète PLAN.md D25, D26 et D34 : le dépôt annoncé « pas encore configuré » l'est maintenant. Rien n'a été modifié dans KanaTraining hormis ce fichier. **Respecter CLAUDE.md** : écrire d'abord la décision dans le « Journal des décisions » de PLAN.md (prochaine entrée : D35), un jalon à la fois, aucun commit sans demande.

## 1. Le dépôt

- Dépôt : `https://github.com/AudricSan/Mascot` (privé). Source de vérité des mascottes **Kitsune** (renard, ex-« Foxy ») et **Tanuki**, pour tous les projets d'Audric.
- Release disponible : **`v0.1.0`** (2026-11-29, la plus récente). Une release = un tag `vX.Y.Z` posé par Audric.
- Assets de la release :
  - `mascot-0.1.0.zip` (29 Mo) : tout le contenu utile (voir §2) ;
  - `mascot-0.1.0.ai` (4 Mo) : planche vectorielle pour Illustrator, inutile ici.
- Téléchargement (le `gh` d'Audric y a accès) :
  ```bash
  gh release download v0.1.0 -R AudricSan/Mascot -p "mascot-0.1.0.zip"
  ```
- Le package npm `@audricsan/mascot` (GitHub Packages) existe, mais il exige un token `read:packages`. KanaTraining est un dépôt public (D17) : **ne pas l'utiliser** ; préférer le ZIP.

## 2. Contenu du ZIP

```
mascot-0.1.0/
  manifest.json            métadonnées de toutes les poses (voir §4)
  png/<mascotte>/<pose>[--variante].png
  webp/<mascotte>/<pose>[--variante].webp
  svg/<mascotte>/<pose>[--variante].svg
  atlas/<mascotte>.png|json   planche de cellules 256 px (non utile ici)
```

- `<mascotte>` : `kitsune` ou `tanuki` (31 poses de base chez Kitsune ; 31 poses plus des variantes chez Tanuki).
- Noms en **kebab-case** (`salut-accueil`, `boite-vide`, `http404`). Variantes : `--v2`, `--v3`, `--dub`.
- **Fond déjà transparent** (retiré par le build) pour le PNG, le WebP et le SVG. Plus aucun détourage nécessaire : `scripts/export-mascots.py` (Pillow, remplissage depuis les bords) devient inutile.
- **Pas de « K » sur le sac** : à vérifier visuellement sur chaque pose utilisée avant d'adopter la version (le dépôt Mascot est la « prochaine itération » annoncée en D25 et D26).
- Taille native : 1254 × 1254 px (carré, pose centrée dans le cadre). Poids : PNG ≤ 2 Mo, SVG ≤ 600 Ko (SVG de 100 à 280 Ko ici), WebP d'environ 30 à 50 Ko. **Les images doivent être redimensionnées** pour le web (240 px de haut, 480 px pour 404 et 500 comme en D34) : `sharp` (Node) ou Pillow, au choix, sans toucher au ZIP.

## 3. Correspondance avec les 13 poses actuelles de KanaTraining

Les 13 contextes de D34 existent tous, dans **les deux** jeux, avec le même nom au tiret près :

| Contexte actuel (`_`) | Pose du dépôt Mascot (`-`) | Variantes |
| --- | --- | --- |
| `salut_accueil` | `salut-accueil` | Tanuki : `--v2`, `--v3` |
| `setire` | `setire` | aucune |
| `boite_vide` | `boite-vide` | Tanuki : `--v2`, `--v3` |
| `recherche_vide` | `recherche-vide` | aucune |
| `court` | `court` | Tanuki : `--v2`, `--v3` |
| `pointeuse_horloge` | `pointeuse-horloge` | Tanuki : `--v2` |
| `encourage` | `encourage` | Tanuki : `--v2` |
| `heureux` | `heureux` | aucune |
| `fete_jalon` | `fete-jalon` | Tanuki : `--v2` |
| `decu` | `decu` | aucune |
| `saute` | `saute` | Tanuki : `--v2`, `--v3` |
| `http404` | `http404` | Tanuki : `--v2` |
| `http500` | `http500` | Kitsune : `--v2` |

À décider (D35) : conserver les noms avec `_` à l'export (aucun changement dans `App\Support\Mascot`) ou passer au kebab-case du dépôt ; ignorer les variantes comme en D34 (proposition par défaut) ou les tirer au hasard.

Poses supplémentaires disponibles, non utilisées pour l'instant : `reflechit`, `surpris`, `attente-normal`, `se-retourne`, `dort`, `smartphone`, `marche`, `assis`, `assis-repos`, `encourage-court`, `enveloppe-paie`, `outils-maintenance`, `cloche-notification`, `fatigue-debout`, `lit-livre`, et tous les codes HTTP `http400`, `http401`, `http403`, `http405`, `http408`, `http409`, `http410`, `http413`, `http422`, `http429`, `http501` à `http504`.

Pistes cohérentes avec D25 (à n'écrire dans PLAN.md qu'après accord d'Audric) : `http503` pour la maintenance (aujourd'hui `recherche_vide` en repli), `http429` pour la limite de débit (aujourd'hui `court`), `http419` n'a pas de pose dédiée (`pointeuse-horloge` reste adapté).

## 4. `manifest.json`

Pour chaque mascotte puis chaque pose : `id`, `fr`, `jp`, `idea` (description), `tags` (ex. `emotion`), `variants[]` avec `variant`, `name`, `source` (`svg` ou `png`), et les chemins `png`, `webp`, `svg`. Pratique pour un script de synchronisation qui valide les poses utilisées.

## 5. Mise en œuvre proposée

1. **Écrire D35** dans PLAN.md : source des mascottes = release du dépôt `AudricSan/Mascot` (version épinglée), `docs/brand/` et `scripts/export-mascots.py` abandonnés.
2. **Script de synchronisation** `scripts/sync-mascots.mjs` (ou Python) : prend la version en argument, télécharge le ZIP avec `gh release download`, ne garde que les poses listées dans une liste unique (les 13 de §3), redimensionne (240 px de haut, 480 px pour `http404` et `http500`) et écrit dans `public/assets/img/mascot/<kitsune|tanuki>/<contexte>.png`. Option : produire aussi du WebP avec repli PNG.
3. **Versionner uniquement les poses exportées** (comme en D26), pas le ZIP ni le dossier dézippé. Noter la version du dépôt Mascot utilisée (par exemple dans `config/mascot.php` ou un commentaire du script).
4. **Vérifier** : le service `App\Support\Mascot` et `<x-mascot>` ne changent pas si les noms de fichiers restent identiques ; lancer `php artisan test` ; contrôler visuellement 404 et 500 (480 px) et l'absence du « K ».
5. **Nettoyage** : retirer `scripts/export-mascots.py` et la mention de `docs/brand/` dans le plan et `.gitignore` seulement après validation d'Audric.
6. **Mettre à jour la limite connue de D34** (« poses à rechoisir ») : désormais traitable.

## 6. Mises à jour futures

Nouvelle pose ou nouvelle itération = Audric publie un tag `vX.Y.Z` dans le dépôt Mascot. KanaTraining n'a qu'à relancer le script de synchronisation avec la nouvelle version. Ne jamais modifier les fichiers du dépôt Mascot depuis KanaTraining.

## 7. Points d'attention

- Le dépôt Mascot est **privé** et KanaTraining est **public** : les images exportées sont versionnées dans KanaTraining. Les droits d'utilisation publique des illustrations restent à préciser par Audric (D26), la licence AGPL ne couvrant que le code.
- Aucun token ou identifiant ne doit être écrit dans un fichier ou dans PLAN.md.
- KanaTraining a actuellement des modifications non commitées (config, lang, mentions légales, tests) : ne pas les mélanger avec ce travail.
