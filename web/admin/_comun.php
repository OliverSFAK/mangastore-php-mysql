<?php
// MangaStore — admin/_comun.php
// Piezas comunes del panel del administrador:
//   - conexión y sesión (config/sesion.php): SOLO entra una cuenta con rol Administrador (requiere_admin);
//   - token CSRF para toda acción que modifica datos;
//   - el diseño: barra superior, menú lateral, avisos verde/rojo y el recuadro "¿Qué usa esta página?";
//   - funciones de apoyo: consultas preparadas, paginación, portadas y la papelera del almacén.
require __DIR__ . '/../config/sesion.php';

// Sin sesión → cuenta/acceso.php?volver=admin/...; con sesión de cliente → página 403.
$ADMIN = requiere_admin();
// Las acciones quedan a nombre del administrador que inició sesión (sp_ajustar_saldo guarda este id en movimiento_token).
define('ADMIN_ID', $ADMIN['id']);
// Las 148 obras originales tienen id <= 186597. Sus carpetas del almacén NO se tocan nunca:
// solo se crean (o se mandan a la papelera) carpetas de obras dadas de alta desde el panel.
const ULTIMA_OBRA_ORIGINAL = 186597;
const TIPOS   = ['Manga', 'Manhwa', 'Manhua', 'Novela Ligera', 'One-shot'];
const ESTADOS = ['Finalizado', 'En publicación', 'Cancelado'];

csrf_token();   // crea el token de la sesión si aún no existe

// Avisos que dejó la página anterior (después de un POST se redirige: patrón POST → redirección → GET).
$AVISOS = $_SESSION['avisos'] ?? [];
unset($_SESSION['avisos']);

// ============================ Acciones por POST =============================

function campo_csrf(): string {
    return "<input type='hidden' name='csrf' value='" . e(csrf_token()) . "'>";
}

/** true solo si llegó un POST con el token de la sesión. Ningún GET modifica datos. */
function es_post_valido(): bool {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return false;
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {   // PHP descarta todo si el envío pasa de post_max_size
        aviso('El archivo es más grande de lo que acepta PHP (post_max_size = ' . ini_get('post_max_size') . '). No se guardó nada.', false);
        return false;
    }
    if (!verificar_csrf()) {
        aviso('El formulario caducó (token CSRF distinto al de la sesión). Recarga la página y vuelve a intentarlo.', false);
        return false;
    }
    return true;
}

/** Agrega un aviso verde (ok) o rojo. $detalle es HTML ya escapado (tablas de antes/después, listas). */
function aviso(string $texto, bool $ok = true, string $detalle = ''): void {
    $GLOBALS['AVISOS'][] = ['texto' => $texto, 'ok' => $ok, 'detalle' => $detalle];
}

/** Guarda los avisos en la sesión y redirige con GET (así recargar la página no repite la acción). */
function volver(string $url): never {
    $_SESSION['avisos'] = $GLOBALS['AVISOS'];
    header('Location: ' . $url);
    exit;
}

