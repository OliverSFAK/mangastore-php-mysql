#!/usr/bin/env python3
"""
empaquetar.py — arma el ZIP de entrega del proyecto (CC8):
    MANGA PROYECTO\\entregas\\final\\MangaStore_proyecto.zip

  MangaStore_proyecto/
    LEEME.md                    instalación paso a paso
    mangastore/                 copia de C:\\xampp\\htdocs\\mangastore SIN config\\credenciales.php ni _to_delete
    base_de_datos/              mangastore_completo.sql (mysqldump con datos, rutinas y triggers), usuario_app.sql,
                                schema.sql, rutinas.sql, consultas_admin.sql, validar.sql
    almacen_muestra/            OBRA PRUEBA (186598), Obra prueba2 (186601) y NOiSE (465), con su estructura <id>/tomo_NN/
    tomos_de_prueba/            tomo_prueba_02.zip y tomo_prueba_03.cbz
    documento/                  MangaStore - Presentacion del producto.pdf

El almacén solo se LEE (se copia al ZIP). Uso (desde web):  python herramientas/empaquetar.py
"""
import subprocess, sys, zipfile
from pathlib import Path

PROYECTO = Path(__file__).resolve().parents[2]            # MANGA PROYECTO
HTDOCS = Path(r'C:\xampp\htdocs\mangastore')
BD = PROYECTO / 'bd_v2'
ALMACEN = PROYECTO / 'almacen_mangas'
MUESTRA = ['186598', '186601', '465']
SALIDA = PROYECTO / 'entregas' / 'final' / 'MangaStore_proyecto.zip'
RAIZ = 'MangaStore_proyecto/'
SIN_COMPRIMIR = {'.jpg', '.jpeg', '.png', '.webp', '.gif', '.zip', '.cbz', '.pdf'}
MYSQLDUMP = r'C:\xampp\mysql\bin\mysqldump.exe'

LEEME = """# MangaStore — instalación

Tienda de manga en línea con tokens, biblioteca, lector y panel del administrador
(PHP 8 + MariaDB 10.4, sin frameworks). Proyecto de Bases de Datos, UMSNH · FIE.

## 1. Requisitos
- **XAMPP** con PHP 8 y MariaDB 10.4 (probado con XAMPP 8.2.12).
- En `C:\\xampp\\php\\php.ini` deben estar activas (sin `;` al inicio) `extension=zip`, `extension=gd` y `extension=curl`, y:
  ```
  upload_max_filesize=512M
  post_max_size=512M
  max_execution_time=300
  ```
  Reinicia Apache después de cambiar `php.ini`.

## 2. Copiar el sitio
Copia la carpeta `mangastore` a `C:\\xampp\\htdocs\\` (queda `C:\\xampp\\htdocs\\mangastore\\index.php`).

## 3. Encender e importar la base de datos
En el XAMPP Control Panel: **Start** en Apache y en MySQL. Luego importa la base completa (crea `mangastore` con
datos, procedimientos, triggers y vistas). Con phpMyAdmin: *Importar* → `base_de_datos\\mangastore_completo.sql`; o en una terminal:
```
cd C:\\xampp\\mysql\\bin
mysql -u root --default-character-set=utf8mb4 < "RUTA\\MangaStore_proyecto\\base_de_datos\\mangastore_completo.sql"
```

## 4. Crear el usuario de la aplicación
Abre `base_de_datos\\usuario_app.sql`, cambia `CAMBIAR_ESTA_CLAVE` por una contraseña tuya y ejecútalo
(phpMyAdmin → SQL, o `mysql -u root < usuario_app.sql`). La página entra con ese usuario, que solo puede
SELECT, INSERT, UPDATE, DELETE y EXECUTE sobre `mangastore`.

## 5. Configurar la conexión
Copia `mangastore\\config\\credenciales.ejemplo.php` como `mangastore\\config\\credenciales.php` y edita:
- `$DB_CLAVE`: la misma contraseña del paso 4.
- `$RUTA_ALMACEN`: la carpeta donde vas a poner las páginas (paso 6), por ejemplo `'C:/xampp/almacen_mangas'`.

## 6. Páginas de las obras (almacén)
Copia el **contenido** de `almacen_muestra` a la carpeta de `$RUTA_ALMACEN` (quedan `C:\\xampp\\almacen_mangas\\186598\\tomo_01\\…`).
El almacén completo son decenas de GB y no cabe en el ZIP: la muestra trae OBRA PRUEBA, Obra prueba2 y NOiSE.
Las demás obras muestran su ficha, precio y ventas, pero sus páginas no (el lector avisa que faltan archivos).
El almacén está fuera de `htdocs` a propósito: las páginas solo las entrega PHP a quien compró la obra.

## 7. Abrir
- Tienda: <http://localhost/mangastore/>
- Panel del administrador: <http://localhost/mangastore/admin/>

## 8. Cuentas de prueba
| Cuenta | Contraseña | Rol |
|---|---|---|
| admin@mangastore.test | Admin2026! | Administrador |
| final@mangastore.test | Final2026! | Cliente (tiene NOiSE y OBRA PRUEBA en su biblioteca) |
| cliente1@mangastore.test | Cliente2026! | Cliente |
| hist101@mangastore.test … hist160 | Demo2026! | Clientes del historial de ventas |
| demo12@mangastore.test | Demo2026! | Cliente **bloqueado** (para ver el mensaje) |

**Datos al día:** el historial de ventas es de demostración. En el panel, *Inicio* → **Poner los datos al día** recorre
todas las fechas para que la última venta quede en hoy (así los reportes de «este mes» y «últimos 3 meses» tienen datos).

**Probar subir tomos:** en *Tomos* elige OBRA PRUEBA y sube `tomos_de_prueba\\tomo_prueba_02.zip` (o cualquier ZIP de imágenes
hecho con clic derecho → Enviar a → Carpeta comprimida). Debajo aparecen las miniaturas y el botón «Abrir en el lector».
A las obras originales no se les suben tomos (sus carpetas no se tocan).

## 9. Al terminar
En el XAMPP Control Panel: **Stop** en MySQL (y Apache) **antes de apagar la computadora**; apagar con MySQL encendido
puede dañar las tablas.

## Contenido del paquete
- `mangastore/` — el sitio (PHP, CSS, JS, portadas). Sin `config/credenciales.php`.
- `base_de_datos/` — `mangastore_completo.sql` (todo, con datos), `schema.sql` y `rutinas.sql` (estructura, procedimientos,
  triggers y vistas, sin datos), `consultas_admin.sql` (las 12 consultas), `validar.sql` (revisión de integridad: todos los
  «problema» deben dar 0), `usuario_app.sql`.
- `almacen_muestra/` — páginas de 3 obras.
- `tomos_de_prueba/` — dos tomos para probar «Subir tomo».
- `documento/` — presentación del producto (PDF).
"""


