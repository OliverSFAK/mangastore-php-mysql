<?php
// MangaStore — lector/_lector.php: permisos y rutas del lector (lo usan leer.php, imagen.php y pdf_tomo.php).
// El almacén de páginas está FUERA de htdocs: ningún archivo se puede pedir directo por URL. Cada imagen la
// entrega PHP después de comprobar, en el servidor, que el usuario de la sesión compró la obra.
require_once __DIR__ . '/../config/sesion.php';

/** Parámetro GET que debe ser un entero positivo escrito solo con dígitos; cualquier otra cosa ("../", "5 OR 1=1", arreglos) vale 0. */
function entero_get(string $nombre): int {
    $v = $_GET[$nombre] ?? '';
    return is_string($v) && ctype_digit($v) && strlen($v) <= 9 ? (int)$v : 0;
}

/** ¿El cliente tiene la obra en su biblioteca? Lo decide la función de la base fn_puede_descargar. */
function la_compro(int $idUsuario, int $idManga): bool {
    $f = consultar_una("SELECT fn_puede_descargar(?, ?) AS puede", 'ii', $idUsuario, $idManga);
    return (bool)($f['puede'] ?? false);
}

/**
 * ¿Puede ver las páginas? Un cliente, solo si la compró (fn_puede_descargar). Un administrador, siempre: así revisa
 * desde el panel que un tomo se subió bien sin comprar la obra (no cuenta como compra ni guarda progreso).
 */
function puede_leer(array $u, int $idManga): bool {
    return !empty($u['admin']) || la_compro($u['id'], $idManga);
}

/** true si lo está viendo un administrador que NO la compró (vista de revisión). */
function es_vista_admin(array $u, int $idManga): bool {
    return !empty($u['admin']) && !la_compro($u['id'], $idManga);
}

/**
 * Ruta absoluta de un archivo del almacén, o null. La carpeta y el nombre SIEMPRE vienen de las tablas tomo y
 * pagina (nunca de texto del usuario); aun así se comprueba con realpath que el resultado quede dentro del almacén.
 */
function ruta_en_almacen(string $carpeta, string $archivo): ?string {
    global $RUTA_ALMACEN;
    $raiz = realpath($RUTA_ALMACEN);
    $ruta = realpath($RUTA_ALMACEN . '/' . $carpeta . '/' . $archivo);
    if ($raiz === false || $ruta === false || !is_file($ruta)) return null;
    $prefijo = $raiz . DIRECTORY_SEPARATOR;
    $dentro = DIRECTORY_SEPARATOR === '\\' ? strncasecmp($ruta, $prefijo, strlen($prefijo)) === 0     // Windows no distingue mayúsculas
                                           : strncmp($ruta, $prefijo, strlen($prefijo)) === 0;
    return $dentro ? $ruta : null;
}

/** Páginas de un tomo en orden, con su ruta comprobada: [['numero' => 1, 'ruta' => 'D:/…/page_001.jpg'], …]. */
function paginas_del_tomo(int $idManga, int $tomo): array {
    $filas = consultar("SELECT p.numero_pagina, p.archivo, t.ruta_carpeta
                          FROM pagina p JOIN tomo t ON t.id_manga = p.id_manga AND t.numero_tomo = p.numero_tomo
                         WHERE p.id_manga = ? AND p.numero_tomo = ? ORDER BY p.numero_pagina", 'ii', $idManga, $tomo);
    $paginas = [];
    foreach ($filas as $f) {
        $ruta = ruta_en_almacen($f['ruta_carpeta'], $f['archivo']);
        if ($ruta !== null) $paginas[] = ['numero' => (int)$f['numero_pagina'], 'ruta' => $ruta];
    }
    return $paginas;
}
