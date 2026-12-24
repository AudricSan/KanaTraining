#!/usr/bin/env bash
# Vérifie un conteneur KanaTraining déjà démarré, comme s'il était derrière Vercel (HTTPS terminé en amont).
# Usage : scripts/verifier-image.sh http://127.0.0.1:8080
set -euo pipefail

base=${1:?URL du conteneur attendue}
dossier=$(mktemp -d)
trap 'rm -rf "$dossier"' EXIT
req() { curl -sS --max-time 20 -H 'Host: kana.test' -H 'X-Forwarded-Proto: https' -H 'Accept-Language: fr' "$@"; }
code() { req -o /dev/null -w '%{http_code}' "$@"; }
echec() { echo "ÉCHEC : $1" >&2; exit 1; }
# curl n'enregistre pas un cookie Secure reçu en HTTP simple : on relit l'en-tête de réponse.
cookies() { sed -n 's/^[Ss]et-[Cc]ookie: \([^;]*\).*/\1/p' "$dossier/entetes" | tr -d '\r' | paste -sd ';' -; }

for _ in $(seq 30); do [ "$(code "$base/up" || true)" = 200 ] && break; sleep 1; done
[ "$(code "$base/up")" = 200 ] || echec "/up ne répond pas 200"

req -D "$dossier/entetes" -o "$dossier/accueil" "$base/"
grep -qi '^strict-transport-security:' "$dossier/entetes" || echec "HSTS absent"
grep -i '^set-cookie:' "$dossier/entetes" | grep -vqi 'secure' && echec "cookie sans l'attribut Secure"
grep -q '79 kanji' "$dossier/accueil" || echec "jeu de caractères absent de l'accueil"
grep -q 'http://kana.test' "$dossier/accueil" && echec "adresse en http:// dans la page"

css=$(grep -o 'https://kana.test/build/assets/[^"]*\.css' "$dossier/accueil" | head -1)
[ -n "$css" ] || echec "feuille de style introuvable"
[ "$(code "$base${css#https://kana.test}")" = 200 ] || echec "feuille de style non servie"
[ "$(code "$base/.htaccess")" = 404 ] || echec "fichier caché servi"

# Une erreur ne doit jamais montrer de code (débogage coupé).
req -o "$dossier/erreur" "$base/exercice/reponse"
[ "$(wc -c < "$dossier/erreur")" -lt 50000 ] || echec "page d'erreur trop longue : débogage actif ?"

# Parcours réel : la session est écrite en base et relue à la requête suivante.
jeton=$(grep -o 'name="_token" value="[^"]*"' "$dossier/accueil" | head -1 | sed 's/.*value="//;s/"$//')
statut=$(code -H "Cookie: $(cookies)" --data-urlencode "_token=$jeton" \
    --data-urlencode 'set_keys[]=hiragana-base' -d mode=saisie -d size=10 "$base/exercice")
[ "$statut" = 302 ] || echec "démarrage d'un exercice : code $statut"
req -H "Cookie: $(cookies)" "$base/exercice" | tr '\n' ' ' | sed 's/<[^>]*>//g;s/  */ /g' | grep -q 'Question 1 sur 10' \
    || echec "première question absente"

echo "Image vérifiée."
