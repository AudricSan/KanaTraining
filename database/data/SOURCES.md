# Sources du jeu de données (M1)

Ces fichiers sont la source de vérité des caractères (PLAN.md §4, principe 1). Ils sont validés par `php artisan characters:validate` puis importés par `php artisan characters:import`.

## kana.json
Repris de l'ancien jeu (`.legacy/database/data/kana.json`), puis restructuré (voir PLAN.md, D8) : 8 sets, romaji en liste, quelques romaji corrigés (ち, つ, ふ, ぢ, づ et leurs équivalents katakana).

## kanji.json
- **Niveaux JLPT N5/N4/N3** : listes de Jonathan Waller, <https://www.tanos.co.uk/jlpt/>, licence CC BY. Récupérées via <https://github.com/Bluskyo/JLPT_Vocabulary> (licence MIT, fichiers `data/kanji/parsedData/n{5,4,3}_kanji.csv`). Il n'existe pas de liste officielle depuis 2010 : ce référentiel est communautaire.
- **Lectures on/kun** : KANJIDIC2, © Electronic Dictionary Research and Development Group (EDRDG), licence CC BY-SA 4.0, via <https://kanjiapi.dev>. Conservées sans filtrage (formes à tiret et à point incluses).
- **Significations en français** : traduites à partir des significations anglaises de KANJIDIC2 ; oeuvre dérivée, donc sous la même licence CC BY-SA 4.0.
