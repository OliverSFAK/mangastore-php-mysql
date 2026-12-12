# MangaStore — sitio web (tienda, cuenta del usuario, lector y panel del administrador)

Carpeta fuente: `MANGA PROYECTO\web\`. Se publica en `C:\xampp\htdocs\mangastore\` con `python herramientas/publicar.py`
(copia solo lo que cambió; no publica `index.html`, `datos/`, `herramientas/` ni los `.md`; las credenciales reales viven solo en htdocs).

## Qué hay
| Ruta | Qué es | Estado |
|---|---|---|
| `index.php` | La tienda servida por Apache (`localhost/mangastore/`): lee la BD con `api/catalogo.php`; con sesión marca las obras del usuario | Listo (CC6) |
| `obra.php?id=` | Ficha de la obra: datos, carrito, favorito; si ya es suya: leer, PDF por tomo y calificar 0–5 | Listo (CC6) |
| `inc/plantilla.php` | Encabezado y pie comunes (saldo, carrito, menú del usuario) y página de error 403/404 | Listo (CC6) |
| `config/sesion.php` | Sesión, roles y CSRF: `usuario_actual()`, `requiere_login()`, `requiere_admin()`, `csrf_token()`, `verificar_csrf()` | Listo (CC6) |
| `cuenta/` | Acceso, carrito, tokens, mi cuenta, biblioteca, favoritos y salir (ver abajo) | Listo (CC6) |
| `lector/` | Lector, imágenes protegidas y PDF del tomo (ver abajo) | Listo (CC6) |
| `lib/pdf_imagenes.php` | Generador de PDF propio (una imagen por página, escribe conforme lee) | Listo (CC6) |
| `assets/css/cuenta.css`, `lector.css` | Estilos de las páginas del usuario y del lector | Listo (CC6) |
| `assets/js/sesion.js` | `MS.api()` (fetch + CSRF), avisos, y saldo y carrito del encabezado sin recargar | Listo (CC6) |
| `herramientas/publicar.py` | Copia `web\` a htdocs | Listo (CC6) |
| `index.html` | La misma página para abrir la maqueta sin XAMPP (doble clic, `file://`). **No se publica en htdocs** | Maqueta |
| `assets/css/mangastore.css` | Sistema de diseño (paleta, tarjetas, buscador, chips) | Listo |
| `assets/js/datos.js` | Carga el catálogo: modo `maqueta` solo con `file://`; servido por Apache siempre `php`. Portada rota o vacía → recuadro «Sin portada» | Listo (CC4) |
| `assets/js/buscador.js` | Buscador por facetas en memoria: sugerencias, + incluir / − excluir, chips, orden, URL | Listo |
| `assets/js/inicio.js` | Arma la página de inicio | Listo |
| `assets/portadas/<id>.jpg` | 148 portadas sacadas de la página 1 del tomo 1 (320 px) | Listo |
| `assets/mascota/` | Avatar chibi de Oliver (estado vacío, logo) | Listo |
| `datos/catalogo.json` | Catálogo de maqueta (misma forma que `api/catalogo.php`) | Generado |
| `config/conexion.php` | mysqli + `responder()` + `lista_enteros()` | Listo |
| `config/credenciales.ejemplo.php` | Plantilla; la real (`credenciales.php`) no se entrega | — |
| `api/catalogo.php` | Catálogo **visible** (`activo = 1 AND volumenes > 0`) + géneros y autores con obras visibles | Listo (CC4) |
| `api/buscar.php` | La misma búsqueda resuelta con SQL (consultas preparadas), mismas obras visibles | Listo (CC4) |
| `assets/css/admin.css` | Diseño del panel del administrador (encima de `mangastore.css`) | Listo (CC4) |
| `config/.htaccess` | `Require all denied`: las credenciales no se sirven por HTTP | Listo (CC4) |
| `herramientas/exportar_catalogo.py` | Regenera `datos/catalogo.json` desde `bd_v2` | Listo |

