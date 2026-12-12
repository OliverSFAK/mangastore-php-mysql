<?php
// MangaStore — api/calificar.php: POST id_manga, valor (0 a 5) → guarda o cambia la calificación del usuario.
// Solo quien compró la obra puede calificarla, y eso lo impone la base: calificacion tiene una llave foránea
// compuesta (id_usuario, id_manga) hacia biblioteca_usuario. Sin compra, el INSERT falla.
require __DIR__ . '/_api.php';

$u = api_usuario();
$d = api_post();
$idManga = (int)($d['id_manga'] ?? 0);
$valor = $d['valor'] ?? null;
if (!is_numeric($valor) || (int)$valor != $valor || $valor < 0 || $valor > 5) api_error('La calificación es un número entero de 0 a 5.');
$valor = (int)$valor;

$s = $conexion->prepare("INSERT INTO calificacion (id_usuario, id_manga, valor) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE valor = VALUES(valor), fecha = NOW()");
$s->bind_param('iii', $u['id'], $idManga, $valor);
if (!$s->execute()) {
    if ($s->errno === 1452) api_error('Solo puedes calificar obras que están en tu biblioteca.', 403);   // falla la llave foránea
    api_error(mensaje_bd($s->sqlstate, $s->error, 'No se pudo guardar la calificación.'), 500);
}
$s->close();
$r = consultar_una("SELECT ROUND(AVG(valor), 1) AS promedio, COUNT(*) AS votos FROM calificacion WHERE id_manga = ?", 'i', $idManga);
responder(['ok' => true, 'valor' => $valor, 'promedio' => (float)$r['promedio'], 'votos' => (int)$r['votos'],
           'mensaje' => "Calificación guardada: $valor de 5."]);
