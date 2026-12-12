<?php
// MangaStore — recibo.php: recibo imprimible (ticket de ~80 mm).
//   recibo.php?venta=531   → compra de obras: folio V-000531, renglones (obra, nivel, tokens), total y saldo antes/después.
//   recibo.php?paquete=12  → compra de un paquete de tokens: folio = referencia DEMO-000123, pesos (simulado).
// Un cliente solo ve SUS recibos (la consulta filtra por el id de la sesión); un administrador ve cualquiera.
// Solo lectura: consultas preparadas con el id convertido a entero.
require __DIR__ . '/inc/plantilla.php';
$u = requiere_login();
$b = base_url();
$idVenta = (int)($_GET['venta'] ?? 0);
$idCompra = (int)($_GET['paquete'] ?? 0);
// El administrador puede ver cualquier recibo; un cliente solo los suyos (0 = sin filtro).
$dueno = $u['admin'] ? 0 : $u['id'];

if ($idVenta > 0) {
    $r = consultar_una(
        "SELECT v.id_venta, v.fecha_venta, v.total_tokens, v.estado, v.fecha_reembolso, v.motivo_reembolso,
                u.id_usuario, u.nombre, u.email, a.nombre AS admin_reembolso,
                mt.saldo_resultante + v.total_tokens AS saldo_antes, mt.saldo_resultante AS saldo_despues,
                mr.saldo_resultante AS saldo_tras_reembolso
           FROM venta v
           JOIN usuario u                ON u.id_usuario = v.id_usuario
           LEFT JOIN usuario a           ON a.id_usuario = v.id_admin_reembolso
           LEFT JOIN movimiento_token mt ON mt.id_venta = v.id_venta AND mt.tipo = 'compra_manga'
           LEFT JOIN movimiento_token mr ON mr.id_venta = v.id_venta AND mr.tipo = 'reembolso'
          WHERE v.id_venta = ? AND (? = 0 OR v.id_usuario = ?)", 'iii', $idVenta, $dueno, $dueno);
    if (!$r) pagina_error(404, 'Recibo no encontrado', "No hay una venta #$idVenta en tu cuenta.", "<a class=\"btn btn-principal\" href=\"{$b}cuenta/index.php#compras\">Mis compras</a>");
    $lineas = consultar(
        "SELECT m.titulo, m.tipo, d.precio_tokens,
                (SELECT n.nombre FROM nivel_precio n WHERE n.tokens = d.precio_tokens LIMIT 1) AS nivel
           FROM detalle_venta d JOIN manga m ON m.id_manga = d.id_manga
          WHERE d.id_venta = ? ORDER BY m.titulo", 'i', $idVenta);
    $folio = sprintf('V-%06d', $r['id_venta']);
    $fecha = $r['fecha_venta'];
} elseif ($idCompra > 0) {
    $r = consultar_una(
        "SELECT c.id_compra, c.referencia, c.fecha, c.tokens, c.monto_mxn, p.nombre AS paquete, p.tokens_regalo,
                u.id_usuario, u.nombre, u.email,
                mt.saldo_resultante - c.tokens AS saldo_antes, mt.saldo_resultante AS saldo_despues
           FROM compra_token c
           JOIN paquete_token p          ON p.id_paquete = c.id_paquete
           JOIN usuario u                ON u.id_usuario = c.id_usuario
           LEFT JOIN movimiento_token mt ON mt.id_compra_token = c.id_compra AND mt.tipo = 'compra_paquete'
          WHERE c.id_compra = ? AND (? = 0 OR c.id_usuario = ?)", 'iii', $idCompra, $dueno, $dueno);
    if (!$r) pagina_error(404, 'Recibo no encontrado', 'Esa compra de tokens no está en tu cuenta.', "<a class=\"btn btn-principal\" href=\"{$b}cuenta/index.php#paquetes\">Mis paquetes</a>");
    $folio = $r['referencia'] ?: sprintf('DEMO-%06d', $r['id_compra']);
    $fecha = $r['fecha'];
} else {
    pagina_error(404, 'Recibo no encontrado', 'Falta el número de venta o de compra de tokens.');
}

$reembolsada = $idVenta > 0 && $r['estado'] === 'reembolsada';
$volver = $u['admin'] && (int)$r['id_usuario'] !== $u['id'] ? "{$b}admin/usuario.php?id={$r['id_usuario']}" : "{$b}cuenta/index.php#" . ($idVenta ? 'compras' : 'paquetes');
$saldo = fn($v) => $v === null ? '—' : (int)$v . ' tokens';

pagina_inicio("Recibo $folio", '', ['css' => ['recibo.css'], 'clase' => 'pagina-recibo']);
?>
    <div class="recibo-acciones no-imprimir">
      <a class="btn btn-borde" href="<?= e($volver) ?>">← Volver</a>
      <button class="btn btn-principal" type="button" onclick="window.print()">Imprimir recibo</button>
      <label class="recibo-tamano">Papel: <select id="papel" aria-label="Tamaño de papel">
        <option value="ticket">Ticket 80 mm</option><option value="carta">Carta</option></select></label>
    </div>

    <article class="recibo<?= $reembolsada ? ' reembolsada' : '' ?>" id="recibo">
      <header class="recibo-cabeza">
        <img src="<?= $b ?>assets/mascota/chibi.svg" alt="">
        <div><b>MANGA<span>STORE</span></b><small>Tienda de manga digital · proyecto escolar</small></div>
      </header>
      <h1><?= $idVenta ? 'Recibo de compra' : 'Recibo de tokens' ?></h1>
      <dl class="recibo-datos">
        <dt>Folio</dt><dd><b><?= e($folio) ?></b></dd>
        <dt>Fecha</dt><dd><?= e(substr($fecha, 0, 10)) ?> · <?= e(substr($fecha, 11, 5)) ?></dd>
        <dt>Cliente</dt><dd><?= e($r['nombre']) ?><small><?= e($r['email']) ?></small></dd>
      </dl>

<?php if ($idVenta): ?>
      <table class="recibo-lineas">
        <thead><tr><th>Obra</th><th>Nivel</th><th class="num">Tokens</th></tr></thead>
        <tbody>
<?php foreach ($lineas as $l): ?>
          <tr><td><?= e($l['titulo']) ?><small><?= e($l['tipo']) ?></small></td><td><?= e($l['nivel'] ?? '—') ?></td><td class="num"><?= (int)$l['precio_tokens'] ?></td></tr>
<?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="2">Total (<?= count($lineas) ?> <?= count($lineas) === 1 ? 'obra' : 'obras' ?>)</th><th class="num"><?= (int)$r['total_tokens'] ?></th></tr></tfoot>
      </table>
      <dl class="recibo-datos saldo">
        <dt>Saldo antes</dt><dd><?= $saldo($r['saldo_antes']) ?></dd>
        <dt>Pagado</dt><dd>−<?= (int)$r['total_tokens'] ?> tokens</dd>
        <dt>Saldo después</dt><dd><b><?= $saldo($r['saldo_despues']) ?></b></dd>
      </dl>
<?php if ($reembolsada): ?>
      <div class="recibo-sello" role="note">
        <span class="sello">REEMBOLSADA</span>
        <p>El <?= e(substr($r['fecha_reembolso'], 0, 10)) ?> a las <?= e(substr($r['fecha_reembolso'], 11, 5)) ?> se devolvieron
          <b><?= (int)$r['total_tokens'] ?> tokens</b><?= $r['saldo_tras_reembolso'] !== null ? ' (saldo: ' . (int)$r['saldo_tras_reembolso'] . ')' : '' ?>.</p>
        <p>Motivo: <?= e($r['motivo_reembolso']) ?></p>
      </div>
<?php endif; ?>
<?php else: ?>
      <table class="recibo-lineas">
        <thead><tr><th>Paquete</th><th class="num">Tokens</th><th class="num">Importe</th></tr></thead>
        <tbody><tr><td><?= e($r['paquete']) ?><?php if ($r['tokens_regalo'] > 0): ?><small>incluye tokens de regalo</small><?php endif; ?></td>
          <td class="num">+<?= (int)$r['tokens'] ?></td><td class="num">$<?= number_format($r['monto_mxn'], 2) ?></td></tr></tbody>
        <tfoot><tr><th colspan="2">Total (MXN)</th><th class="num">$<?= number_format($r['monto_mxn'], 2) ?></th></tr></tfoot>
      </table>
      <dl class="recibo-datos saldo">
        <dt>Saldo antes</dt><dd><?= $saldo($r['saldo_antes']) ?></dd>
        <dt>Tokens agregados</dt><dd>+<?= (int)$r['tokens'] ?> tokens</dd>
        <dt>Saldo después</dt><dd><b><?= $saldo($r['saldo_despues']) ?></b></dd>
      </dl>
      <p class="recibo-demo">Pago de demostración, no se realizó ningún cobro.</p>
<?php endif; ?>

      <footer class="recibo-pie">
        <p>Las obras compradas se leen en «Mi biblioteca». Los tokens no son dinero real.</p>
        <p>Impreso el <?= date('Y-m-d H:i') ?> · mangastore</p>
      </footer>
    </article>
    <script>
      // Ticket (80 mm) o carta: cambia la clase del <body> que usa la hoja de impresión.
      document.getElementById('papel').addEventListener('change', ev => {
        document.body.classList.toggle('papel-carta', ev.target.value === 'carta');
      });
    </script>
<?php pagina_fin();