## Diseño
- Paleta: negro `#0a0a0c`, carbón `#131316`, grafito `#1b1b20`, guinda `#6d1526`, ladrillo `#a8322d` (botones), rojo `#e2685c` (precios).
- Tipografía: Lucida Console (títulos, botones) y Lucida Sans (texto); están en Windows, no necesita internet.
- Incluir = verde, excluir = rojo (como el buscador de referencia de Oliver).
- Mascota: avatar chibi propio de Oliver (de `D:\Animaciones\modelos`).

## Reglas del buscador (iguales en JS y en `api/buscar.php`)
- Géneros incluidos: la obra debe tener **todos**. Autores incluidos: **cualquiera**.
- Excluidos (−): no debe tener **ninguno**. Tipo y estado: cualquiera de los marcados.
- Texto suelto: busca en el título. Todo queda en la URL (`?g=1,10&xg=8&a=…&t=Manga&o=puntaje`).
- Por qué en memoria: son 148 obras (~115 KB); filtrar en el navegador con `.filter()` responde al instante
  y es el reto 2 de la Práctica 8. `api/buscar.php` muestra la versión SQL para el reporte
  (activar con `MS.BUSCAR_EN_SERVIDOR = true`).

## Panel del administrador (`admin/`, tareas CC4, CC5, CC6 y CC7)
**Protegido** (CC6): `_comun.php` llama a `requiere_admin()`. Sin sesión → `cuenta/acceso.php?volver=admin/…`; con sesión de
cliente → página 403. Las acciones quedan a nombre del administrador que inició sesión (`ADMIN_ID` = id de la sesión).
Toda acción que modifica va por **POST con
token CSRF** guardado en `$_SESSION` y, si toca varias tablas, en una **transacción**. Ningún GET modifica datos.
Después de cada POST se redirige (POST → redirección → GET), así recargar no repite la acción.

