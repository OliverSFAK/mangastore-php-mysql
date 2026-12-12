#!/usr/bin/env python3
"""
MangaStore — generar_seed.py
Lee bd_final/datos/*.txt, recorre el almacén de páginas y genera:
  datos/tomos.txt, datos/paginas.txt   (inventario real del almacén)
  seed.sql                             (datos iniciales de toda la BD)
  tokens_prueba.txt                    (50 códigos de recarga para pruebas)
  usuarios_prueba.txt                  (cuentas de prueba y sus contraseñas)

Uso:  python generar_seed.py [--almacen RUTA] [--php RUTA_PHP] [--solo 2,11] [--hash-falso]
Las contraseñas se cifran con password_hash() de PHP (compatible con password_verify).
"""
import argparse, os, random, re, shutil, subprocess, sys
from pathlib import Path

BASE = Path(__file__).resolve().parent
DATOS = BASE / 'datos'
IMG = {'.jpg', '.jpeg', '.png', '.webp'}
SEMILLA = 2337469                     # resultados reproducibles
LOTE = 1000

def leer(nombre, ncols):
    lineas = (DATOS / nombre).read_text(encoding='utf-8-sig').replace('\r', '').split('\n')
    filas = [l.split('|') for l in lineas[1:] if l.strip()]
    malas = [f for f in filas if len(f) != ncols]
    if malas:
        sys.exit(f'[X] {nombre}: {len(malas)} filas con columnas incorrectas, ej. {malas[0][:3]}')
    return filas

def escribir(nombre, cab, filas):
    with open(DATOS / nombre, 'w', encoding='utf-8', newline='\n') as f:
        f.write(cab + '\n')
        for r in filas:
            f.write('|'.join(map(str, r)) + '\n')

def q(v):
    if v is None:
        return 'NULL'
    if isinstance(v, (int, float)):
        return str(v)
    return "'" + str(v).replace('\\', '\\\\').replace("'", "''") + "'"

def insertar(f, tabla, cols, filas):
    for i in range(0, len(filas), LOTE):
        f.write(f'INSERT INTO {tabla} ({", ".join(cols)}) VALUES\n')
        f.write(',\n'.join('  (' + ', '.join(q(v) for v in r) + ')' for r in filas[i:i + LOTE]))
        f.write(';\n')
    f.write('\n')

def nat(s):
    return [int(c) if c.isdigit() else c.lower() for c in re.split(r'(\d+)', s)]

def buscar_php(ruta):
    for p in [ruta, r'C:\xampp\php\php.exe', shutil.which('php')]:
        if p and Path(p).exists():
            return p
    return None

