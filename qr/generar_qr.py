#!/usr/bin/env python3
"""Genera el código QR que lleva a mi perfil de GitHub para el pie de la página del LAMP.

Uso:  python3 generar_qr.py [URL]
Crea:  ../src/img/qr-github.svg  (el que usa index.php; vectorial, se ve nítido a cualquier tamaño)
       ../src/img/qr-github.png  (copia en imagen, para documentos o para imprimir)
Requiere: pip install "qrcode[pil]"
"""
import sys
from pathlib import Path
import qrcode
from qrcode.constants import ERROR_CORRECT_Q

URL = sys.argv[1] if len(sys.argv) > 1 else 'https://github.com/Ale705-ux'
SALIDA = Path(__file__).resolve().parent.parent / 'src' / 'img'
OSCURO, CLARO = '#1a0a10', '#ffffff'   # módulos oscuros sobre fondo blanco: es lo que leen mejor las cámaras

# 1. Crear el QR. Corrección de errores Q: se puede leer aunque falte un 25 % del código.
qr = qrcode.QRCode(error_correction=ERROR_CORRECT_Q, box_size=10, border=2)
qr.add_data(URL)
qr.make(fit=True)
matriz = qr.get_matrix()              # lista de filas con True (módulo oscuro) / False (claro)
n = len(matriz)

# 2. SVG: un único <path> con un cuadrado de 1x1 por cada módulo oscuro.
trazos = ''.join(f'M{x},{y}h1v1h-1z' for y, fila in enumerate(matriz) for x, v in enumerate(fila) if v)
svg = (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {n} {n}" shape-rendering="crispEdges" '
       f'role="img" aria-label="Código QR: {URL}">'
       f'<rect width="{n}" height="{n}" fill="{CLARO}"/><path d="{trazos}" fill="{OSCURO}"/></svg>\n')
SALIDA.mkdir(parents=True, exist_ok=True)
(SALIDA / 'qr-github.svg').write_text(svg, encoding='utf-8')

# 3. PNG con los mismos colores.
qr.make_image(fill_color=OSCURO, back_color=CLARO).save(SALIDA / 'qr-github.png')

print(f'QR de {URL}: {n}x{n} módulos (versión {qr.version}) -> {SALIDA}/qr-github.svg y .png')
