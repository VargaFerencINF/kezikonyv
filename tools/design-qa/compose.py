import sys
from PIL import Image, ImageDraw, ImageFont
d=sys.argv[1]
try: font=ImageFont.truetype('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',22)
except Exception: font=ImageFont.load_default()
for name in ['landing','category','single']:
    for w in [1440,768,390]:
        a=Image.open(f'{d}/{name}-{w}-mock.png').convert('RGB'); b=Image.open(f'{d}/{name}-{w}-live.png').convert('RGB')
        scale = 700/w if w>700 else 1
        a=a.resize((int(a.width*scale),int(a.height*scale))); b=b.resize((int(b.width*scale),int(b.height*scale)))
        gap=24; top=40
        H=max(a.height,b.height)+top
        c=Image.new('RGB',(a.width+b.width+gap,H),(250,250,250))
        c.paste(a,(0,top)); c.paste(b,(a.width+gap,top))
        dr=ImageDraw.Draw(c); dr.text((8,8),f'MOCKUP {name} {w}px',fill=(102,45,145),font=font); dr.text((a.width+gap+8,8),f'PLUGIN (demo content) {w}px',fill=(102,45,145),font=font)
        c.save(f'{d}/sbs-{name}-{w}.jpg',quality=72)
        print(name,w,c.size)