def hash_php(php, clave):
    r = subprocess.run([php, '-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', clave],
                       capture_output=True, text=True)
    if r.returncode != 0 or not r.stdout.startswith('$2y$'):
        sys.exit(f'[X] No se pudo generar el hash con PHP: {r.stderr}')
    return r.stdout.strip()

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--almacen', default=str(BASE.parent / 'almacen_mangas'))
    ap.add_argument('--php', default=None)
    ap.add_argument('--solo', default=None, help='IDs separados por coma (solo para pruebas)')
    ap.add_argument('--hash-falso', action='store_true', help='solo para pruebas sin PHP')
    a = ap.parse_args()
    rnd = random.Random(SEMILLA)
    alm = Path(a.almacen)
    if not alm.is_dir():
        sys.exit(f'[X] No existe el almacén: {alm}')

    generos = leer('generos.txt', 2)
    autores = leer('autores.txt', 2)
    mangas = leer('mangas.txt', 9)
    manga_autor = leer('manga_autor.txt', 2)
    manga_genero = leer('manga_genero.txt', 2)
    if a.solo:
        keep = set(a.solo.split(','))
        mangas = [m for m in mangas if m[0] in keep]
        manga_autor = [x for x in manga_autor if x[0] in keep]
        manga_genero = [x for x in manga_genero if x[0] in keep]
        usados = {x[1] for x in manga_autor}
        autores = [x for x in autores if x[0] in usados]
    ids = [m[0] for m in mangas]
    errores = []

    # ---------------- integridad de los archivos de datos ----------------
    S, A, G = set(ids), {x[0] for x in autores}, {x[0] for x in generos}
    if len(S) != len(ids): errores.append('IDs de manga repetidos')
    for x in manga_autor:
        if x[0] not in S or x[1] not in A: errores.append(f'manga_autor huérfano {x}')
    for x in manga_genero:
        if x[0] not in S or x[1] not in G: errores.append(f'manga_genero huérfano {x}')
    sin_autor = S - {x[0] for x in manga_autor}
    if sin_autor: errores.append(f'mangas sin autor: {sorted(sin_autor)}')
    sin_genero = S - {x[0] for x in manga_genero}

    # ---------------- inventario del almacén ----------------
    tomos, paginas = [], []
    carpetas = {d.name for d in alm.iterdir() if d.is_dir()}
    if not a.solo:
        for extra in sorted(carpetas - S):
            errores.append(f'carpeta {extra} en el almacén no está en mangas.txt')
    for mid in ids:
        dm = alm / mid
        if not dm.is_dir():
            errores.append(f'manga {mid} sin carpeta en el almacén'); continue
        dirs = sorted([d for d in dm.iterdir() if d.is_dir()], key=lambda d: nat(d.name))
        sueltos = [f.name for f in dm.iterdir() if f.is_file()]
        if sueltos: errores.append(f'{mid}: archivos sueltos fuera de tomo {sueltos[:3]}')
        if not dirs: errores.append(f'manga {mid} sin tomos')
        for n, dt in enumerate(dirs, 1):
            if dt.name != f'tomo_{n:02d}':
                errores.append(f'{mid}/{dt.name}: se esperaba tomo_{n:02d}'); continue
            archivos = sorted([f for f in dt.iterdir() if f.is_file()], key=lambda f: nat(f.name))
            for f in archivos:
                if f.suffix.lower() not in IMG: errores.append(f'{mid}/{dt.name}/{f.name}: no es imagen')
            imgs = [f for f in archivos if f.suffix.lower() in IMG]
            if not imgs: errores.append(f'{mid}/{dt.name}: sin páginas'); continue
            for k, f in enumerate(imgs, 1):
                if f.stem != f'page_{k:03d}':
                    errores.append(f'{mid}/{dt.name}/{f.name}: se esperaba page_{k:03d}'); break
                paginas.append((int(mid), n, k, f.name))
            tomos.append((int(mid), n, f'{mid}/{dt.name}', len(imgs)))
    if errores:
        print('[X] Se encontraron problemas, no se generó nada:')
        for e in errores[:50]: print('   -', e)
        sys.exit(1)

    vol = {}
    for t in tomos: vol[t[0]] = vol.get(t[0], 0) + 1
    escribir('tomos.txt', 'ID_MANGA|NUMERO_TOMO|RUTA_CARPETA|TOTAL_PAGINAS', tomos)
    escribir('paginas.txt', 'ID_MANGA|NUMERO_TOMO|NUMERO_PAGINA|ARCHIVO', paginas)

    # ---------------- usuarios, códigos y precios ----------------
    cuentas = [(1, 2, 'Administrador', 'admin@mangastore.test', 'Admin2026!'),
               (2, 1, 'Cliente Uno',   'cliente1@mangastore.test', 'Cliente2026!'),
               (3, 1, 'Cliente Dos',   'cliente2@mangastore.test', 'Cliente2026!')]
    php = None if a.hash_falso else buscar_php(a.php)
    if not a.hash_falso and not php:
        sys.exit('[X] No encontré php.exe (C:\\xampp\\php\\php.exe). Usa --php RUTA.')
    usuarios = [(i, r, n, e, ('$2y$10$HASH_FALSO_SOLO_PRUEBAS' if a.hash_falso else hash_php(php, c)), 0)
                for i, r, n, e, c in cuentas]

    alfa = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
    codigos, vistos = [], set()
    while len(codigos) < 50:
        c = 'MS-' + '-'.join(''.join(rnd.choice(alfa) for _ in range(4)) for _ in range(3))
        if c not in vistos:
            vistos.add(c); codigos.append((c, rnd.choice([1, 2, 5, 10])))

    mangas_sql = []
    for m in mangas:
        mid, titulo, tipo, cap, _vol, estado, punt, url, sinop = m
        mangas_sql.append((int(mid), titulo, tipo or None, int(float(cap or 0)), vol[int(mid)],
                           estado or None, round(float(punt or 0), 2), url or None, sinop or None,
                           rnd.choice([1, 2, 5]), None, 1))

    # ---------------- seed.sql ----------------
    with open(BASE / 'seed.sql', 'w', encoding='utf-8', newline='\n') as f:
        f.write('-- seed.sql — generado por generar_seed.py (no editar a mano)\n')
        f.write('-- Ejecutar después de schema.sql y rutinas.sql.\n')
        f.write('SET NAMES utf8mb4;\nUSE mangastore;\nSTART TRANSACTION;\n\n')
        insertar(f, 'rol', ['id_rol', 'nombre_rol'], [(1, 'Cliente'), (2, 'Administrador')])
        insertar(f, 'usuario', ['id_usuario', 'id_rol', 'nombre', 'email', 'password', 'saldo_tokens'], usuarios)
        insertar(f, 'genero', ['id_genero', 'nombre'], [(int(i), n) for i, n in generos])
        insertar(f, 'autor', ['id_autor', 'nombre'], [(int(i), n) for i, n in autores])
        insertar(f, 'manga', ['id_manga', 'titulo', 'tipo', 'capitulos', 'volumenes', 'estado', 'puntaje',
                              'url_imagen', 'sinopsis', 'precio_base_tokens', 'pdf_url', 'activo'], mangas_sql)
        insertar(f, 'manga_autor', ['id_manga', 'id_autor'], [(int(x), int(y)) for x, y in manga_autor])
        insertar(f, 'manga_genero', ['id_manga', 'id_genero'], [(int(x), int(y)) for x, y in manga_genero])
        insertar(f, 'tomo', ['id_manga', 'numero_tomo', 'ruta_carpeta', 'total_paginas'], tomos)
        insertar(f, 'pagina', ['id_manga', 'numero_tomo', 'numero_pagina', 'archivo'], paginas)
        insertar(f, 'codigo_token', ['codigo', 'valor_tokens'], codigos)
        f.write('COMMIT;\n')

    with open(BASE / 'tokens_prueba.txt', 'w', encoding='utf-8', newline='\n') as f:
        f.write('CODIGO|VALOR_TOKENS\n' + ''.join(f'{c}|{v}\n' for c, v in codigos))
    with open(BASE / 'usuarios_prueba.txt', 'w', encoding='utf-8', newline='\n') as f:
        f.write('Cuentas de prueba (solo desarrollo local)\nEMAIL|CONTRASEÑA|ROL\n')
        f.write(''.join(f'{e}|{c}|{"Administrador" if r == 2 else "Cliente"}\n' for _, r, _, e, c in cuentas))

    print(f'[OK] mangas={len(mangas_sql)} autores={len(autores)} generos={len(generos)} '
          f'manga_autor={len(manga_autor)} manga_genero={len(manga_genero)} '
          f'tomos={len(tomos)} paginas={len(paginas)} codigos={len(codigos)} usuarios={len(usuarios)}')
    if sin_genero:
        print(f'[i] Mangas sin género en los datos de origen (se dejan así): {sorted(sin_genero)}')

if __name__ == '__main__':
    main()
