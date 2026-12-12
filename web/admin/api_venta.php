<?php
// MangaStore — admin/api_venta.php?id=37 : detalle de una venta en JSON (lo pide el botón "Detalles" de ventas.php).
// Solo responde a un administrador con sesión: sin sesión → 401; con sesión de cliente → 403.
// Solo lee (GET); el id se convierte a entero y va como parámetro de consultas preparadas.
require __DIR__ . '/../config/sesion.php';

$u = usuario_actual();
if (!$u) responder(['ok' => false, 'error' => 'Inicia sesión para continuar.'], 401);
if (!$u['admin']) responder(['ok' => false, 'error' => 'Solo para administradores.'], 403);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) responder(['ok' => false, 'error' => 'Falta el número de venta.'], 400);

// A3a. Encabezado: quién, cuándo, total y cómo quedó su saldo (sale del movimiento de esa venta)
$venta = consultar_una(
    "SELECT v.id_venta, v.fecha_venta, u.id_usuario, u.nombre, u.email, v.total_tokens,
            v.estado, v.fecha_reembolso, v.motivo_reembolso, a.nombre AS admin_reembolso,
            mt.saldo_resultante + v.total_tokens AS saldo_antes,
            mt.saldo_resultante                  AS saldo_despues
       FROM venta v
       JOIN usuario u                ON u.id_usuario = v.id_usuario
       LEFT JOIN usuario a           ON a.id_usuario = v.id_admin_reembolso
       LEFT JOIN movimiento_token mt ON mt.id_venta = v.id_venta AND mt.tipo = 'compra_manga'
      WHERE v.id_venta = ?", 'i', $id);
if (!$venta) responder(['ok' => false, 'error' => "No existe la venta #$id."], 404);

// A3b. Renglones: cada obra con el precio que se pagó ese día y el precio de hoy (precisión histórica)
$obras = consultar(
    "SELECT m.id_manga, m.titulo, m.tipo, COALESCE(m.portada_local, m.url_imagen) AS portada,
            d.precio_tokens AS precio_pagado, m.precio_base_tokens AS precio_actual,
            (SELECT n.nombre FROM nivel_precio n WHERE n.tokens = d.precio_tokens LIMIT 1) AS nivel,
            (SELECT GROUP_CONCAT(g.nombre ORDER BY g.nombre SEPARATOR ', ')
               FROM manga_genero mg JOIN genero g ON g.id_genero = mg.id_genero
              WHERE mg.id_manga = m.id_manga) AS generos
       FROM detalle_venta d
       JOIN manga m ON m.id_manga = d.id_manga
      WHERE d.id_venta = ?
      ORDER BY m.titulo", 'i', $id);

foreach ($obras as &$o) {
    // Ruta de la portada usable desde admin/: archivo local (assets/…) o URL http(s); cualquier otra cosa = sin portada
    $p = (string)$o['portada'];
    $o['portada'] = preg_match('~^https?://~i', $p) ? $p : (str_starts_with($p, 'assets/') ? '../' . $p : '');
    $o['id_manga'] = (int)$o['id_manga'];
    $o['precio_pagado'] = (int)$o['precio_pagado'];
    $o['precio_actual'] = (int)$o['precio_actual'];
    $o['precio_cambio'] = $o['precio_pagado'] !== $o['precio_actual'];
}
unset($o);

responder(['ok' => true,
    'venta' => [
        'id'            => (int)$venta['id_venta'],
        'fecha'         => substr($venta['fecha_venta'], 0, 10),
        'hora'          => substr($venta['fecha_venta'], 11, 5),
        'id_usuario'    => (int)$venta['id_usuario'],
        'nombre'        => $venta['nombre'],
        'email'         => $venta['email'],
        'total_tokens'  => (int)$venta['total_tokens'],
        'saldo_antes'   => $venta['saldo_antes'] === null ? null : (int)$venta['saldo_antes'],
        'saldo_despues' => $venta['saldo_despues'] === null ? null : (int)$venta['saldo_despues'],
        'estado'          => $venta['estado'],
        'fecha_reembolso' => $venta['fecha_reembolso'],
        'motivo_reembolso' => $venta['motivo_reembolso'],
        'admin_reembolso' => $venta['admin_reembolso'],
    ],
    'obras' => $obras,
]);
