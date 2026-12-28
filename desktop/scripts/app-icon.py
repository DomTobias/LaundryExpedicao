"""
app-icon.py — desenha o ícone do LaundryExpedição: quadrado arredondado teal (#00A4A7)
com um caminhão branco. Gera desktop/src-tauri/app-icon.png (1024x1024, RGBA) e a cópia
desktop/src-tauri/truck-white.png (só o caminhão, branco, usado nas imagens do instalador).

  python desktop/scripts/app-icon.py
  cd desktop && npx tauri icon src-tauri/app-icon.png -o src-tauri/icons

Requer Pillow (somente no desenvolvimento; nada disso vai para o pacote).
"""
from pathlib import Path

from PIL import Image, ImageDraw

ROOT = Path(__file__).resolve().parents[1] / 'src-tauri'
TEAL = (0x00, 0xA4, 0xA7, 255)
WHITE = (255, 255, 255, 255)
CLEAR = (0, 0, 0, 0)
N = 1024
S = 4                      # supersampling


def truck(size: int, color, hole) -> Image.Image:
    """Caminhão de perfil (baú + cabine + 2 rodas), desenhado numa grade de 100 x 100."""
    k = size / 100
    img = Image.new('RGBA', (size, size), CLEAR)
    d = ImageDraw.Draw(img)
    r = lambda *v: tuple(round(x * k) for x in v)
    # baú
    d.rounded_rectangle(r(6, 24, 62, 70), radius=round(5 * k), fill=color)
    # cabine (frente inclinada)
    d.polygon([r(65, 36), r(82, 36), r(94, 52), r(94, 70), r(65, 70)], fill=color)
    d.rounded_rectangle(r(65, 36, 80, 70), radius=round(3 * k), fill=color)
    # janela da cabine
    d.polygon([r(70, 41), r(80, 41), r(88, 52), r(70, 52)], fill=hole)
    # chassi
    d.rectangle(r(6, 66, 94, 72), fill=color)
    # rodas
    for cx in (24, 78):
        d.ellipse(r(cx - 11, 63, cx + 11, 85), fill=hole)
        d.ellipse(r(cx - 8, 66, cx + 8, 82), fill=color)
        d.ellipse(r(cx - 3, 71, cx + 3, 77), fill=hole)
    return img


def main() -> None:
    big = N * S
    icon = Image.new('RGBA', (big, big), CLEAR)
    ImageDraw.Draw(icon).rounded_rectangle((0, 0, big - 1, big - 1), radius=round(big * 0.22), fill=TEAL)
    t = truck(round(big * 0.74), WHITE, TEAL)
    icon.alpha_composite(t, ((big - t.width) // 2, round(big * 0.10)))
    icon.resize((N, N), Image.LANCZOS).save(ROOT / 'app-icon.png')

    w = truck(512 * S, WHITE, CLEAR)
    w.resize((512, 512), Image.LANCZOS).save(ROOT / 'truck-white.png')
    print('Ícone gerado em', ROOT / 'app-icon.png')


if __name__ == '__main__':
    main()
