<?php
// MangaStore — api/paquetes.php: GET → paquetes de tokens que están a la venta.
require __DIR__ . '/_api.php';

$paquetes = consultar("SELECT id_paquete AS id, nombre, tokens, tokens_regalo AS regalo, precio_mxn AS precio
                         FROM paquete_token WHERE activo = 1 ORDER BY tokens");
foreach ($paquetes as &$p) {
    $p['id'] = (int)$p['id']; $p['tokens'] = (int)$p['tokens']; $p['regalo'] = (int)$p['regalo']; $p['precio'] = (float)$p['precio'];
    $p['total'] = $p['tokens'] + $p['regalo'];
}
responder(['ok' => true, 'paquetes' => $paquetes]);