/** Prepara y ejecuta una consulta; si falla lanza una excepción con el mensaje de la base. */
function ejecutar(mysqli $c, string $sql, string $tipos = '', ...$valores): mysqli_stmt {
    $s = $c->prepare($sql);
    if (!$s) throw new RuntimeException($c->error);
    if ($tipos !== '') $s->bind_param($tipos, ...$valores);
    if (!$s->execute()) throw new RuntimeException($s->error);
    return $s;
}
/** Primera fila de una consulta preparada (o null). */
function fila(mysqli $c, string $sql, string $tipos = '', ...$valores): ?array {
    return ejecutar($c, $sql, $tipos, ...$valores)->get_result()->fetch_assoc();
}
/** Todas las filas de una consulta preparada. */
function filas(mysqli $c, string $sql, string $tipos = '', ...$valores): array {
    return ejecutar($c, $sql, $tipos, ...$valores)->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ============================ Bitácora (CC7) ================================

/**
 * Anota una acción del panel en bitacora_admin a nombre del administrador de la sesión.
 * Se llama DENTRO de la transacción de la acción (antes del COMMIT): si la acción se deshace, su
 * renglón de bitácora también. $detalle va en palabras, p. ej. "Editó «Berserk»: puntaje 9.1→9.3".
 */
function bitacora(string $accion, string $tabla, $idRegistro, string $detalle): void {
    global $conexion;
    $id = $idRegistro === null ? null : mb_substr((string)$idRegistro, 0, 40);
    ejecutar($conexion, "INSERT INTO bitacora_admin (id_admin, accion, tabla_afectada, id_registro, detalle) VALUES (?, ?, ?, ?, ?)",
             'issss', ADMIN_ID, mb_substr($accion, 0, 40), mb_substr($tabla, 0, 40), $id, mb_substr($detalle, 0, 500));
}

/** Ejecuta $accion() en una transacción; $accion hace los cambios y llama a bitacora(). Si algo falla: ROLLBACK y relanza. */
function en_transaccion(callable $accion) {
    global $conexion;
    $conexion->begin_transaction();
    try {
        $r = $accion();
        $conexion->commit();
        return $r;
    } catch (Throwable $ex) {
        $conexion->rollback();
        throw $ex;
    }
}

/**
 * Reembolso de una venta (CALL sp_reembolsar_venta). El procedimiento abre y cierra su propia transacción
 * (MariaDB no anida transacciones), así que la bitácora se escribe en cuanto el CALL termina bien.
 * Devuelve [ok, mensaje].
 */
function reembolsar_venta(mysqli $c, int $idVenta, string $motivo): array {
    $motivo = trim($motivo);
    $v = fila($c, "SELECT v.id_venta, v.total_tokens, v.estado, u.id_usuario, u.nombre,
                          (SELECT GROUP_CONCAT(m.titulo ORDER BY m.titulo SEPARATOR ', ') FROM detalle_venta d
                             JOIN manga m ON m.id_manga = d.id_manga WHERE d.id_venta = v.id_venta) AS titulos
                     FROM venta v JOIN usuario u ON u.id_usuario = v.id_usuario WHERE v.id_venta = ?", 'i', $idVenta);
    $s = $c->prepare("CALL sp_reembolsar_venta(?, ?, ?)");
    $admin = ADMIN_ID;
    $s->bind_param('iis', $idVenta, $admin, $motivo);
    $ok = $s->execute();
    $error = $s->error;
    $s->close();
    if (!$ok) return [false, "La base rechazó el reembolso de la venta #$idVenta: $error"];
    $saldo = (int)fila($c, "SELECT saldo_tokens FROM usuario WHERE id_usuario = ?", 'i', $v['id_usuario'])['saldo_tokens'];
    bitacora('reembolso', 'venta', $idVenta, "Reembolsó la venta #$idVenta de {$v['nombre']} ({$v['titulos']}): +{$v['total_tokens']} tokens, "
           . "saldo nuevo $saldo. Motivo: $motivo");
    return [true, "Venta #$idVenta reembolsada: {$v['nombre']} recibió {$v['total_tokens']} tokens (saldo $saldo) y "
                . "«{$v['titulos']}» salió de su biblioteca; ya puede volver a comprarla."];
}

/** Enlace a la ficha de un usuario (admin/usuario.php). */
function liga_usuario($id, string $nombre, string $extra = ''): string {
    return "<a class='enlace' href='usuario.php?id=" . (int)$id . "' title='Ver la ficha de " . e($nombre) . "'>" . e($nombre) . "</a>$extra";
}

/** Sello de venta reembolsada (fecha y motivo en el título). */
function sello_reembolso(?string $fecha, ?string $motivo): string {
    return "<span class='sello-reembolso' title='" . e('Reembolsada el ' . substr((string)$fecha, 0, 16) . ': ' . $motivo) . "'>REEMBOLSADA</span>";
}

// ============================ Diseño ========================================

const MENU = [
    'Panel'             => ['inicio' => ['Inicio', 'index.php'], 'bitacora' => ['Bitácora', 'bitacora.php']],
    'Catálogo'          => ['catalogo' => ['Catálogo', 'mangas.php'], 'alta' => ['Alta de obra', 'alta_manga.php'],
                            'tomos' => ['Tomos', 'tomos.php'], 'autores' => ['Autores', 'autores.php'],
                            'generos' => ['Géneros', 'generos.php']],
    'Tokens y usuarios' => ['usuarios' => ['Usuarios y tokens', 'usuarios.php'], 'paquetes' => ['Paquetes', 'paquetes.php'],
                            'codigos' => ['Códigos', 'codigos.php'], 'movimientos' => ['Movimientos', 'movimientos.php']],
    'Información'       => ['consultas' => ['Consultas', 'consultas.php'], 'ventas' => ['Ventas por día', 'ventas.php'],
                            'reportes' => ['Reportes', 'reportes.php'],
                            'generos_ventas' => ['Ventas por género', 'generos_ventas.php'],
                            'autores_ventas' => ['Ventas por autor', 'autores_ventas.php'],
                            'clientes' => ['Clientes', 'clientes.php']],
];

/**
 * Abre la página: barra superior, menú lateral con la sección actual resaltada, título, avisos y el
 * recuadro plegable "¿Qué usa esta página?" con las tablas, vistas y procedimientos (lo pregunta el profesor).
 */
function encabezado(string $titulo, string $seccion, array $usa, string $subtitulo = ''): void {
    global $AVISOS, $ADMIN;
    echo "<!DOCTYPE html>\n<html lang='es'>\n<head>\n<meta charset='UTF-8'>\n"
       . "<meta name='viewport' content='width=device-width, initial-scale=1.0'>\n"
       . "<title>" . e($titulo) . " · Admin MangaStore</title>\n"
       . "<link rel='stylesheet' href='../assets/css/mangastore.css'>\n<link rel='stylesheet' href='../assets/css/admin.css'>\n"
       . "<script>const SIN_PORTADA = " . json_encode(sin_portada()) . ";"
       . " function portadaRota(img) { img.outerHTML = SIN_PORTADA; }</script>\n</head>\n<body class='admin'>\n";
    echo "<header class='admin-barra'>
  <a class='logo' href='../index.php' title='Ir a la tienda'><img src='../assets/mascota/chibi.svg' alt=''><span>MANGA<b>STORE</b></span></a>
  <span class='rotulo'>Panel del administrador</span>
  <div class='derecha'><span>Sesión de <b>" . e($ADMIN['nombre']) . "</b> · " . e($ADMIN['email']) . " · id " . ADMIN_ID . "</span>
    <a class='btn btn-borde btn-chico' href='../index.php'>Ver tienda</a>
    <form method='POST' action='../cuenta/salir.php' style='margin:0'>" . campo_csrf() . "<button class='btn btn-borde btn-chico'>Salir</button></form></div>
</header>\n<div class='admin-cuerpo'>\n<nav class='admin-menu' aria-label='Secciones del panel'>\n";
    foreach (MENU as $grupo => $items) {
        echo "<h4>" . e($grupo) . "</h4>\n";
        foreach ($items as $clave => [$texto, $url]) {
            if ($url === null) echo "<span class='pronto' title='Llega en la siguiente fase (CC5)'>" . e($texto) . "<small>próximamente</small></span>\n";
            else echo "<a href='$url'" . ($clave === $seccion ? " class='activo' aria-current='page'" : '') . ">" . e($texto) . "</a>\n";
        }
    }
    echo "</nav>\n<main class='admin-principal'>\n<h1>" . e($titulo) . "</h1>\n";
    if ($subtitulo !== '') echo "<p class='sub'>$subtitulo</p>\n";
    foreach ($AVISOS as $a) {
        echo "<div class='aviso " . ($a['ok'] ? 'ok' : 'error') . "' role='" . ($a['ok'] ? 'status' : 'alert') . "'><div>"
           . "<b>" . e($a['texto']) . "</b>" . ($a['detalle'] ? "<div class='detalle'>{$a['detalle']}</div>" : '') . "</div></div>\n";
    }
    echo "<details class='usa'><summary>¿Qué usa esta página?</summary><ul>";
    foreach ($usa as $u) echo "<li>$u</li>";   // texto fijo escrito en cada página (puede llevar <code>)
    echo "</ul></details>\n";
}

function pie(): void {
    // Toda forma con data-confirmar pide confirmación antes de enviarse (eliminar, desactivar...).
    // tabla.js: buscador y orden por encabezado en toda <table class='tabla-interactiva'>.
    echo "</main>\n</div>\n<script src='../assets/js/tabla.js'></script>\n<script>
// Confirmación en un cuadro del propio panel (no el confirm() del navegador): dice qué se va a hacer y espera Sí / Cancelar.
const dlg = document.createElement('dialog');
dlg.className = 'dialogo-confirmar';
dlg.innerHTML = '<form method=dialog><p class=dialogo-titulo>Confirma la acción</p><p class=dialogo-texto></p>'
  + '<div class=botonera><button class=\"btn btn-borde\" value=no>Cancelar</button><button class=\"btn btn-principal\" value=si>Sí, continuar</button></div></form>';
document.body.append(dlg);
document.addEventListener('submit', ev => {
  const f = ev.target, msg = f.dataset.confirmar;
  if (!msg || f.dataset.confirmado) return;
  ev.preventDefault();
  const peligro = /^¿(Eliminar|Quitar|Reembolsar|Bloquear)/i.test(msg);
  dlg.querySelector('.dialogo-texto').textContent = msg;
  dlg.querySelector('.dialogo-titulo').textContent = peligro ? 'Esta acción no se puede deshacer' : 'Confirma la acción';
  const si = dlg.querySelector('button[value=si]');
  si.className = 'btn ' + (peligro ? 'btn-rojo' : 'btn-principal');
  si.textContent = peligro ? 'Sí, ' + msg.match(/^¿(\S+)/)[1].toLowerCase() : 'Sí, continuar';
  dlg.returnValue = '';
  dlg.onclose = () => { if (dlg.returnValue === 'si') { f.dataset.confirmado = '1'; ev.submitter ? f.requestSubmit(ev.submitter) : f.requestSubmit(); } };
  dlg.showModal();
});
// Listas de casillas con una cajita para filtrar (autores y géneros en el alta y la edición).
document.querySelectorAll('.casillas').forEach(caja => {
  const filtro = caja.querySelector('.filtro-lista'), resumen = caja.querySelector('.resumen');
  const norm = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  const pintar = () => {
    const marcados = [...caja.querySelectorAll('input:checked')].map(i => i.closest('label').textContent.trim());
    caja.querySelectorAll('label').forEach(l => l.classList.toggle('marcado', l.querySelector('input').checked));
    if (resumen) resumen.textContent = marcados.length ? 'Seleccionados: ' + marcados.join(' · ') : 'Ninguno seleccionado';
  };
  if (filtro) filtro.addEventListener('input', () => {
    const q = norm(filtro.value);
    caja.querySelectorAll('label').forEach(l => { l.style.display = norm(l.textContent).includes(q) || l.querySelector('input').checked ? '' : 'none'; });
  });
  caja.addEventListener('change', pintar); pintar();
});
</script>\n</body>\n</html>";
}

/** Imprime cualquier resultado de mysqli como tabla (consultas del administrador). Con tabla-interactiva: buscador y orden (tabla.js). */
function tabla_resultado(mysqli_result $res): void {
    if ($res->num_rows === 0) { echo "<p class='cuenta-filas'>(sin filas)</p>"; return; }
    echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr>";
    foreach ($res->fetch_fields() as $c) echo "<th>" . e($c->name) . "</th>";
    echo "</tr></thead><tbody>";
    while ($f = $res->fetch_row()) {
        echo "<tr>";
        foreach ($f as $v) echo is_numeric($v) ? "<td class='num'>" . e($v) . "</td>" : "<td>" . e($v ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    echo "</tbody></table></div>";      // el contador de filas lo escribe tabla.js junto al buscador
}

/** URL de la página actual cambiando algunos parámetros GET (los filtros se conservan). null o '' = quitar. */
function url_con(array $cambios): string {
    $q = array_merge($_GET, $cambios);
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    return '?' . http_build_query($q);
}

/** Enlaces de paginación: « 1 … 4 5 [6] 7 8 … 12 » */
function paginacion(int $total, int $porPagina, int $pagina): void {
    $paginas = max(1, (int)ceil($total / $porPagina));
    if ($paginas <= 1) return;
    echo "<nav class='paginacion' aria-label='Páginas'>";
    if ($pagina > 1) echo "<a href='" . e(url_con(['p' => $pagina - 1])) . "'>«</a>";
    $hueco = false;
    for ($i = 1; $i <= $paginas; $i++) {
        if ($i === 1 || $i === $paginas || abs($i - $pagina) <= 2) {
            echo $i === $pagina ? "<span class='actual'>$i</span>" : "<a href='" . e(url_con(['p' => $i])) . "'>$i</a>";
            $hueco = false;
        } elseif (!$hueco) { echo "<span class='hueco'>…</span>"; $hueco = true; }
    }
    if ($pagina < $paginas) echo "<a href='" . e(url_con(['p' => $pagina + 1])) . "'>»</a>";
    echo "</nav>";
}

/** Número de página pedido (?p=), al menos 1. */
function pagina_actual(): int { return max(1, (int)($_GET['p'] ?? 1)); }

// ============================ Portadas ======================================

function sin_portada(): string {
    return "<div class='sin-portada'><img src='../assets/mascota/chibi_nada.svg' alt=''><span>Sin portada</span></div>";
}
/** Ruta usable desde admin/: portada local (assets/...) o URL http(s). Cualquier otra cosa (p. ej. un data: cortado) = ''. */
function url_portada(?string $p): string {
    $p = (string)$p;
    if (preg_match('~^https?://~i', $p)) return $p;
    if (str_starts_with($p, 'assets/')) return '../' . $p;
    return '';
}
/** Miniatura con el recuadro "Sin portada" si no hay imagen o si no carga. */
function html_portada(?string $portada, string $clase = 'miniatura'): string {
    $src = url_portada($portada);
    $img = $src === '' ? sin_portada() : "<img src='" . e($src) . "' alt='' loading='lazy' onerror='portadaRota(this)'>";
    return "<div class='$clase'>$img</div>";
}

// ============================ Almacén y papelera ============================

function es_obra_nueva(int $id): bool { return $id > ULTIMA_OBRA_ORIGINAL; }

/** Ruta absoluta dentro del almacén de páginas (fuera de htdocs, ver config/credenciales.php). */
function ruta_almacen(string $relativa = ''): string {
    global $RUTA_ALMACEN;
    return rtrim($RUTA_ALMACEN, '/\\') . ($relativa !== '' ? '/' . $relativa : '');
}

/**
 * Manda una carpeta de una obra NUEVA a almacen_mangas/_papelera/<nombre> (no se borra nada).
 * Devuelve la ruta relativa de destino, o null si no había carpeta. Nunca toca obras originales.
 */
function a_papelera(string $relativa, string $nombre): ?string {
    if (!preg_match('~^(\d+)(/tomo_\d+)?$~', $relativa, $m) || !es_obra_nueva((int)$m[1])) {
        throw new RuntimeException("La carpeta $relativa es de una obra original: no se toca.");
    }
    $origen = ruta_almacen($relativa);
    if (!is_dir($origen)) return null;
    $papelera = ruta_almacen('_papelera');
    if (!is_dir($papelera) && !mkdir($papelera, 0777, true)) throw new RuntimeException('No se pudo crear la papelera del almacén.');
    $destino = "$papelera/$nombre";
    if (!rename($origen, $destino)) throw new RuntimeException("No se pudo mover $relativa a la papelera.");
    return "_papelera/$nombre";
}

/** Mueve un archivo publicado (p. ej. una portada vieja) a htdocs/mangastore/_to_delete/ en lugar de borrarlo. */
function a_to_delete(string $archivo, string $subcarpeta): void {
    if (!is_file($archivo)) return;
    $dir = __DIR__ . '/../_to_delete/' . $subcarpeta;
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    rename($archivo, $dir . '/' . date('Ymd_His_') . basename($archivo));
}

/** Mensaje claro para los errores de subida de PHP. */
function error_subida(int $codigo): string {
    return match ($codigo) {
        UPLOAD_ERR_INI_SIZE   => 'El archivo pasa del límite de PHP (upload_max_filesize = ' . ini_get('upload_max_filesize') . ').',
        UPLOAD_ERR_FORM_SIZE  => 'El archivo pasa del tamaño permitido por el formulario.',
        UPLOAD_ERR_PARTIAL    => 'El archivo llegó incompleto; vuelve a subirlo.',
        UPLOAD_ERR_NO_FILE    => 'No se eligió ningún archivo.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo guardar el archivo temporal.',
        default               => "Error al subir el archivo (código $codigo).",
    };
}
