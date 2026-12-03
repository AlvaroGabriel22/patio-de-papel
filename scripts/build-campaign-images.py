#!/usr/bin/env python3
"""Gera as imagens da página de vendas a partir dos PDFs da campanha (precisa de pdftoppm e Pillow).

Uso: python3 scripts/build-campaign-images.py "/home/alvaro/Imagens/entregavel de natal 2026"
Saída: apps/sales/public/img/  (WebP em 2 larguras: celular e tela retina)
"""
import os
import subprocess
import sys
import tempfile

from PIL import Image, ImageDraw, ImageFilter

SRC = sys.argv[1] if len(sys.argv) > 1 else '/home/alvaro/Imagens/entregavel de natal 2026'
OUT = os.path.join(os.path.dirname(__file__), '..', 'apps', 'sales', 'public', 'img')

# slug do site → arquivo PDF
KITS = {
    'brincadeiras-de-natal': 'Kit_Brincadeiras_de_Natal',
    'brincar-juntos-no-natal': 'Kit_Brincar_Juntos_no_Natal',
    'festa-de-jogos-de-natal': 'Kit_Festa_de_Jogos_de_Natal',
    'o-natal-de-jesus': 'Kit_O_Natal_de_Jesus',
    'aventura-no-fundo-do-mar': 'Kit_Aventura_no_Fundo_do_Mar',
    'calendario-jornada-ate-o-natal': 'Calendario_Jornada_ate_o_Natal',
    'cartinha-para-o-papai-noel': 'Cartinha_para_o_Papai_Noel',
    'oficina-de-natal': 'Kit_Oficina_de_Natal',  # order bump
}
# Amostras do miolo para "Espie por dentro"
MIOLO = [
    ('brincar-juntos-no-natal', 7), ('brincadeiras-de-natal', 3), ('festa-de-jogos-de-natal', 7),
    ('brincar-juntos-no-natal', 12), ('o-natal-de-jesus', 3), ('brincadeiras-de-natal', 12),
    ('aventura-no-fundo-do-mar', 3), ('o-natal-de-jesus', 12), ('brincar-juntos-no-natal', 3),
    ('oficina-de-natal', 7),
]
# Recortes das capas para os "momentos" (frações: esquerda, topo, direita, base)
MOMENTOS = {
    'familia-na-mesa': ('brincar-juntos-no-natal', (0.05, 0.40, 0.95, 0.96)),
    'festa-em-casa': ('festa-de-jogos-de-natal', (0.02, 0.32, 0.98, 0.92)),
    'magia-do-natal': ('brincadeiras-de-natal', (0.0, 0.24, 1.0, 0.84)),
    'fe-e-tradicao': ('o-natal-de-jesus', (0.04, 0.32, 0.96, 0.92)),
}
# Da esquerda para a direita; a do meio fica na frente
HERO_FAN = ['aventura-no-fundo-do-mar', 'o-natal-de-jesus', 'brincadeiras-de-natal', 'festa-de-jogos-de-natal', 'brincar-juntos-no-natal']


def render(pdf: str, page: int, height: int, tmp: str) -> Image.Image:
    base = os.path.join(tmp, f'{os.path.basename(pdf)}-{page}')
    subprocess.run(['pdftoppm', '-f', str(page), '-l', str(page), '-scale-to', str(height), '-png', '-singlefile', pdf, base], check=True)
    return Image.open(base + '.png').convert('RGB')


def save(img: Image.Image, name: str, widths: tuple[int, ...], quality: int = 78) -> None:
    for w in widths:
        h = round(img.height * w / img.width)
        out = img.resize((w, h), Image.LANCZOS)
        path = os.path.join(OUT, f'{name}-{w}.webp')
        out.save(path, 'WEBP', quality=quality, method=6)
        print(f'{path}  {out.size}  {os.path.getsize(path) // 1024} KB')


def fan(covers: list[Image.Image], width: int) -> Image.Image:
    """Capas em leque com sombra suave, fundo transparente."""
    cw = int(width * 0.42)
    ch = int(cw * covers[0].height / covers[0].width)
    canvas = Image.new('RGBA', (width, int(ch * 1.28)), (0, 0, 0, 0))
    n = len(covers)
    # Desenha das pontas para o centro: a capa do meio fica por cima
    for i in sorted(range(n), key=lambda k: -abs(k - (n - 1) / 2)):
        c = covers[i]
        angle = (i - (n - 1) / 2) * -9
        card = c.resize((cw, ch), Image.LANCZOS).convert('RGBA')
        mask = Image.new('L', card.size, 0)
        ImageDraw.Draw(mask).rounded_rectangle((0, 0, cw - 1, ch - 1), radius=int(cw * 0.04), fill=255)
        card.putalpha(mask)
        pad = int(cw * 0.12)
        layer = Image.new('RGBA', (cw + pad * 2, ch + pad * 2), (0, 0, 0, 0))
        shadow = Image.new('RGBA', layer.size, (0, 0, 0, 0))
        shadow.paste((40, 25, 15, 110), (pad + 6, pad + 12, pad + cw + 6, pad + ch + 12), mask)
        layer = Image.alpha_composite(layer, shadow.filter(ImageFilter.GaussianBlur(pad // 3)))
        layer.alpha_composite(card, (pad, pad))
        layer = layer.rotate(angle, resample=Image.BICUBIC, expand=True)
        x = int(width / 2 + (i - (n - 1) / 2) * cw * 0.36 - layer.width / 2)
        y = int(abs(i - (n - 1) / 2) * ch * 0.05)
        canvas.alpha_composite(layer, (max(0, min(x, width - layer.width)), y))
    return canvas


def main() -> None:
    os.makedirs(OUT, exist_ok=True)
    with tempfile.TemporaryDirectory() as tmp:
        covers = {}
        for slug, name in KITS.items():
            covers[slug] = render(os.path.join(SRC, name + '.pdf'), 1, 1400, tmp)
            save(covers[slug], f'capa-{slug}', (300, 420, 600), quality=72)

        for i, (slug, page) in enumerate(MIOLO, 1):
            img = render(os.path.join(SRC, KITS[slug] + '.pdf'), page, 1000, tmp)
            save(img, f'miolo-{i:02d}', (280, 560), quality=72)

        for name, (slug, (l, t, r, b)) in MOMENTOS.items():
            c = covers[slug]
            crop = c.crop((int(l * c.width), int(t * c.height), int(r * c.width), int(b * c.height)))
            # 4:3
            tw = crop.width
            th = int(tw * 3 / 4)
            if th > crop.height:
                th = crop.height
                tw = int(th * 4 / 3)
            crop = crop.crop(((crop.width - tw) // 2, (crop.height - th) // 2, (crop.width - tw) // 2 + tw, (crop.height - th) // 2 + th))
            save(crop, f'momento-{name}', (360, 720))

        for w in (480, 600, 960):
            img = fan([covers[s] for s in HERO_FAN], w)
            path = os.path.join(OUT, f'hero-kits-{w}.webp')
            img.save(path, 'WEBP', quality=72, method=6)
            print(f'{path}  {img.size}  {os.path.getsize(path) // 1024} KB')


if __name__ == '__main__':
    main()
