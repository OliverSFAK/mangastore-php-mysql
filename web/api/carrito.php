<?php
// MangaStore — api/carrito.php
//   GET                              → obras del carrito, total, saldo y saldo después
//   POST accion=agregar, id_manga    → INSERT en carrito (el trigger trg_carrito_antes_insertar rechaza
//                                      obras que ya posee o que están desactivadas, y aquí se muestra su mensaje)
//   POST accion=quitar,  id_manga    → DELETE de esa obra del carrito
require __DIR__ . '/_api.php';

$u = api_usuario();

function carrito_de(int $idUsuario): array {
    $obras = consultar("SELECT m.id_manga AS id, m.titulo, m.tipo, m.precio_base_tokens AS precio, m.volumenes, m.activo,
                               COALESCE(m.portada_local, m.url_imagen) AS portada,
                               (SELECT n.nombre FROM nivel_precio n WHERE n.tokens = m.precio_base_tokens LIMIT 1) AS nivel
                          FROM carrito c JOIN manga m ON m.id_manga = c.id_manga
                         WHERE c.id_usuario = ? ORDER BY c.fecha_agregado", 'i', $idUsuario);
    foreach ($obras as &$o) { $o['id'] = (int)$o['id']; $o['precio'] = (int)$o['precio']; $o['volumenes'] = (int)$o['volumenes']; $o['activo'] = (bool)$o['activo']; }
    return $obras;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $obras = carrito_de($u['id']);
    $total = array_sum(array_column($obras, 'precio'));
    responder(['ok' => true, 'obras' => $obras, 'total' => $total, 'saldo' => $u['saldo'],
               'saldo_despues' => $u['saldo'] - $total, 'carrito' => count($obras)]);
}

$d = api_post();
$accion = (string)($d['accion'] ?? '');
$idManga = (int)($d['id_manga'] ?? 0);
if ($idManga <= 0) api_error('Falta la obra.');

if ($accion === 'agregar') {
    $m = consultar_una("SELECT titulo, volumenes FROM manga WHERE id_manga = ?", 'i', $idManga);
    if (!$m) api_error('Esa obra no existe.', 404);
    if ((int)$m['volumenes'] === 0) api_error('Esa obra todavía no tiene tomos: no está a la venta.');
    $s = $conexion->prepare("INSERT INTO carrito (id_usuario, id_manga) VALUES (?, ?)");
    $s->bind_param('ii', $u['id'], $idManga);
    if (!$s->execute()) {
        if ($s->errno === 1062) api_error('Esa obra ya está en tu carrito.', 409, api_estado($u['id']));      // llave primaria (usuario, obra)
        api_error(mensaje_bd($s->sqlstate, $s->error, 'No se pudo agregar al carrito.'), 409);                 // mensaje del trigger
    }
    $s->close();
    responder(['ok' => true, 'mensaje' => "«{$m['titulo']}» se agregó al carrito.", 'en_carrito' => true] + api_estado($u['id']));
}
if ($accion === 'quitar') {
    $s = $conexion->prepare("DELETE FROM carrito WHERE id_usuario = ? AND id_manga = ?");
    $s->bind_param('ii', $u['id'], $idManga);
    $s->execute();
    $s->close();
    responder(['ok' => true, 'mensaje' => 'Se quitó del carrito.', 'en_carrito' => false] + api_estado($u['id']));
}
api_error('Acción desconocida.');