| Página | Qué hace | SQL principal |
|---|---|---|
| `_comun.php` | Diseño (barra, menú lateral, avisos, «¿Qué usa esta página?»), CSRF, `ejecutar()`/`fila()`/`filas()` preparadas, paginación, papelera del almacén | — |
| `_obra.php` | Validar el formulario de una obra, portada como archivo, casillas de autores y géneros, `eliminar_obra()` | — |
| `index.php` | Inicio: números del sistema, obras sin tomos, accesos | `COUNT`/`SUM` |
| `mangas.php` | Catálogo: filtros título/autor/género/estado (en la URL), orden al pulsar el encabezado (▲▼, lista blanca), 25 por página; Activar/Desactivar y Eliminar | `v_catalogo`, `EXISTS`, `ORDER BY` blanco, `LIMIT/OFFSET` |
| `alta_manga.php` | Alta de obra: casillas con filtro, autor nuevo, portada archivo o URL http(s) ≤ 255 | `INSERT manga`, `manga_autor`, `manga_genero` (transacción) |
| `editar_manga.php?id=` | UPDATE de la obra, autores y géneros (DELETE + INSERT); Eliminar obra si no tiene ventas | `UPDATE`, `DELETE` en 7 tablas (transacción) |
| `tomos.php?id_manga=` | Subir tomo ZIP/CBZ (`ZipArchive`), registrar carpeta del almacén, eliminar el último tomo (reemplaza `alta_tomo.php`) | `INSERT tomo/pagina`, `DELETE`; triggers → `sp_recalcular_precio` |
| `autores.php` | Corregir nombre; eliminar solo si no tiene obras | `UPDATE/DELETE autor` |
| `generos.php` | Agregar, renombrar; eliminar solo si no tiene obras | `INSERT/UPDATE/DELETE genero` |
| `usuarios.php` | Ajuste de tokens, activar/bloquear cuenta y cambiar el rol (Cliente ↔ Administrador; nadie cambia el suyo) | `CALL sp_ajustar_saldo`, `UPDATE usuario.activo`, `UPDATE usuario.id_rol` |
| `paquetes.php` | Tokens, regalo, precio, activo (no se borran) | `UPDATE paquete_token` |
| `codigos.php` | Generar N códigos (1, 2, 5, 10); eliminar solo los Activos | `INSERT IGNORE`, `DELETE … estado = 'Activo'` |
| `movimientos.php` | Historial de tokens con filtros | `movimiento_token` + `JOIN`s |
| `consultas.php` | Las 12 consultas con su SQL; la 1 lleva a Ventas por día y la 4 a «Ver desglose →» | varias |
| `_periodo.php` (CC5) | Común de ventas, reportes y desglose: fechas validadas (`DateTime::createFromFormat`), atajos, formulario con dos calendarios, periodos del rango, `grafica()` | — |
| `ventas.php` (CC5) | Ventas por día: rango con calendarios y atajos, lista de días (cada fecha es un enlace), ventas del día y botón **Detalles** que abre la compra debajo de la fila | `GROUP BY DATE(fecha_venta)`, `COUNT(DISTINCT)`, `GROUP_CONCAT` (A1, A2 de `bd_v2/reportes.sql`) |
| `api_venta.php?id=` (CC5) | JSON del detalle de una venta (solo administrador: 401 sin sesión, 403 con cliente): comprador, saldo antes y después, cada obra con portada, géneros, nivel, precio pagado y precio actual | `venta` ⨝ `usuario` ⟕ `movimiento_token`; `detalle_venta` ⨝ `manga` (A3) |
| `reportes.php` (CC5) | Reporte por periodo: rango + agrupar por día/semana/mes (lista blanca), 7 tarjetas comparadas con el periodo anterior, 5 gráficas con su tabla plegable, **Imprimir** y **Descargar CSV** | `DATE()`, `YEARWEEK(fecha, 3)`, `DATE_FORMAT`, `DAYOFWEEK` (B1–B6) |
| `generos_ventas.php` (CC5) | Consulta 4 ampliada: géneros con sus factores; al elegir uno, sus obras, línea por semana, combinaciones, nivel de precio y la explicación en palabras (regla del 10 %) | `LEFT JOIN` con la fecha dentro, `manga_genero` unida consigo misma (C0–C5) |
| `usuario.php?id=` (CC7) | Ficha del usuario: encabezado, 8 totales, compras (Detalles, Recibo, Reembolsar), biblioteca con calificación y progreso, movimientos, paquetes y canjes, favoritos y carrito, lo que el panel le hizo; acciones: bloquear, rol, ajuste | `venta`, `biblioteca_usuario`, `movimiento_token`, `compra_token`, `codigo_token`, `bitacora_admin` |
| `_acciones_usuario.php` (CC7) | Acciones compartidas por `usuarios.php`, `usuario.php` y `ventas.php`: ajustar, activar/bloquear, rol y **reembolsar** | `CALL sp_ajustar_saldo`, `CALL sp_reembolsar_venta` |
| `bitacora.php` (CC7) | Bitácora: quién hizo qué y cuándo; filtros por administrador, acción (lista blanca) y rango; enlace al registro afectado | `bitacora_admin` ⨝ `usuario` |
| `autores_ventas.php` (CC7) | Como el desglose por género pero por autor, con explicación en palabras (`_explicacion.php`, común con géneros) | `manga_autor` en lugar de `manga_genero` (D0–D5) |
| `obra_ventas.php?id=` (CC7) | Ventas de una obra: tarjetas, línea por semana, calificaciones 0–5, lugar en cada uno de sus géneros, compradores (con reembolsos) | `YEARWEEK`, `GROUP BY valor`, `manga_genero` unida consigo misma |
| `clientes.php` (CC7) | Top 20 compradores, clientes nuevos por semana/mes (gráfica), inactivos con saldo (30 días sin comprar) | `SUM(EXISTS…)`, `NOT EXISTS` |

