#!/usr/bin/env python3
"""Genera web/datos/catalogo.json (datos de maqueta) a partir de bd_v2: datos/*.txt, seed.sql y datos_demo.sql.
Tiene la misma forma que responde api/catalogo.php, para que la página funcione igual con o sin servidor.
Uso: python exportar_catalogo.py RUTA_BD_V2 SALIDA.json"""
import json, re, sys
from pathlib import Path
bd, salida = Path(sys.argv[1]), Path(sys.argv[2])
def leer(n):
    t = (bd / 'datos' / n).read_text(encoding='utf-8-sig').replace('\r', '').split('\n')
    return [l.split('|') for l in t[1:] if l.strip()]
NIVELES = [('Corta', 0, 549, 3), ('Media', 550, 700, 5), ('Larga', 701, None, 8)]
def nivel(p):
    for n, a, b, t in NIVELES:
        if p >= a and (b is None or p <= b): return n, t
pag, vol = {}, {}
for m, n, r, p in leer('tomos.txt'):
    pag[m] = pag.get(m, 0) + int(p); vol[m] = vol.get(m, 0) + 1
aut, gen = {}, {}
for m, a in leer('manga_autor.txt'): aut.setdefault(m, []).append(int(a))
for m, g in leer('manga_genero.txt'): gen.setdefault(m, []).append(int(g))
alta = dict(re.findall(r"^  \((\d+), .*'(\d{4}-\d\d-\d\d) \d\d:\d\d:\d\d'\)[,;]$", (bd / 'seed.sql').read_text(encoding='utf-8'), re.M))
demo = (bd / 'datos_demo.sql').read_text(encoding='utf-8')
ventas, cal = {}, {}
for linea in re.findall(r'INSERT INTO carrito .* VALUES (.*);', demo):
    for u, m in re.findall(r'\((\d+), (\d+)\)', linea): ventas[m] = ventas.get(m, 0) + 1
for u, m, v in re.findall(r'INSERT INTO calificacion .* VALUES \((\d+), (\d+), (\d+)\)', demo): cal.setdefault(m, []).append(int(v))
def mostrar(n):
    return ' '.join(reversed([x.strip() for x in n.split(',', 1)])) if ',' in n else n
mangas = []
for i, titulo, tipo, cap, _v, estado, punt, url, sinop in leer('mangas.txt'):
    nv, tk = nivel(pag[i]); c = cal.get(i, [])
    mangas.append({'id': int(i), 'titulo': titulo, 'tipo': tipo, 'estado': estado, 'puntaje': round(float(punt or 0), 2),
                   'precio': tk, 'nivel': nv, 'paginas': pag[i], 'volumenes': vol[i], 'portada': f'assets/portadas/{i}.jpg',
                   'fecha_alta': alta.get(i, ''), 'ventas': ventas.get(i, 0),
                   'calificacion': round(sum(c) / len(c), 1) if c else None, 'votos': len(c),
                   'autores': aut.get(i, []), 'generos': gen.get(i, []),
                   'sinopsis': sinop[:420].rsplit(' ', 1)[0] + ('…' if len(sinop) > 420 else '')})
datos = {'generos': [{'id': int(i), 'nombre': n} for i, n in leer('generos.txt')],
         'autores': [{'id': int(i), 'nombre': n, 'mostrar': mostrar(n)} for i, n in leer('autores.txt')],
         'niveles': [{'nombre': n, 'tokens': t} for n, _, _, t in NIVELES],
         'mangas': sorted(mangas, key=lambda m: m['titulo'].lower())}
salida.write_text(json.dumps(datos, ensure_ascii=False, separators=(',', ':')), encoding='utf-8')
print(len(mangas), 'mangas;', sum(1 for m in mangas if m['ventas']), 'con ventas;', salida.stat().st_size // 1024, 'KB')
