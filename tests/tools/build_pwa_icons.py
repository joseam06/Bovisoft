"""Deterministic app icons from BoviSoft's existing official logo. Requires Pillow."""
from pathlib import Path
from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
source = Image.open(ROOT / 'public/images/logo.png').convert('RGBA')
output = ROOT / 'public/images/pwa'
output.mkdir(exist_ok=True)
for name, size, ratio in [('icon-192',192,.86),('icon-512',512,.86),('maskable-192',192,.56),('maskable-512',512,.56),('apple-touch-icon',180,.84)]:
    image = Image.new('RGBA',(size,size),'white')
    logo = source.copy()
    logo.thumbnail((int(size*ratio),int(size*ratio)),Image.Resampling.LANCZOS)
    image.alpha_composite(logo,((size-logo.width)//2,(size-logo.height)//2))
    image.convert('RGB').save(output / (name + '.png'),optimize=True)
print('Iconos PWA generados desde el logo existente; originales conservados.')