**Tablas con buscador y orden (CC5):** toda `<table class="tabla-interactiva">` recibe de `assets/js/tabla.js` (sin librerías) la
cajita «Buscar en la tabla» (sin acentos ni mayúsculas, contador «12 de 148 filas») y encabezados que ordenan al dar clic
(▲/▼; detecta números, fechas y texto; vacíos y «—» al final). `data-csv="nombre"` agrega «Descargar CSV» (lo visible, UTF-8 con BOM);
`<td data-orden>` da el valor para ordenar y `<th data-sin-orden>` deja fuera una columna. Las tablas pintadas después con `fetch`
se activan con `Tabla.activar(elemento)`. La usan las 12 consultas, ventas, reportes, desglose, movimientos, usuarios, autores,
géneros, paquetes, códigos y tomos. El catálogo (`mangas.php`) conserva su orden y paginación del servidor.
`usuarios.php?buscar=correo` abre la tabla ya filtrada (enlace del comprador en Ventas por día).

**Gráficas (CC5):** Chart.js **4.4.9** guardado en `assets/js/vendor/chart.umd.min.js` (sin CDN: funciona sin internet).
`assets/js/graficas.js` dibuja cada `<canvas data-grafica="linea|barras|barras-h|dona">` con los datos en JSON que escribe
`grafica()`; al imprimir las vuelve a dibujar con texto oscuro sobre blanco y abre las tablas plegables. `assets/js/ventas.js`
es el botón Detalles (escribe todo con `textContent`). El CSS de impresión está al final de `assets/css/admin.css`.

**Bitácora y reembolsos (CC7):**
- `bitacora($accion, $tabla, $id, $detalle)` de `_comun.php` escribe en `bitacora_admin` dentro de la transacción de la
  acción (`en_transaccion()`); las que van por procedimiento (ajuste, reembolso, datos al día) la escriben en cuanto el CALL
  termina bien. Registran: obra alta/editar (con lo que cambió)/activar/desactivar/borrar, tomo subir/borrar, autor, género,
  paquete, códigos, ajuste, bloquear/activar, cambio de rol, reembolso y demo_al_dia.
- **Reembolso:** «Detalles» de una venta (en Ventas por día y en la ficha) → motivo obligatorio → `sp_reembolsar_venta`:
  quita las obras de la biblioteca (y su progreso y calificación), marca `venta.estado = 'reembolsada'` con fecha, motivo
  y admin, devuelve los tokens con un movimiento `reembolso`. El detalle de la venta no se borra. Una venta reembolsada sale
  tachada con el sello REEMBOLSADA y **no cuenta** en reportes, consultas 1–5, `v_catalogo.ventas` ni `v_cuentas`; el cliente
  ve el reembolso en Mi cuenta y puede volver a comprar la obra.
- **Datos al día:** el botón de Inicio corre `sp_demo_al_dia(@dias)`: recorre hacia adelante todas las fechas para que la
  última venta quede en hoy (nunca resta, nada queda en el futuro). Si ya hay ventas de hoy, solo mueve lo anterior a hoy.

**Revisión final (CC8):**
- `mangas.php`: casillas de varios géneros (incluir / «sin»), modo «todos» (`IN (… GROUP BY id_manga HAVING COUNT(*) = ?)`) o
  «cualquiera» (`EXISTS … IN (?,?,…)`), excluidos con `NOT EXISTS`, varios autores; chips con ×. Acciones: Ver · Editar · Tomos ·
  Desactivar · Eliminar (deshabilitado si tiene ventas).
- Portada por URL: `_obra.php` la descarga con cURL (10 s, 5 MB), la valida con `getimagesizefromstring()` y la guarda como
  archivo; acepta `data:image`. Vista previa en el formulario y «Quitar portada».
- Las confirmaciones (`data-confirmar`) usan un cuadro propio del panel (`<dialog>`), no `confirm()`.
- `tomos.php`: miniaturas del tomo (`lector/imagen.php?mini=1`) y «Abrir en el lector». El administrador puede leer y bajar el PDF
  de cualquier obra sin comprarla (`puede_leer()` en `lector/_lector.php`); no guarda progreso.
