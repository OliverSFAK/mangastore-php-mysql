#!/usr/bin/env python3
"""
publicar.py — copia web/ a C:/xampp/htdocs/mangastore (solo lo que cambió). No borra nada en htdocs.
No se publican: index.html y datos/ (la maqueta sin XAMPP), herramientas/ y los .md (no son parte del sitio),
ni config/credenciales.php (las credenciales reales viven solo en htdocs).
Uso:  python herramientas/publicar.py      (desde MANGA PROYECTO/web)
"""
import filecmp, shutil
from pathlib import Path

WEB = Path(__file__).resolve().parents[1]
HTDOCS = Path('C:/xampp/htdocs/mangastore')
NO_PUBLICAR = ('index.html', 'config/credenciales.php')
CARPETAS_NO = ('datos/', 'herramientas/')

copiados = 0
for origen in WEB.rglob('*'):
    if origen.is_dir():
        continue
    rel = origen.relative_to(WEB).as_posix()
    if rel in NO_PUBLICAR or rel.startswith(CARPETAS_NO) or rel.endswith('.md'):
        continue
    destino = HTDOCS / rel
    if destino.exists() and filecmp.cmp(origen, destino, shallow=False):
        continue
    destino.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(origen, destino)
    copiados += 1
    print('copiado', rel)
print(copiados, 'archivos copiados a', HTDOCS)
