# Jetons du casino

Les SVG de `public/assets/jetons/` sont générés ici (Python, sur le PC).

- `make.py` dessine les jetons : `python make.py ../../public/assets/jetons`. Les couleurs et valeurs sont dans `COLORS`.
- `trace.py` refait `loup_path.txt` (le loup en vectoriel) à partir de `public/assets/loup.png`, si le logo change : `python trace.py ../../public/assets/loup.png` (demande `opencv-python` et `numpy`).
