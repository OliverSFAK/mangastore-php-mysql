<?php
// MangaStore — api/mis_obras.php: GET → ids de las obras del usuario en su biblioteca, sus favoritos y su carrito.
// La tienda lo usa para pintar el estado de cada tarjeta ("En tu biblioteca", corazón, "En el carrito").
require __DIR__ . '/_api.php';

$u = usuario_actual();
if (!$u) responder(['ok' => true, 'biblioteca' => [], 'favoritos' => [], 'carrito' => []]);
$ids = fn(string $tabla) => array_map('intval', array_column(
    consultar("SELECT id_manga FROM $tabla WHERE id_usuario = ?", 'i', $u['id']), 'id_manga'));   // nombre de tabla fijo en el código
responder(['ok' => true, 'biblioteca' => $ids('biblioteca_usuario'), 'favoritos' => $ids('favorito'), 'carrito' => $ids('carrito')]);
