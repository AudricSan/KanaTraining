#!/usr/bin/env python3
"""Exporte les poses des mascottes en PNG transparents (PLAN.md D25, D26 ; docs/brand/mascot.md §6).

Usage : python -P scripts/export-mascots.py [SOURCES [SORTIE]]
  SOURCES : dossier contenant Kitsune/ et Tanuki/ (défaut docs/brand)
  SORTIE  : dossier de sortie (défaut public/assets/img/mascot)

Méthode : détourage par remplissage depuis les bords uniquement (blanc ou gris clair neutre, puis liseré « clair et peu
saturé » de 4 px), pour ne pas percer le ventre ni les pattes clairs de l'animal ; recadrage sur la
boîte englobante ; redimensionnement LANCZOS à 240 px de haut (480 px pour les erreurs).
Les sources ne sont jamais modifiées et la sortie reste sous le dossier de sortie.
"""
import sys
from collections import deque
from pathlib import Path

from PIL import Image, ImageChops, ImageFilter

POSES = [
    "salut_accueil", "setire", "boite_vide", "recherche_vide", "court", "pointeuse_horloge",
    "encourage", "heureux", "fete_jalon", "decu", "saute", "http404", "http500",
]
GRANDES = {"http404", "http500"}
JEUX = {"kitsune": ("Kitsune", "kitsune_"), "tanuki": ("Tanuki", "tanuki_")}


def est_fond(pixel):
    """Critère « clair et peu saturé » de mascot.md §6."""
    r, g, b = pixel[:3]
    return min(r, g, b) > 205 and max(r, g, b) - min(r, g, b) < 32


def est_neutre(pixel):
    """Blanc ou gris clair neutre : le fond des sources et l'ombre au sol, distincts de la crème du pelage (écart d'environ 25 à 30)."""
    r, g, b = pixel[:3]
    return min(r, g, b) > 205 and max(r, g, b) - min(r, g, b) < 20


# Largeur (en pixels) du liseré d'anticrénelage retiré autour du fond, selon le critère large.
LISERE = 4


def detourer(img):
    """Rend transparent le fond clair connecté aux bords.

    Le remplissage ne traverse que les pixels neutres clairs (fond et ombre au sol) ; il est ensuite étendu de quelques pixels
    au critère large (liseré). Un remplissage direct au critère large fuit par les zones de pelage
    crème qui touchent le fond sans contour et troue le visage ou le ventre.
    """
    img = img.convert("RGBA")
    w, h = img.size
    px = img.load()
    vu = bytearray(w * h)
    retire = Image.new("L", (w, h), 0)
    file = deque()
    for x in range(w):
        file.extend(((x, 0), (x, h - 1)))
    for y in range(h):
        file.extend(((0, y), (w - 1, y)))
    while file:
        x, y = file.popleft()
        if x < 0 or y < 0 or x >= w or y >= h or vu[y * w + x]:
            continue
        vu[y * w + x] = 1
        if not est_neutre(px[x, y]):
            continue
        px[x, y] = (255, 255, 255, 0)
        retire.putpixel((x, y), 255)
        file.extend(((x + 1, y), (x - 1, y), (x, y + 1), (x, y - 1)))

    # Liseré : étend la zone retirée aux pixels voisins répondant au critère large.
    large = Image.new("L", (w, h), 0)
    large.putdata([255 if est_fond(p) else 0 for p in img.convert("RGB").get_flattened_data()])
    for _ in range(LISERE):
        retire = ImageChops.multiply(retire.filter(ImageFilter.MaxFilter(3)), large)
    alpha = ImageChops.multiply(img.getchannel("A"), ImageChops.invert(retire))
    img.putalpha(alpha)
    return img


def exporter(source, cible, hauteur):
    img = detourer(Image.open(source))
    boite = img.getchannel("A").getbbox()
    if boite is None:
        raise ValueError(f"image entièrement transparente : {source}")
    img = img.crop(boite)
    largeur = max(1, round(img.width * hauteur / img.height))
    img = img.resize((largeur, hauteur), Image.LANCZOS)
    cible.parent.mkdir(parents=True, exist_ok=True)
    img.save(cible, "PNG", optimize=True)


def main():
    racine = Path(__file__).resolve().parent.parent
    sources = Path(sys.argv[1]) if len(sys.argv) > 1 else racine / "docs" / "brand"
    sortie = Path(sys.argv[2]) if len(sys.argv) > 2 else racine / "public" / "assets" / "img" / "mascot"
    sources, sortie = sources.resolve(), sortie.resolve()
    if sortie == sources or sources in sortie.parents:
        sys.exit("La sortie ne doit pas se trouver dans le dossier des sources.")

    manquants, total = [], 0
    for jeu, (dossier, prefixe) in JEUX.items():
        for pose in POSES:
            source = sources / dossier / f"{prefixe}{pose}.png"
            if not source.is_file():
                manquants.append(str(source))
                continue
            cible = sortie / jeu / f"{pose}.png"
            exporter(source, cible, 480 if pose in GRANDES else 240)
            total += cible.stat().st_size
            print(f"{jeu}/{pose}.png  {cible.stat().st_size / 1024:.0f} Ko")
    print(f"Total : {total / 1024:.0f} Ko")
    if manquants:
        print("Sources manquantes :", *manquants, sep="\n  ", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
