<?php
// MangaStore — api/favorito.php: POST id_manga → alterna la obra en favoritos (la pone o la quita).
// Favoritos es la lista de "quiero comprar": una obra que ya está en la biblioteca no se marca
// (y sp_comprar_carrito quita de favoritos lo que se compra).
require __DIR__ . '/_api.php';

$u = api_usuario();
$d = api_post();
$idManga = (int)($d['id_manga'] ?? 0);

$m = consultar_una("SELECT m.titulo, fn_puede_descargar(?, m.id_manga) AS comprada,
                           EXISTS (SELECT 1 FROM favorito f WHERE f.id_usuario = ? AND f.id_manga = m.id_manga) AS favorita
                      FROM manga m WHERE m.id_manga = ?", 'iii', $u['id'], $u['id'], $idManga);
if (!$m) api_error('Esa obra no existe.', 404);

if ($m['favorita']) {
    $s = $conexion->prepare("DELETE FROM favorito WHERE id_usuario = ? AND id_manga = ?");
    $s->bind_param('ii', $u['id'], $idManga);
    $s->execute();
    responder(['ok' => true, 'favorito' => false, 'mensaje' => "«{$m['titulo']}» se quitó de tus favoritos."]);
}
if ($m['comprada']) api_error('Esa obra ya está en tu biblioteca.', 409);
$s = $conexion->prepare("INSERT INTO favorito (id_usuario, id_manga) VALUES (?, ?)");
$s->bind_param('ii', $u['id'], $idManga);
if (!$s->execute()) api_error(mensaje_bd($s->sqlstate, $s->error, 'No se pudo guardar el favorito.'), 500);
responder(['ok' => true, 'favorito' => true, 'mensaje' => "«{$m['titulo']}» se agregó a tus favoritos."]);
