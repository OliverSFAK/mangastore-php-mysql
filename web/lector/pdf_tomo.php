<?php
// MangaStore — lector/pdf_tomo.php?m=&t=: arma y descarga el PDF de un tomo (una página del PDF por cada imagen).
// Solo para quien compró la obra (fn_puede_descargar). Las rutas salen de las tablas tomo y pagina.
// El PDF se genera al vuelo con lib/pdf_imagenes.php y se envía conforme se arma (no se guarda en el servidor).
require __DIR__ . '/_lector.php';
require __DIR__ . '/../lib/pdf_imagenes.php';

abrir_sesion(true);                    // suelta la sesión: mientras se descarga el PDF el usuario puede seguir navegando
$u = usuario_actual();
$m = entero_get('m');
$t = entero_get('t');

function error_pdf(int $codigo, string $titulo, string $texto): never {
    require_once __DIR__ . '/../inc/plantilla.php';
    pagina_error($codigo, $titulo, $texto);
}

if (!$u) {
    header('Location: ' . base_url() . 'cuenta/acceso.php?volver=' . urlencode("obra.php?id=$m"));
    exit;
}
if (!puede_leer($u, $m)) error_pdf(403, 'Esta obra no está en tu biblioteca', 'Solo se puede descargar el PDF de las obras que compraste.');

$obra = consultar_una("SELECT m.titulo, t.total_paginas,
                              (SELECT GROUP_CONCAT(a.nombre ORDER BY a.nombre SEPARATOR '; ') FROM manga_autor ma
                                 JOIN autor a ON a.id_autor = ma.id_autor WHERE ma.id_manga = m.id_manga) AS autores
                         FROM manga m JOIN tomo t ON t.id_manga = m.id_manga
                        WHERE m.id_manga = ? AND t.numero_tomo = ?", 'ii', $m, $t);
if (!$obra) error_pdf(404, 'Ese tomo no existe', 'La obra no tiene un tomo con ese número.');

set_time_limit(900);                   // un tomo de ~400 páginas (300 MB) tarda; los más grandes pasan de 1 GB

// 1) Revisar TODAS las páginas antes de enviar nada: si una no se puede usar, todavía se puede mostrar el error.
$paginas = paginas_del_tomo($m, $t);
if (count($paginas) !== (int)$obra['total_paginas']) {
    error_pdf(500, 'Faltan páginas en el almacén', 'El tomo tiene ' . (int)$obra['total_paginas'] . ' páginas registradas pero solo se encontraron '
              . count($paginas) . ' archivos. Avisa al administrador.');
}
try {
    $plan = array_map(fn($p) => PdfImagenes::analizar($p['ruta']), $paginas);
} catch (RuntimeException $ex) {
    error_log('MangaStore PDF: ' . $ex->getMessage());
    error_pdf(500, 'No se pudo armar el PDF', 'Una página del tomo no se puede convertir (' . $ex->getMessage() . '). Avisa al administrador.');
}

// 2) Enviar. Nombre del archivo: "<Título> - Tomo NN.pdf" (sin los caracteres que Windows no acepta).
$titulo = trim(preg_replace('~\s+~u', ' ', preg_replace('~[\\\\/:*?"<>|\x00-\x1F]+~u', ' ', $obra['titulo'])));
$nombre = sprintf('%s - Tomo %02d.pdf', $titulo, $t);
$ascii = preg_replace('~[^A-Za-z0-9 ._()\-]+~', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre) ?: 'tomo.pdf');
while (ob_get_level()) ob_end_clean();          // sin búfer de PHP: lo que se escribe sale de inmediato
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Paginas: ' . count($plan));

$pdf = new PdfImagenes(fopen('php://output', 'wb'));
try {
    foreach ($plan as $pagina) {
        $pdf->agregar($pagina);
        if (connection_aborted()) exit;         // el usuario canceló la descarga
    }
    $pdf->terminar(sprintf('%s - Tomo %02d', $obra['titulo'], $t), (string)$obra['autores']);
} catch (Throwable $ex) {
    error_log('MangaStore PDF (a media descarga): ' . $ex->getMessage());       // el archivo queda incompleto y el lector de PDF lo avisará
}
