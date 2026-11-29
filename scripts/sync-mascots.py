#!/usr/bin/env python3
"""Synchronise les poses des mascottes depuis une release du dépôt AudricSan/Mascot (PLAN.md D37).

Usage : python -P scripts/sync-mascots.py [VERSION [ARCHIVE_ZIP [SORTIE]]]
  VERSION     : version de la release sans le « v », ou `latest` pour la plus récente (défaut : VERSION_DEFAUT)
  ARCHIVE_ZIP : archive déjà téléchargée ; sinon elle est téléchargée avec `gh release download`
  SORTIE      : dossier de sortie (défaut public/assets/img/mascot)

Les PNG de la release ont déjà un fond transparent : le script lit l'archive sans l'extraire, recadre chaque pose sur sa
boîte englobante, la redimensionne (LANCZOS) à 240 px de haut (480 px pour les erreurs) et l'écrit sous
`<sortie>/<kitsune|tanuki>/<contexte>.png` (contexte en snake_case, comme `App\\Support\\Mascot`).
Une pose dont le fond n'est pas transparent (coins opaques) est ignorée : le fichier déjà présent est conservé.
Les variantes (`--v2`, `--v3`, `--dub`) sont ignorées. Nécessite Pillow ; le téléchargement nécessite `gh` connecté.
"""
import io
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

from PIL import Image

DEPOT = "AudricSan/Mascot"
VERSION_DEFAUT = "0.1.0"
POSES = [
    "salut_accueil", "setire", "boite_vide", "recherche_vide", "court", "pointeuse_horloge",
    "encourage", "heureux", "fete_jalon", "decu", "saute", "http404", "http500",
]
GRANDES = {"http404", "http500"}
JEUX = ("kitsune", "tanuki")


def version_la_plus_recente():
    sortie = subprocess.run(
        ["gh", "release", "view", "-R", DEPOT, "--json", "tagName", "-q", ".tagName"],
        check=True, capture_output=True, text=True,
    ).stdout.strip()
    return sortie.lstrip("v")


def fond_opaque(img):
    alpha = img.getchannel("A")
    coins = [(0, 0), (img.width - 1, 0), (0, img.height - 1), (img.width - 1, img.height - 1)]
    return all(alpha.getpixel(c) > 200 for c in coins)


def exporter(octets, cible, hauteur):
    img = Image.open(io.BytesIO(octets)).convert("RGBA")
    if fond_opaque(img):
        return False
    boite = img.getchannel("A").getbbox()
    if boite is None:
        raise ValueError(f"image entièrement transparente : {cible.name}")
    img = img.crop(boite)
    largeur = max(1, round(img.width * hauteur / img.height))
    img = img.resize((largeur, hauteur), Image.LANCZOS)
    cible.parent.mkdir(parents=True, exist_ok=True)
    img.save(cible, "PNG", optimize=True)
    return True


def main():
    racine = Path(__file__).resolve().parent.parent
    version = sys.argv[1] if len(sys.argv) > 1 else VERSION_DEFAUT
    if version == "latest":
        version = version_la_plus_recente()
    sortie = (Path(sys.argv[3]) if len(sys.argv) > 3 else racine / "public" / "assets" / "img" / "mascot").resolve()

    with tempfile.TemporaryDirectory() as tmp:
        if len(sys.argv) > 2 and sys.argv[2]:
            archive = Path(sys.argv[2])
        else:
            archive = Path(tmp) / f"mascot-{version}.zip"
            subprocess.run(
                ["gh", "release", "download", f"v{version}", "-R", DEPOT, "-p", archive.name, "-D", tmp, "--clobber"],
                check=True,
            )

        manquants, ignorees, total = [], [], 0
        with zipfile.ZipFile(archive) as zf:
            noms = set(zf.namelist())
            for jeu in JEUX:
                for pose in POSES:
                    membre = f"mascot-{version}/png/{jeu}/{pose.replace('_', '-')}.png"
                    if membre not in noms:
                        manquants.append(membre)
                        continue
                    cible = sortie / jeu / f"{pose}.png"
                    if not exporter(zf.read(membre), cible, 480 if pose in GRANDES else 240):
                        ignorees.append(f"{jeu}/{pose}")
                        continue
                    total += cible.stat().st_size
                    print(f"{jeu}/{pose}.png  {cible.stat().st_size / 1024:.0f} Ko")

    print(f"Total : {total / 1024:.0f} Ko (Mascot v{version})")
    if ignorees:
        print("Fond opaque, fichier existant conservé :", *ignorees, sep="\n  ")
    if manquants:
        print("Poses manquantes dans l'archive :", *manquants, sep="\n  ", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
