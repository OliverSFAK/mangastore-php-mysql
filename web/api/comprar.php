<?php
// MangaStore — api/comprar.php: POST → compra todo el carrito con tokens (CALL sp_comprar_carrito).
// El procedimiento hace todo en una transacción: revisa el saldo, crea la venta y su detalle, pone las obras en la
// biblioteca, descuenta el saldo, anota el movimiento y vacía el carrito. Si algo falla, no cambia nada (todo o nada).
require __DIR__ . '/_api.php';

$u = api_usuario();
api_post();

// El único dato que recibe es el id del usuario, y sale de la sesión: no hay forma de comprar a nombre de otro.
[$ok, $resultado] = llamar_procedimiento("CALL sp_comprar_carrito(?, @id_venta)", 'i', [$u['id']], '@id_venta');
if (!$ok) {
    // p. ej. "Saldo insuficiente", "El carrito está vacío", "La cuenta está bloqueada": el mensaje del SIGNAL tal cual
    api_error($resultado, 409, ['sin_saldo' => $resultado === 'Saldo insuficiente'] + api_estado($u['id']));
}
$idVenta = (int)$resultado;

$venta = consultar_una("SELECT id_venta, total_tokens, fecha_venta FROM venta WHERE id_venta = ? AND id_usuario = ?", 'ii', $idVenta, $u['id']);
$obras = consultar("SELECT m.id_manga AS id, m.titulo, d.precio_tokens AS precio
                      FROM detalle_venta d JOIN manga m ON m.id_manga = d.id_manga WHERE d.id_venta = ? ORDER BY m.titulo", 'i', $idVenta);
responder(['ok' => true, 'id_venta' => $idVenta, 'total' => (int)$venta['total_tokens'], 'fecha' => $venta['fecha_venta'],
           'obras' => $obras] + api_estado($u['id']));
