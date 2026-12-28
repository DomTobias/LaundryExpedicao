"""
installer-art.py — gera as imagens do instalador NSIS com a identidade visual do aplicativo.

  python desktop/scripts/installer-art.py

Saída em desktop/src-tauri/windows/ (BMP 24 bits, exigido pelo NSIS):
  sidebar.bmp  164x314  telas de boas-vindas e conclusão
  header.bmp   150x57   cabeçalho das demais telas (instalador e desinstalador)

Cores e forma seguem a tela inicial (cards #00A4A7 com cantos arredondados sobre fundo #f2f2f2)
e a tela de abertura (logo em quadrado arredondado). Requer Pillow (somente no desenvolvimento).
"""
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[1]
ICON = ROOT / 'src-tauri' / 'app-icon.png'
OUT = ROOT / 'src-tauri' / 'windows'

TEAL = (0x00, 0xA4, 0xA7)        # cards da tela inicial
TEAL_DARK = (0x00, 0x72, 0x75)   # botões/realces (pesagem.css)
BG = (0xF2, 0xF2, 0xF2)          # fundo do aplicativo
INK = (0x0D, 0x2B, 0x2B)         # texto da tela de abertura
MINT = (0xE0, 0xF7, 0xF7)        # realce claro
S = 4                            # supersampling

FONTS = Path('C:/Windows/Fonts')


def font(bold: bool, size: int) -> ImageFont.FreeTypeFont:
    name = 'arialbd.ttf' if bold else 'arial.ttf'   # mesma família da interface (Arial)
    return ImageFont.truetype(str(FONTS / name), size * S)


def white_icon(size: int) -> Image.Image:
    """Ícone do aplicativo recolorido em branco, preservando a transparência."""
    src = Image.open(ICON).convert('RGBA')
    src = src.crop(src.getbbox())
    src.thumbnail((size, size), Image.LANCZOS)
    white = Image.new('RGBA', src.size, (255, 255, 255, 255))
    white.putalpha(src.getchannel('A'))
    return white


def center_text(d: ImageDraw.ImageDraw, w: int, y: int, text: str, f, fill) -> int:
    box = d.textbbox((0, 0), text, font=f)
    d.text(((w - (box[2] - box[0])) / 2 - box[0], y), text, font=f, fill=fill)
    return y + (box[3] - box[1])


def sidebar() -> None:
    w, h = 164 * S, 314 * S
    img = Image.new('RGB', (w, h))
    px = img.load()
    for y in range(h):                       # degradê vertical teal → teal escuro
        t = y / (h - 1)
        c = tuple(round(a + (b - a) * t) for a, b in zip(TEAL, TEAL_DARK))
        for x in range(w):
            px[x, y] = c
    d = ImageDraw.Draw(img)

    # "card" translúcido com o ícone, como os cards da tela inicial
    cw, ch, cy = 112 * S, 112 * S, 46 * S
    card = Image.new('RGBA', (cw, ch), (0, 0, 0, 0))
    ImageDraw.Draw(card).rounded_rectangle((0, 0, cw - 1, ch - 1), radius=15 * S, fill=(255, 255, 255, 38))
    ic = white_icon(76 * S)
    card.alpha_composite(ic, ((cw - ic.width) // 2, (ch - ic.height) // 2))
    img.paste(card, ((w - cw) // 2, cy), card)

    y = cy + ch + 22 * S
    y = center_text(d, w, y, 'Laundry', font(True, 19), (255, 255, 255)) + 6 * S
    y = center_text(d, w, y, 'Production', font(True, 19), (255, 255, 255)) + 14 * S
    d.line(((w // 2 - 18 * S, y), (w // 2 + 18 * S, y)), fill=MINT, width=2 * S)
    y += 12 * S
    y = center_text(d, w, y, 'Controle de produção', font(False, 10), MINT) + 5 * S
    center_text(d, w, y, 'da lavanderia', font(False, 10), MINT)
    center_text(d, w, h - 30 * S, 'Pesagem · Secagem · Dashboard', font(False, 8), MINT)

    img.resize((164, 314), Image.LANCZOS).save(OUT / 'sidebar.bmp')


def header() -> None:
    w, h = 150 * S, 57 * S
    img = Image.new('RGB', (w, h), BG)
    d = ImageDraw.Draw(img)
    # logo como na tela de abertura: quadrado arredondado teal com o ícone branco, à direita
    size, m = 41 * S, 8 * S
    x0, y0 = w - size - m, (h - size) // 2
    d.rounded_rectangle((x0, y0, x0 + size, y0 + size), radius=9 * S, fill=TEAL)
    ic = white_icon(27 * S)
    img.paste(ic, (x0 + (size - ic.width) // 2, y0 + (size - ic.height) // 2), ic)
    # nome à esquerda do logo
    f1, f2 = font(True, 11), font(False, 8)
    tx = x0 - 8 * S
    for text, f, fill, ty in (('Laundry', f1, INK, 15 * S), ('Production', f2, TEAL_DARK, 31 * S)):
        box = d.textbbox((0, 0), text, font=f)
        d.text((tx - (box[2] - box[0]) - box[0], ty), text, font=f, fill=fill)
    img.resize((150, 57), Image.LANCZOS).save(OUT / 'header.bmp')


if __name__ == '__main__':
    OUT.mkdir(parents=True, exist_ok=True)
    sidebar()
    header()
    print('Imagens geradas em', OUT)
