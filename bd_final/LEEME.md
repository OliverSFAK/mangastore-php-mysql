# MangaStore — Base de datos final

Carpeta con todo lo necesario para crear la BD `mangastore` en el MariaDB de XAMPP.

## Archivos
| Archivo | Qué es |
|---|---|
| `schema.sql` | Crea la BD y sus 15 tablas (borra la anterior si existe) |
| `rutinas.sql` | Trigger, procedimientos (canje, compra, ajuste de saldo), función de descarga y vistas |
| `generar_seed.py` | Lee `datos/` y el almacén de páginas y genera `seed.sql`, `datos/tomos.txt`, `datos/paginas.txt`, `tokens_prueba.txt` y `usuarios_prueba.txt` |
| `seed.sql` | Datos iniciales (se genera, no se edita a mano) |
| `validar.sql` | Conteos y comprobaciones de integridad (las de "problemas" deben dar 0) |
| `prueba_transacciones.sql` | Recorre canje, carrito, compra, descarga y ajustes; incluye errores esperados |
| `datos/` | Datasets ajustados a los 148 mangas con contenido |

## Orden de carga
```
python generar_seed.py
mysql -u root --default-character-set=utf8mb4 < schema.sql
mysql -u root --default-character-set=utf8mb4 < rutinas.sql
mysql -u root --default-character-set=utf8mb4 < seed.sql
mysql -u root --default-character-set=utf8mb4 < validar.sql
```

## Decisiones
- Autores y géneros son N:M (`manga_autor`, `manga_genero`).
- Catálogo final: **148 mangas**, todos con páginas en `..\almacen_mangas`. Se descartaron Hajime no Ippo (7) y Kaijuu 8-gou (127907) porque nunca se descargaron.
- El contenido son imágenes para lectura web (jpg/png/jpeg), no PDFs. `tomo.pdf_url` y `manga.pdf_url` quedan opcionales por si después se generan PDFs.
- `manga.volumenes` = tomos que hay realmente en el almacén.
- Precios en tokens (1, 2 o 5) y los 50 códigos de recarga se asignan al azar con semilla fija (2337469): siempre salen iguales.
- El administrador modifica saldos con `sp_ajustar_saldo`, que deja historial en `ajuste_saldo`.
- Beat & Motion (156308) no trae género en los datos de origen; se deja así.

Las correcciones hechas al almacén están en `..\registro_correcciones.txt`.
