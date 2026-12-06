"""Reproducible PWA assets, each resized directly from the official HD source."""
import hashlib
import math
from pathlib import Path
from PIL import Image, ImageDraw

ROOT = Path(__file__).resolve().parents[2]
source_path = ROOT / 'public/images/logored.png'
original_hash = hashlib.sha256(source_path.read_bytes()).hexdigest()
source = Image.open(source_path).convert('RGBA')
# Remove transparent padding only. The original colours, alpha and horns survive.
source = source.crop(source.getchannel('A').getbbox())
output = ROOT / 'public/images/pwa'
output.mkdir(exist_ok=True)
# Measure the real silhouette, rather than putting a rectangular bounding box
# in the safe circle (which needlessly shrinks the mark).
alpha = source.getchannel('A')
radius = max(math.hypot(x+.5-source.width/2, y+.5-source.height/2)
             for y in range(source.height) for x in range(source.width) if alpha.getpixel((x,y)))
for name, size in [('icon-192',192),('icon-512',512),('maskable-192',192),('maskable-512',512),('apple-touch-icon',180)]:
    maskable = name.startswith('maskable')
    opaque = maskable or name == 'apple-touch-icon'
    # 1% breathing room inside the required 40%-radius safe circle covers
    # subpixel rounding and the Lanczos reconstruction support.
    scale = min(size*.90/source.width, size*.90/source.height)
    if maskable:
        scale = min(scale, size*.39/radius)
    logo = source.resize((round(source.width*scale),round(source.height*scale)), Image.Resampling.LANCZOS)
    image = Image.new('RGBA',(size,size),'white' if opaque else (0,0,0,0))
    box = logo.getchannel('A').getbbox()
    position = ((size-logo.width)//2,(size-logo.height)//2) if maskable else (round((size-box[0]-box[2])/2),round((size-box[1]-box[3])/2))
    image.alpha_composite(logo,position)
    (image.convert('RGB') if opaque else image).save(output / (name + '.png'),optimize=True)
assert original_hash == hashlib.sha256(source_path.read_bytes()).hexdigest()

# A small reproducible inspection sheet, including OS mask simulations.
sheet = Image.new('RGB',(800,260),'#f3f4f6')
draw = ImageDraw.Draw(sheet)
for i,(label,name,mask) in enumerate([('Normal / alpha','icon-192',None),('Maskable / circle','maskable-192','circle'),('Maskable / rounded','maskable-192','rounded'),('Apple / white','apple-touch-icon',None)]):
    icon = Image.open(output/(name+'.png')).convert('RGBA').resize((180,180),Image.Resampling.LANCZOS)
    if mask:
        clip = Image.new('L',(180,180)); painter = ImageDraw.Draw(clip)
        if mask=='circle': painter.ellipse((0,0,179,179),fill=255)
        else: painter.rounded_rectangle((0,0,179,179),radius=38,fill=255)
        icon.putalpha(clip)
    sheet.paste(icon,(i*200+10,20),icon)
    draw.text((i*200+10,220),label,fill='#111827')
preview = ROOT/'docs/images/pwa-icons-preview.png'
preview.parent.mkdir(parents=True,exist_ok=True)
sheet.save(preview,optimize=True)
print('Cinco iconos y vista previa generados desde logored.png; fuente intacta.')
