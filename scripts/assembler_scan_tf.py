#!/usr/bin/env python3
"""Assemble des PDF de titres et retire les pages blanches."""

import sys
import fitz
import numpy as np

SEUIL_ENCRE = 0.0015
NIVEAU_ENCRE = 180


def page_blanche(page):
    rect = page.rect
    if rect.width < 20 or rect.height < 20:
        return True
    marge_x = rect.width * 0.06
    marge_y = rect.height * 0.06
    clip = fitz.Rect(
        rect.x0 + marge_x,
        rect.y0 + marge_y,
        rect.x1 - marge_x,
        rect.y1 - marge_y,
    )
    pix = page.get_pixmap(
        matrix=fitz.Matrix(0.4, 0.4),
        colorspace=fitz.csGRAY,
        clip=clip,
        alpha=False,
    )
    if pix.width < 4 or pix.height < 4:
        return True
    pixels = np.frombuffer(pix.samples, dtype=np.uint8)
    if pixels.size == 0:
        return True
    return (np.count_nonzero(pixels < NIVEAU_ENCRE) / pixels.size) < SEUIL_ENCRE


def assembler(sources, destination):
    sortie = fitz.open()
    pages_lues = 0
    pages_retirees = 0
    try:
        for source in sources:
            document = fitz.open(source)
            try:
                for index, page in enumerate(document):
                    pages_lues += 1
                    if page_blanche(page):
                        pages_retirees += 1
                        continue
                    sortie.insert_pdf(document, from_page=index, to_page=index)
            finally:
                document.close()
        if sortie.page_count == 0:
            return 2, pages_lues, pages_retirees, 0
        sortie.save(destination, garbage=4, deflate=True)
        return 0, pages_lues, pages_retirees, sortie.page_count
    finally:
        sortie.close()


def traiter_lot(chemin):
    with open(chemin, encoding="utf-8") as lot:
        for ligne in lot:
            morceaux = ligne.rstrip("\n").split("\t")
            if len(morceaux) < 2:
                continue
            destination, sources = morceaux[0], morceaux[1:]
            try:
                code, lues, retirees, gardees = assembler(sources, destination)
                print(f"RESULT\t{code}\t{lues}\t{retirees}\t{gardees}\t{destination}", flush=True)
            except Exception as erreur:
                print(f"RESULT\t1\t0\t0\t0\t{destination}\t{erreur}", flush=True)
    return 0


def main():
    if len(sys.argv) == 3 and sys.argv[1] == "--lot":
        return traiter_lot(sys.argv[2])
    if len(sys.argv) < 3:
        print("usage: assembler_scan_tf.py --lot lot.tsv", file=sys.stderr)
        return 1
    code, lues, retirees, gardees = assembler(sys.argv[2:], sys.argv[1])
    print(f"{lues} {retirees} {gardees}", flush=True)
    return code


if __name__ == "__main__":
    raise SystemExit(main())
