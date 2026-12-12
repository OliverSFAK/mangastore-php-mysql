<?php
// MangaStore — lector/imagen.php?m=&t=&p=: entrega UNA página de un tomo, solo a quien compró la obra.
//   sin sesión o sin compra → 403        la página no existe → 404
// Los tres parámetros deben ser números (solo dígitos): con "p=../../" queda p = 0 y no hay tal página (404).
// La ruta se arma con lo que dicen las tablas tomo y pagina, y se comprueba que quede dentro del almacén.
require __DIR__ . '/_lector.php';

function fin(int $codigo, string $texto): never {
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    exit($texto);
}

abrir_sesion(true);            // solo lee la sesión y la suelta: el lector pide muchas imágenes a la vez
$u = usuario_actual();
if (!$u) fin(403, '403 · Inicia sesión para leer.');

$m = entero_get('m');
$t = entero_get('t');
$p = entero_get('p');
if (!puede_leer($u, $m)) fin(403, '403 · Esta obra no está en tu biblioteca.');   // fn_puede_descargar (el administrador puede revisar cualquiera)

$f = consultar_una("SELECT t.ruta_carpeta, p.archivo
                      FROM pagina p JOIN tomo t ON t.id_manga = p.id_manga AND t.numero_tomo = p.numero_tomo
                     WHERE p.id_manga = ? AND p.numero_tomo = ? AND p.numero_pagina = ?", 'iii', $m, $t, $p);
$ruta = $f ? ruta_en_almacen($f['ruta_carpeta'], $f['archivo']) : null;
if ($ruta === null) fin(404, '404 · Esa página no existe.');

$info = @getimagesize($ruta);                    // el tipo sale del contenido, no de la extensión del nombre
if (!$info) fin(404, '404 · El archivo no es una imagen.');

// ?mini=1: miniatura de 240 px de ancho (cuadrícula de páginas del panel). Se genera con GD una vez y se guarda en la
// carpeta temporal del sistema (fuera de htdocs); si GD no puede con el archivo, se manda la imagen completa.
if (isset($_GET['mini']) && function_exists('imagecreatefromstring')) {
    $cache = sys_get_temp_dir() . '/mangastore_mini/' . md5($ruta . '|' . filemtime($ruta)) . '.jpg';
    if (!is_file($cache)) {
        $orig = @imagecreatefromstring((string)file_get_contents($ruta));
        if ($orig) {
            $ancho = 240; $alto = max(1, (int)round(imagesy($orig) * $ancho / max(1, imagesx($orig))));
            $mini = imagecreatetruecolor($ancho, $alto);
            imagefill($mini, 0, 0, imagecolorallocate($mini, 255, 255, 255));
            imagecopyresampled($mini, $orig, 0, 0, 0, 0, $ancho, $alto, imagesx($orig), imagesy($orig));
            @mkdir(dirname($cache), 0777, true);
            imagejpeg($mini, $cache, 78);
        }
    }
    if (is_file($cache)) { $ruta = $cache; $info['mime'] = 'image/jpeg'; }
}

// Caché privada: el navegador del usuario puede guardarla; un proxy compartido no.
$modificado = filemtime($ruta);
header('Cache-Control: private, max-age=86400');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modificado) . ' GMT');
if (strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '') >= $modificado) { http_response_code(304); exit; }
header('Content-Type: ' . $info['mime']);
header('Content-Length: ' . filesize($ruta));
header('X-Content-Type-Options: nosniff');
while (ob_get_level()) ob_end_clean();
readfile($ruta);
