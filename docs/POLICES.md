# Polices

## Noto Sans JP (auto-hébergée)

- **Licence** : SIL Open Font License 1.1 (libre, usage et redistribution autorisés, y compris commercial ; la police ne se vend pas seule). Texte complet : `resources/fonts/LICENSE-OFL.txt`. Auteurs : Google / Adobe (Noto CJK).
- **Source** : paquet npm `@fontsource/noto-sans-jp` 5.3.1 (devDependency), fichiers woff2 d'origine, non modifiés. Aucun CDN, aucune requête vers Google Fonts à l'exécution.
- **Contenu retenu** : tranches `unicode-range` de Google couvrant le latin (+ latin étendu), les kana, la ponctuation japonaise et **les 2 211 kanji du jeu** (vérifié : 0 kanji non couvert), en graisses 400 et 700 (le 500 de la maquette retombe sur 400). Le cyrillique et le vietnamien sont écartés. 220 fichiers dans `resources/fonts/`, environ 5,4 Mo au total sur disque (≈ 2,7 Mo par graisse).
- **Poids réel côté visiteur** : le navigateur ne télécharge que les tranches dont il affiche des caractères. Une page d'interface en latin + kana : environ 55 Ko (latin 13 Ko + kana 43 Ko). Un exercice de kanji : en plus, quelques tranches de ≈ 23 Ko chacune (la plupart des tranches restent < 25 Ko ; le navigateur ne charge que celles des kanji affichés). `font-display: swap` : le texte s'affiche tout de suite avec une police système, puis bascule.
- **Préchargement** : `layouts/app.blade.php` précharge `latin-400` et la tranche des kana `119-400` (via `Vite::asset`).
- **Mise en œuvre** : `resources/scss/_fonts.scss` (`@font-face`, généré), pile `--sans` dans `_variables.scss` (Noto Sans JP, puis Hiragino, Yu Gothic, Meiryo, système).

## Régénérer

Si le jeu de kanji change : relancer la sélection des tranches (celles dont l'`unicode-range` contient au moins un caractère de `database/data/kana.json` et `kanji.json`, ou du latin/de la ponctuation) depuis `node_modules/@fontsource/noto-sans-jp/{400,700}.css`, copier les woff2 retenus dans `resources/fonts/` et reconstruire `_fonts.scss`.

## Logo

Le « か » du logo (`partials/logo.blade.php`, `public/favicon.svg`, `public/favicon.ico`) est un tracé vectoriel extrait de Noto Sans JP Bold : il ne dépend d'aucune police au chargement.

## Hors périmètre actuel

Le serif des maquettes (Noto Serif JP, ou Klee One proposé pour le caractère à deviner) n'est pas embarqué : à décider avec l'écran de question.