def agregar(z: zipfile.ZipFile, origen: Path, destino: str) -> int:
    tipo = zipfile.ZIP_STORED if origen.suffix.lower() in SIN_COMPRIMIR else zipfile.ZIP_DEFLATED
    z.write(origen, RAIZ + destino, compress_type=tipo)
    return origen.stat().st_size


def carpeta(z: zipfile.ZipFile, origen: Path, destino: str, excluir=lambda p: False) -> tuple[int, int]:
    n = b = 0
    for f in sorted(origen.rglob('*')):
        rel = f.relative_to(origen)
        if f.is_file() and not excluir(rel):
            b += agregar(z, f, f'{destino}/{rel.as_posix()}'); n += 1
    return n, b


def main():
    SALIDA.parent.mkdir(parents=True, exist_ok=True)
    dump = subprocess.run([MYSQLDUMP, '-u', 'root', '--default-character-set=utf8mb4', '--routines', '--triggers', '--events',
                           '--databases', 'mangastore'], capture_output=True)
    if dump.returncode != 0:
        sys.exit('[X] mysqldump falló (¿MySQL encendido?): ' + dump.stderr.decode('utf-8', 'replace'))
    temporal = SALIDA.with_suffix('.zip.tmp')
    with zipfile.ZipFile(temporal, 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as z:
        z.writestr(RAIZ + 'LEEME.md', LEEME)
        excluir_sitio = lambda r: r.parts[0] == '_to_delete' or r.as_posix() == 'config/credenciales.php'
        n, b = carpeta(z, HTDOCS, 'mangastore', excluir_sitio); print(f'mangastore/: {n} archivos, {b / 1e6:.1f} MB')
        z.writestr(RAIZ + 'base_de_datos/mangastore_completo.sql', dump.stdout, compress_type=zipfile.ZIP_DEFLATED)
        print(f'base_de_datos/mangastore_completo.sql: {len(dump.stdout) / 1e6:.1f} MB')
        for f in ['usuario_app.sql', 'schema.sql', 'rutinas.sql', 'consultas_admin.sql', 'validar.sql']:
            agregar(z, BD / f, f'base_de_datos/{f}')
        for idm in MUESTRA:
            n, b = carpeta(z, ALMACEN / idm, f'almacen_muestra/{idm}'); print(f'almacen_muestra/{idm}: {n} archivos, {b / 1e6:.1f} MB')
        for f in ['tomo_prueba_02.zip', 'tomo_prueba_03.cbz']:
            agregar(z, PROYECTO / 'testeo' / 'tomos_prueba' / f, f'tomos_de_prueba/{f}')
        agregar(z, PROYECTO / 'entregas' / 'final' / 'MangaStore - Presentacion del producto.pdf',
                'documento/MangaStore - Presentacion del producto.pdf')
    temporal.replace(SALIDA)
    with zipfile.ZipFile(SALIDA) as z:
        malos = z.testzip()
        print(f'[OK] {SALIDA} · {SALIDA.stat().st_size / 1e6:.1f} MB · {len(z.namelist())} archivos · prueba de integridad: {"bien" if malos is None else "MAL: " + malos}')
        assert not any(n.endswith('config/credenciales.php') for n in z.namelist()), 'credenciales.php no debe ir en el ZIP'


if __name__ == '__main__':
    main()