- `herramientas/empaquetar.py`: arma `entregasinal\MangaStore_proyecto.zip` (sitio sin credenciales, BD completa, muestra del
  almacén, tomos de prueba, PDF y LEEME de instalación).

Reglas del almacén: las carpetas de las 148 obras originales (id ≤ 186597) **no se tocan**. Las obras nuevas
tienen su carpeta `almacen_mangas/<id>/tomo_NN/page_001.jpg …`; al eliminar un tomo o una obra nueva, su carpeta se mueve
a `almacen_mangas/_papelera/` (no se borra). Las portadas viejas reemplazadas se mueven a `htdocs/mangastore/_to_delete/`.
PHP de XAMPP: `upload_max_filesize = 512M`, `post_max_size = 512M`, `max_execution_time = 300`, `extension=zip`.

## Lado del usuario (tarea CC6)

### Reglas de acceso (se revisan SIEMPRE en el servidor)
- **Sesión:** cookie `MANGASTORE` con `httponly` y `samesite=Lax`; `session_regenerate_id(true)` al entrar. En la sesión solo
  va el id del usuario: nombre, rol, saldo y `activo` se leen de la base en cada petición.
- **Nunca se usa un id de usuario enviado por el navegador:** todo se hace con el de la sesión.
- **Cuenta bloqueada (`activo = 0`):** no puede entrar («Tu cuenta está bloqueada») y, si tenía sesión, se cierra en la siguiente petición.
- **Intentos:** 5 contraseñas malas seguidas en la sesión → esperar 60 s.
- **Cambios de datos:** solo por POST con token CSRF (campo `csrf` o encabezado `X-CSRF-Token`). Los GET no modifican nada.
- **`?volver=`** solo acepta rutas internas (`ruta_interna()`); cualquier otra cosa lleva a `index.php`.
- **Contenido:** el almacén está fuera de htdocs. Cada imagen y cada PDF los entrega PHP solo si `fn_puede_descargar(usuario, obra)` = 1.
  La ruta sale de las tablas `tomo` y `pagina` y se comprueba con `realpath` que quede dentro del almacén. Sin compra → 403.
- **Carpetas que no se sirven por HTTP** (`Require all denied`): `config/`, `inc/`, `lib/` y `_to_delete/`.

| Quién | Tienda y ficha | `cuenta/*`, `lector/*` | `admin/*` |
|---|---|---|---|
| Sin sesión | Sí (comprar manda a iniciar sesión) | Redirige a `cuenta/acceso.php?volver=` (imágenes: 403) | Redirige a acceso |
| Cliente | Sí | Sí; lector y PDF solo de obras compradas | 403 |
| Administrador | Sí | Sí (como cualquier usuario) | Sí |

