"""Checks the generated assets without changing application storage."""
import math
from pathlib import Path
from PIL import Image

root = Path(__file__).resolve().parents[2]
for name,size in [('icon-192',192),('icon-512',512),('maskable-192',192),('maskable-512',512),('apple-touch-icon',180)]:
    image=Image.open(root/'public/images/pwa'/f'{name}.png').convert('RGBA')
    assert image.size == (size,size)
    if name.startswith('icon-'):
        assert image.getchannel('A').getextrema() == (0,255)
        box=image.getchannel('A').getbbox()
        assert abs((box[0]+box[2])/2-size/2)<=2 and abs((box[1]+box[3])/2-size/2)<=2
    else:
        assert image.getchannel('A').getextrema() == (255,255)
        assert image.getpixel((0,0)) == (255,255,255,255)
    if name.startswith('maskable'):
        for y in range(size):
            for x in range(size):
                if math.hypot(x+.5-size/2,y+.5-size/2)>size*.4:
                    assert image.getpixel((x,y)) == (255,255,255,255), (name,x,y)
print('PASS: dimensiones, alfa, blanco opaco, centrado y zona segura circular del 80%.')
