<?php
// MangaStore — api/progreso.php: POST id_manga, tomo, pagina → guarda la última página leída (una fila por obra).
// progreso_lectura solo existe para obras compradas (llave foránea a biblioteca_usuario) y para tomos que existen.
require __DIR__ . '/_api.php';

$u = api_usuario();
$d = api_post();
$idManga = (int)($d['id_manga'] ?? 0);
$tomo = (int)($d['tomo'] ?? 0);
$pagina = (int)($d['pagina'] ?? 0);

$t = consultar_una("SELECT total_paginas FROM tomo WHERE id_manga = ? AND numero_tomo = ?", 'ii', $idManga, $tomo);
if (!$t) api_error('Ese tomo no existe.', 404);
$pagina = max(1, min($pagina, (int)$t['total_paginas']));

$s = $conexion->prepare("INSERT INTO progreso_lectura (id_usuario, id_manga, numero_tomo, numero_pagina) VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE numero_tomo = VALUES(numero_tomo), numero_pagina = VALUES(numero_pagina)");
$s->bind_param('iiii', $u['id'], $idManga, $tomo, $pagina);
if (!$s->execute()) {
    if ($s->errno === 1452) api_error('Esa obra no está en tu biblioteca.', 403);
    api_error(mensaje_bd($s->sqlstate, $s->error, 'No se pudo guardar el progreso.'), 500);
}
responder(['ok' => true, 'tomo' => $tomo, 'pagina' => $pagina]);
