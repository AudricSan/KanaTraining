# Sources du jeu de données (M1)

Ces fichiers sont la source de vérité des caractères (PLAN.md §4, principe 1). Ils sont validés par `php artisan characters:validate` puis importés par `php artisan characters:import`.

## kana.json
Repris de l'ancien jeu (`.legacy/database/data/kana.json`), puis restructuré (voir PLAN.md, D8) : 8 sets, romaji en liste, quelques romaji corrigés (ち, つ, ふ, ぢ, づ et leurs équivalents katakana).

## kanji.json
- **Niveaux JLPT N5/N4/N3/N2/N1** (79 / 166 / 367 / 367 / 1 232 = 2 211 kanji) : listes de Jonathan Waller, <https://www.tanos.co.uk/jlpt/>, licence CC BY. Récupérées via <https://github.com/Bluskyo/JLPT_Vocabulary> (licence MIT, fichiers `data/kanji/parsedData/n{5,4,3,2,1}_kanji.csv`). Il n'existe pas de liste officielle depuis 2010 : ce référentiel est communautaire.
- **Lectures on/kun** : KANJIDIC2, © Electronic Dictionary Research and Development Group (EDRDG), licence CC BY-SA 4.0, via <https://kanjiapi.dev>. Conservées sans filtrage (formes à tiret et à point incluses).
- Les significations ne sont plus dans ce fichier : voir `meanings/` ci-dessous.

## meanings/<langue>.json
Un fichier par langue (`fr.json`, `en.json`), de la forme `{ "日": ["jour", "soleil"], ... }` (clé = kanji, valeur = liste de significations), éditable à la main. **Ajouter une langue = déposer un fichier `xx.json`** dans ce dossier (et déclarer la langue dans `config/locales.php`), sans toucher au code. `fr.json` (langue de repli, `APP_FALLBACK_LOCALE`) doit couvrir tous les kanji ; les autres langues peuvent être partielles (un kanji absent retombe sur le français) mais ne doivent contenir aucune clé hors jeu. Contrôle : `php artisan characters:validate`.
- **fr.json** : significations traduites à partir des significations anglaises de KANJIDIC2 ; oeuvre dérivée, donc sous la même licence CC BY-SA 4.0.
- **en.json** : généré par `php artisan characters:build-meanings-en` (télécharge `http://www.edrdg.org/kanjidic/kanjidic2.xml.gz` hors du dépôt, retient les `<meaning>` sans attribut `m_lang` des seuls kanji du jeu). Voir l'attribution ci-dessous.

## Attribution KANJIDIC2 (obligatoire)
Les lectures on/kun et les significations anglaises (et leur traduction française) proviennent du fichier KANJIDIC2, © Electronic Dictionary Research and Development Group (EDRDG), diffusé sous licence Creative Commons Attribution-ShareAlike 4.0 (CC BY-SA 4.0), <https://www.edrdg.org/wiki/index.php/KANJIDIC_Project>. Ces données dérivées restent sous la même licence (partage dans les mêmes conditions). L'attribution doit aussi figurer dans les mentions légales du site.
