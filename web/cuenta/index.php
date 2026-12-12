<?php
// MangaStore — cuenta/index.php: Mi cuenta. Datos, saldo, historial de tokens, compras y cambio de contraseña.
// Todo se consulta con el id de la sesión: un usuario solo puede ver sus propios movimientos y compras.
require __DIR__ . '/../inc/plantilla.php';
$u = requiere_login();
$b = base_url();
$id = $u['id'];

$datos = consultar_una("SELECT fecha_registro,
                               (SELECT COUNT(*) FROM biblioteca_usuario WHERE id_usuario = ?) AS obras,
                               (SELECT COUNT(*) FROM favorito WHERE id_usuario = ?) AS favoritos,
                               (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE id_usuario = ? AND estado = 'completada') AS gastados
                          FROM usuario WHERE id_usuario = ?", 'iiii', $id, $id, $id, $id);

// Historial único del saldo: cada fila de movimiento_token apunta a lo que la originó (paquete, código, venta o ajuste).
$movimientos = consultar("SELECT mv.id_movimiento, mv.fecha, mv.tipo, mv.cantidad, mv.saldo_resultante, mv.motivo, mv.id_venta,
                                 p.nombre AS paquete, ct.referencia, ct.monto_mxn, cod.codigo, adm.nombre AS administrador,
                                 (SELECT GROUP_CONCAT(m.titulo ORDER BY m.titulo SEPARATOR '; ')
                                    FROM detalle_venta d JOIN manga m ON m.id_manga = d.id_manga WHERE d.id_venta = mv.id_venta) AS obras
                            FROM movimiento_token mv
                            LEFT JOIN compra_token ct   ON ct.id_compra = mv.id_compra_token
                            LEFT JOIN paquete_token p   ON p.id_paquete = ct.id_paquete
                            LEFT JOIN codigo_token cod  ON cod.id_codigo = mv.id_codigo
                            LEFT JOIN usuario adm       ON adm.id_usuario = mv.id_admin
                           WHERE mv.id_usuario = ? ORDER BY mv.id_movimiento DESC", 'i', $id);

$ventas = consultar("SELECT v.id_venta, v.fecha_venta, v.total_tokens, v.estado, v.fecha_reembolso, v.motivo_reembolso,
                            m.id_manga, m.titulo, d.precio_tokens
                       FROM venta v JOIN detalle_venta d ON d.id_venta = v.id_venta JOIN manga m ON m.id_manga = d.id_manga
                      WHERE v.id_usuario = ? ORDER BY v.id_venta DESC, m.titulo", 'i', $id);
$porVenta = [];
foreach ($ventas as $v) $porVenta[$v['id_venta']][] = $v;

$paquetes = consultar("SELECT c.id_compra, c.referencia, c.fecha, c.tokens, c.monto_mxn, p.nombre
                         FROM compra_token c JOIN paquete_token p ON p.id_paquete = c.id_paquete
                        WHERE c.id_usuario = ? ORDER BY c.id_compra DESC", 'i', $id);

const TIPO_MOVIMIENTO = ['compra_paquete' => 'Compra de paquete', 'canje_codigo' => 'Canje de código',
                         'compra_manga' => 'Compra de obras', 'ajuste_admin' => 'Ajuste del administrador',
                         'reembolso' => 'Reembolso'];
function detalle_movimiento(array $m): string {
    return match ($m['tipo']) {
        'compra_paquete' => e($m['paquete']) . ' · referencia ' . e($m['referencia']) . ' · $' . number_format($m['monto_mxn'], 2) . ' MXN (simulado)',
        'canje_codigo'   => 'Código ' . e($m['codigo']),
        'compra_manga'   => 'Venta #' . (int)$m['id_venta'] . ': ' . e($m['obras']),
        'ajuste_admin'   => 'Motivo: ' . e($m['motivo']) . ' · lo hizo ' . e($m['administrador']),
        'reembolso'      => 'Se reembolsó la venta #' . (int)$m['id_venta'] . ' (' . e($m['obras']) . ') · motivo: ' . e($m['motivo']),
    };
}

pagina_inicio('Mi cuenta');
?>
    <div class="seccion-cabeza pagina-cabeza"><h1 class="titulo-pagina">Mi cuenta</h1></div>

    <section class="tarjetas-datos">
      <div class="dato grande"><span class="avatar"><?= e(mb_strtoupper(mb_substr($u['nombre'], 0, 1))) ?></span>
        <div><b><?= e($u['nombre']) ?></b><span><?= e($u['email']) ?></span>
          <span><?= e($u['rol']) ?> · cuenta creada el <?= fecha_corta($datos['fecha_registro'], false) ?></span></div></div>
      <div class="dato acento"><b><span data-saldo><?= $u['saldo'] ?></span><i class="tk"></i></b><span>saldo en tokens</span>
        <a class="btn btn-principal btn-chico" href="<?= $b ?>cuenta/tokens.php">Comprar tokens</a></div>
      <div class="dato"><b><?= (int)$datos['obras'] ?></b><span>obras en tu biblioteca</span><a href="<?= $b ?>cuenta/biblioteca.php">Ver biblioteca</a></div>
      <div class="dato"><b><?= (int)$datos['gastados'] ?><i class="tk"></i></b><span>tokens gastados en obras</span></div>
      <div class="dato"><b><?= (int)$datos['favoritos'] ?></b><span>favoritos</span><a href="<?= $b ?>cuenta/favoritos.php">Ver favoritos</a></div>
    </section>

    <section class="seccion" id="historial">
      <div class="seccion-cabeza"><h2 class="titulo-seccion">Historial de tokens</h2><small><?= count($movimientos) ?> movimientos</small></div>
<?php if ($movimientos): ?>
      <div class="tabla-caja"><table class="tabla-usuario">
        <thead><tr><th>Fecha</th><th>Movimiento</th><th>Tokens</th><th>Saldo</th><th>Detalle</th></tr></thead>
        <tbody>
<?php foreach ($movimientos as $m): ?>
          <tr><td class="nowrap"><?= fecha_corta($m['fecha']) ?></td><td class="nowrap"><?= TIPO_MOVIMIENTO[$m['tipo']] ?></td>
            <td class="num <?= $m['cantidad'] > 0 ? 'verde' : 'rojo' ?>"><?= sprintf('%+d', $m['cantidad']) ?></td>
            <td class="num"><?= (int)$m['saldo_resultante'] ?></td><td><?= detalle_movimiento($m) ?></td></tr>
<?php endforeach; ?>
        </tbody></table></div>
      <p class="ayuda">Tu saldo siempre es la suma de estos movimientos.</p>
<?php else: ?>
      <p class="sub">Todavía no tienes movimientos. <a href="<?= $b ?>cuenta/tokens.php">Compra un paquete de tokens</a> o canjea un código para empezar.</p>
<?php endif; ?>
    </section>

    <section class="seccion" id="compras">
      <div class="seccion-cabeza"><h2 class="titulo-seccion">Mis compras</h2><small><?= count($porVenta) ?> <?= count($porVenta) === 1 ? 'compra' : 'compras' ?></small></div>
<?php if ($porVenta): ?>
      <div class="tabla-caja"><table class="tabla-usuario">
        <thead><tr><th>Venta</th><th>Fecha</th><th>Obras</th><th>Total</th><th>Recibo</th></tr></thead>
        <tbody>
<?php foreach ($porVenta as $idVenta => $obras): ?>
<?php $reemb = $obras[0]['estado'] === 'reembolsada'; ?>
          <tr<?= $reemb ? ' class="reembolsada"' : '' ?>><td class="num">#<?= (int)$idVenta ?></td><td class="nowrap"><?= fecha_corta($obras[0]['fecha_venta']) ?></td>
            <td><?php foreach ($obras as $o): ?><a class="chip-enlace" href="<?= $b ?>obra.php?id=<?= (int)$o['id_manga'] ?>"><?= e($o['titulo']) ?> · <?= (int)$o['precio_tokens'] ?></a> <?php endforeach; ?>
<?php if ($reemb): ?>
              <div class="nota-reembolso"><span class="sello-reembolso">Reembolsada</span> el <?= fecha_corta($obras[0]['fecha_reembolso']) ?> · <?= e($obras[0]['motivo_reembolso']) ?>.
                Se te devolvieron <?= (int)$obras[0]['total_tokens'] ?> tokens; puedes volver a comprar estas obras.</div>
<?php endif; ?></td>
            <td class="num"><?= $reemb ? '<s>' . (int)$obras[0]['total_tokens'] . '</s>' : (int)$obras[0]['total_tokens'] ?><i class="tk"></i></td>
            <td><a class="btn btn-borde btn-chico" href="<?= $b ?>recibo.php?venta=<?= (int)$idVenta ?>">Recibo</a></td></tr>
<?php endforeach; ?>
        </tbody></table></div>
<?php else: ?>
      <p class="sub">Aún no has comprado obras.</p>
<?php endif; ?>
    </section>

    <section class="seccion" id="paquetes">
      <div class="seccion-cabeza"><h2 class="titulo-seccion">Compras de paquetes de tokens</h2><small><?= count($paquetes) ?></small></div>
<?php if ($paquetes): ?>
      <div class="tabla-caja"><table class="tabla-usuario">
        <thead><tr><th>Referencia</th><th>Fecha</th><th>Paquete</th><th>Tokens</th><th>Pago simulado</th><th>Recibo</th></tr></thead>
        <tbody>
<?php foreach ($paquetes as $p): ?>
          <tr><td class="nowrap"><?= e($p['referencia']) ?></td><td class="nowrap"><?= fecha_corta($p['fecha']) ?></td><td><?= e($p['nombre']) ?></td>
            <td class="num verde">+<?= (int)$p['tokens'] ?></td><td class="num">$<?= number_format($p['monto_mxn'], 2) ?> MXN</td>
            <td><a class="btn btn-borde btn-chico" href="<?= $b ?>recibo.php?paquete=<?= (int)$p['id_compra'] ?>">Recibo</a></td></tr>
<?php endforeach; ?>
        </tbody></table></div>
<?php else: ?>
      <p class="sub">Aún no has comprado paquetes.</p>
<?php endif; ?>
    </section>

    <section class="seccion" id="clave">
      <h2 class="titulo-seccion">Cambiar contraseña</h2>
      <form class="formulario en-linea" id="formClave" novalidate>
        <label><span>Contraseña actual</span><input type="password" name="actual" autocomplete="current-password" required></label>
        <label><span>Nueva (mínimo 8)</span><input type="password" name="nueva" minlength="8" autocomplete="new-password" required></label>
        <label><span>Repite la nueva</span><input type="password" name="confirmar" minlength="8" autocomplete="new-password" required></label>
        <button class="btn btn-borde" type="submit">Cambiar contraseña</button>
      </form>
      <div class="mensaje oculto" id="mensajeClave" role="alert"></div>
    </section>
<?php pagina_fin(['cuenta.js']);