### Páginas
| Página | Qué hace | Usa |
|---|---|---|
| `cuenta/acceso.php` | Pestañas Iniciar sesión / Crear cuenta (rol Cliente, contraseña ≥ 8, correo único); regresa a `?volver=` | `api/sesion.php`, `api/registro.php` |
| `cuenta/salir.php` | Cierra la sesión (POST + CSRF) | sesión |
| `obra.php?id=` | Ficha; autores y géneros enlazan al buscador con ese chip | `v_catalogo`, `fn_puede_descargar`, `calificacion`, `progreso_lectura` |
| `cuenta/carrito.php` | Obras, total, saldo y saldo después; Comprar; resumen de la venta | `api/carrito.php`, `api/comprar.php` |
| `cuenta/tokens.php` | Paquetes → pago de demostración (sin datos bancarios) → referencia DEMO-…; canje de códigos | `api/paquetes.php`, `api/comprar_paquete.php`, `api/canjear.php` |
| `cuenta/index.php` | Mi cuenta: saldo, historial de tokens con su origen, mis compras, paquetes y cambiar contraseña | `movimiento_token` + `JOIN`s, `venta`, `compra_token`, `api/clave.php` |
| `cuenta/biblioteca.php` | Obras compradas, «Continuar en tomo X pág. Y», Leer, PDF por tomo, calificación y filtro por texto | `biblioteca_usuario`, `progreso_lectura`, `calificacion` |
| `cuenta/favoritos.php` | Favoritos con Agregar al carrito / Quitar | `favorito`, `api/favorito.php` |
| `recibo.php?venta=` · `?paquete=` (CC7) | Recibo imprimible (ticket 80 mm o carta): folio V-000531 / DEMO-…, cliente, renglones, total, saldo antes y después, sello REEMBOLSADA; el paquete dice que fue un pago de demostración. Solo el dueño o un administrador (si no, 404) | `venta`, `detalle_venta`, `compra_token`, `movimiento_token`; `assets/css/recibo.css` |
| `lector/leer.php?m=&t=` | Lector: continuo o página por página, selector de tomo, ← →, contador, carga diferida; guarda y retoma el progreso | `api/progreso.php`, `lector/imagen.php` |
| `lector/imagen.php?m=&t=&p=` | Una página (tipo según el contenido, caché privada) | `fn_puede_descargar`, `tomo`, `pagina`, `realpath` |
| `lector/pdf_tomo.php?m=&t=` | Descarga `<Título> - Tomo NN.pdf` armado al vuelo | `lib/pdf_imagenes.php` |

### API (`api/`; todas responden `{ ok: true, … }` o `{ ok: false, error }`)
| Punto | Método | Hace |
|---|---|---|
| `sesion.php` | GET estado · POST `accion=entrar` / `salir` | `password_verify`; devuelve `{usuario: {id, nombre, rol, saldo}, carrito}` o `usuario: null` |
| `registro.php` | POST | `password_hash` + INSERT de cliente (correo repetido → mensaje claro) |
| `carrito.php` | GET · POST `agregar` / `quitar` | INSERT/DELETE en `carrito`; muestra el mensaje de `trg_carrito_antes_insertar` |
| `comprar.php` | POST | `CALL sp_comprar_carrito(usuario, @id_venta)` |
| `paquetes.php` | GET | Paquetes activos |
| `comprar_paquete.php` | POST | `CALL sp_comprar_paquete(usuario, paquete, @referencia)` |
| `canjear.php` | POST | `CALL sp_canjear_codigo(usuario, codigo, @valor)` |
| `favorito.php` | POST | Alterna el favorito (no deja marcar obras ya compradas) |
| `calificar.php` | POST valor 0–5 | `INSERT … ON DUPLICATE KEY UPDATE`; sin compra falla la llave foránea → 403 |
| `progreso.php` | POST tomo, página | `INSERT … ON DUPLICATE KEY UPDATE` |
| `mis_obras.php` | GET | ids de biblioteca, favoritos y carrito |
| `clave.php` | POST | Cambia la contraseña (pide la actual) |
| `_api.php` | — | `api_usuario()`, `api_post()` (POST + CSRF), `llamar_procedimiento()` (CALL, vaciar resultados y leer la variable de salida), `mensaje_bd()` |

Los mensajes de los procedimientos y del trigger (`SIGNAL SQLSTATE '45000'`) se muestran tal cual al usuario; cualquier otro
error de la base se anota en el registro de PHP y se responde un mensaje general.

### PDF del tomo
`lib/pdf_imagenes.php` es un generador propio (no FPDF): FPDF arma todo el documento en memoria y hay tomos de más de 1 GB.
Este escribe cada imagen directo a la salida: JPEG tal cual (DCTDecode), PNG sencillo tal cual (FlateDecode con predictor), y
PNG con transparencia o entrelazado y WEBP convertidos a JPEG con GD. Necesita `extension=gd` en php.ini (ya activa).

## Pendiente
- Nada del sitio: CC4, CC5, CC6 y CC7 están hechas. Falta solo el PDF final de presentación (C10, lo arma el chat).
- Opcional que no se hizo: un EVENT de MariaDB que corra `sp_demo_al_dia` solo (se corre con el botón de Inicio).
