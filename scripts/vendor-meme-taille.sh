#!/usr/bin/env bash
# Liste, sous forme de commandes lftp `put`, les fichiers de vendor/ dont le contenu change sans que la taille change.
# L'envoi FTP ne compare que les tailles : sans cette liste, il garderait en ligne l'ancienne version de ces fichiers.
# Usage : scripts/vendor-meme-taille.sh ancien/vendor vendor
set -euo pipefail
export LC_ALL=C

ancien=${1:?dossier vendor de la version en ligne attendu}
nouveau=${2:?nouveau dossier vendor attendu}
[ -d "$ancien" ] && [ -d "$nouveau" ] || { echo "Dossier vendor introuvable." >&2; exit 1; }

travail=$(mktemp -d)
trap 'rm -rf "$travail"' EXIT

# Chemins présents des deux côtés avec la même taille. vendor/composer et vendor/autoload.php sont exclus :
# le workflow les renvoie toujours en entier.
tailles() {
    (cd "$1" && find . -type f -not -path './composer/*' -not -path './autoload.php' -not -path '*/.git*' -printf '%s %P\n') | sort
}
tailles "$ancien" > "$travail/ancien"
tailles "$nouveau" > "$travail/nouveau"
comm -12 "$travail/ancien" "$travail/nouveau" | cut -d' ' -f2- | sort > "$travail/meme-taille"

# Empreintes « code  chemin » : une ligne propre au nouveau dossier signale un contenu modifié.
empreintes() {
    (cd "$1" && tr '\n' '\0' < "$travail/meme-taille" | xargs -0 -r sha1sum --) | sort
}
empreintes "$ancien" > "$travail/ancien"
empreintes "$nouveau" > "$travail/nouveau"
comm -13 "$travail/ancien" "$travail/nouveau" | sed 's/^[0-9a-f]* [ *]//' | sort > "$travail/modifies"

while IFS= read -r fichier; do
    printf 'put -O "vendor/%s" "%s/%s"\n' "${fichier%/*}" "$nouveau" "$fichier"
done < "$travail/modifies"
