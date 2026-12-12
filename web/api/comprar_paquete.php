<?php
// MangaStore — api/comprar_paquete.php: POST id_paquete → compra SIMULADA de un paquete (CALL sp_comprar_paquete).
// No hay pasarela de pago: no se pide ni se guarda ningún dato bancario. El procedimiento guarda la compra
// (compra_token, con referencia DEMO-000123), suma los tokens al saldo y anota el movimiento, todo en una transacción.
require __DIR__ . '/_api.php';

$u = api_usuario();
$d = api_post();
$idPaquete = (int)($d['id_paquete'] ?? 0);

[$ok, $resultado] = llamar_procedimiento("CALL sp_comprar_paquete(?, ?, @referencia)", 'ii', [$u['id'], $idPaquete], '@referencia');
if (!$ok) api_error($resultado, 409);          // "El paquete no está disponible", "La cuenta está bloqueada"…

$compra = consultar_una("SELECT c.id_compra, c.tokens, c.monto_mxn, c.fecha, p.nombre FROM compra_token c
                           JOIN paquete_token p ON p.id_paquete = c.id_paquete
                          WHERE c.referencia = ? AND c.id_usuario = ?", 'si', $resultado, $u['id']);
responder(['ok' => true, 'referencia' => $resultado, 'id_compra' => (int)$compra['id_compra'], 'paquete' => $compra['nombre'], 'tokens' => (int)$compra['tokens'],
           'monto' => (float)$compra['monto_mxn'], 'fecha' => $compra['fecha']] + api_estado($u['id']));
