<?php
// MangaStore — admin/ventas.php: ventas por día con el detalle de cada compra.
//   1) Lista de días del rango (consulta A1 de bd_v2/reportes.sql). Cada fecha es un enlace.
//   2) Al elegir un día: sus ventas (A2) con hora, comprador, obras y el botón "Detalles".
//   3) "Detalles" pide admin/api_venta.php?id= (A3a y A3b) y lo abre debajo de la fila, sin recargar.
require __DIR__ . '/_acciones_usuario.php';
require __DIR__ . '/_periodo.php';

// Reembolso desde "Detalles" (POST + CSRF + motivo obligatorio). Regresa al mismo día.
if (es_post_valido()) {
    if (($_POST['accion'] ?? '') === 'reembolsar') accion_usuario($conexion, 'reembolsar');
    $q = (string)($_POST['volver'] ?? '');
    volver('ventas.php' . (str_starts_with($q, '?') ? $q : ''));
}

$atajos = atajos($conexion);
$dia = fecha_valida($_GET['dia'] ?? null);
if ($dia && !isset($_GET['desde'], $_GET['hasta'])) {
    // "Ir a un día" sin rango: se muestra el mes de ese día
    $f = new DateTime($dia);
    [$desde, $hasta] = [$f->format('Y-m-01'), $f->format('Y-m-t')];
    $fin = mas_dias($hasta, 1);
} else {
    [$desde, $hasta, $fin] = rango_pedido($atajos['30dias'][1], $atajos['30dias'][2]);
}
if (!$dia && $desde === $hasta) $dia = $desde;                    // un rango de un solo día abre ese día directamente
if ($dia && ($dia < $desde || $dia > $hasta)) {                   // el día elegido siempre queda dentro del rango
    $desde = min($desde, $dia); $hasta = max($hasta, $dia); $fin = mas_dias($hasta, 1);
}

// A1. Resumen de cada día del rango
$dias = filas($conexion,
    "SELECT DATE(v.fecha_venta)          AS dia,
            COUNT(DISTINCT v.id_venta)   AS ventas,
            COUNT(d.id_detalle)          AS obras_vendidas,
            SUM(d.precio_tokens)         AS tokens,
            COUNT(DISTINCT v.id_usuario) AS compradores
       FROM venta v
       JOIN detalle_venta d ON d.id_venta = v.id_venta
      WHERE v.estado = 'completada' AND v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY DATE(v.fecha_venta)
      ORDER BY dia DESC", 'ss', $desde, $fin);
$compradores = (int)fila($conexion, "SELECT COUNT(DISTINCT id_usuario) AS n FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?", 'ss', $desde, $fin)['n'];
$reembolsosRango = fila($conexion, "SELECT COUNT(*) AS n, COALESCE(SUM(total_tokens), 0) AS tokens FROM venta
                                     WHERE estado = 'reembolsada' AND fecha_venta >= ? AND fecha_venta < ?", 'ss', $desde, $fin);
$totVentas = array_sum(array_column($dias, 'ventas'));
$totObras  = array_sum(array_column($dias, 'obras_vendidas'));
$totTokens = array_sum(array_column($dias, 'tokens'));
$maxTokens = $dias ? max(array_column($dias, 'tokens')) : 0;

// A2. Las ventas del día elegido
$ventasDia = [];
if ($dia) {
    $ventasDia = filas($conexion,
        "SELECT v.id_venta, TIME(v.fecha_venta) AS hora, u.id_usuario, u.nombre, u.email,
                COUNT(d.id_detalle) AS obras, v.total_tokens, v.estado, v.fecha_reembolso, v.motivo_reembolso,
                GROUP_CONCAT(m.titulo ORDER BY m.titulo SEPARATOR ', ') AS titulos
           FROM venta v
           JOIN usuario u       ON u.id_usuario = v.id_usuario
           JOIN detalle_venta d ON d.id_venta = v.id_venta
           JOIN manga m         ON m.id_manga = d.id_manga
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY v.id_venta
          ORDER BY v.fecha_venta", 'ss', $dia, mas_dias($dia, 1));
}

encabezado('Ventas por día', 'ventas', [
    'Lista de días: <code>venta</code> ⨝ <code>detalle_venta</code> con <code>GROUP BY DATE(fecha_venta)</code>, <code>COUNT(DISTINCT)</code> y <code>SUM</code> (consulta A1 de <code>bd_v2/reportes.sql</code>)',
    'Ventas de un día: <code>venta</code> ⨝ <code>usuario</code> ⨝ <code>detalle_venta</code> ⨝ <code>manga</code> con <code>GROUP_CONCAT</code> de los títulos (A2)',
    'Detalles: <code>admin/api_venta.php?id=</code> responde JSON con el comprador, el saldo antes y después (de <code>movimiento_token</code>) y cada obra con el precio que se pagó ese día (<code>detalle_venta.precio_tokens</code>) junto al precio actual (A3)',
    'Las fechas se validan en PHP y van como parámetros de consultas preparadas: <code>fecha_venta &gt;= ? AND fecha_venta &lt; ?</code>',
    'Reembolso (CC7): <code>CALL sp_reembolsar_venta(venta, admin, motivo)</code> desde Detalles; los totales cuentan solo <code>venta.estado = \'completada\'</code> y las reembolsadas se ven tachadas con su sello',
], 'Elige un rango en los calendarios, da clic en una fecha para ver sus ventas y en <b>Detalles</b> para ver cada compra.');

formulario_rango($desde, $hasta, $atajos, ['hoy', 'ayer', '7dias', '30dias', 'mes', 'mes_ant']);
echo "<form method='GET' class='ir-dia'><label class='campo-f'><span>Ir a un día</span><input type='date' name='dia' value='" . e($dia ?? '') . "' required></label>
<button class='btn btn-borde'>Abrir ese día</button></form>";

$n = fn($v, $t, $acento = false) => "<div class='numero" . ($acento ? ' acento' : '') . "'><b>" . e($v) . "</b><span>$t</span></div>";
echo "<div class='numeros'>" . $n(number_format($totVentas), 'ventas del ' . fecha_es($desde) . ' al ' . fecha_es($hasta), true)
   . $n(number_format($totObras), 'obras vendidas') . $n(number_format($totTokens), 'tokens gastados en obras')
   . $n($compradores, 'compradores distintos') . $n(count($dias) . ' de ' . dias_entre($desde, $hasta), 'días con ventas')
   . $n($reembolsosRango['n'] . ' · ' . $reembolsosRango['tokens'] . ' tk', 'reembolsos (no cuentan en los totales)') . "</div>";

// ---------------- El día elegido ----------------
if ($dia) {
    $completas = array_filter($ventasDia, fn($v) => $v['estado'] === 'completada');
    $tokensDia = array_sum(array_column($completas, 'total_tokens'));
    $reembDia = count($ventasDia) - count($completas);
    echo "<section class='panel dia-elegido' id='dia'><div class='dia-cabecera'><h2>Ventas del " . e(fecha_es($dia, true)) . "</h2>
      <div class='acciones-fila'><a class='btn btn-borde btn-chico' href='" . e(url_con(['dia' => mas_dias($dia, -1), 'desde' => min($desde, mas_dias($dia, -1)), 'hasta' => $hasta])) . "#dia'>← Día anterior</a>
      <a class='btn btn-borde btn-chico' href='" . e(url_con(['dia' => mas_dias($dia, 1), 'desde' => $desde, 'hasta' => max($hasta, mas_dias($dia, 1))])) . "#dia'>Día siguiente →</a>
      <a class='btn btn-borde btn-chico' href='" . e(url_con(['dia' => null])) . "'>Cerrar</a></div></div>";
    if (!$ventasDia) {
        echo "<p class='cuenta-filas'>Ese día no hubo ventas.</p>";
    } else {
        echo "<p class='cuenta-filas'><b>" . count($completas) . " ventas</b> · " . array_sum(array_column($completas, 'obras')) . " obras · <b>$tokensDia tokens</b>"
           . ($reembDia ? " · $reembDia reembolsada" . ($reembDia > 1 ? 's' : '') . " (tachada" . ($reembDia > 1 ? 's' : '') . ", no cuenta" . ($reembDia > 1 ? 'n' : '') . ")" : '') . ".
          El botón <b>Detalles</b> abre la compra debajo de su fila; ahí está el recibo y el botón <b>Reembolsar</b>.</p>
        <div class='tabla-caja'><table class='tabla tabla-interactiva' id='tablaVentasDia' data-csv='ventas_$dia' data-csrf='" . e(csrf_token()) . "' data-volver='" . e(url_con([])) . "#dia'><thead><tr><th>Venta</th><th>Hora</th><th>Comprador</th>
          <th>Obras</th><th>Títulos</th><th>Tokens</th><th data-sin-orden>Detalle</th></tr></thead><tbody>";
        foreach ($ventasDia as $v) {
            $re = $v['estado'] === 'reembolsada';
            echo "<tr" . ($re ? " class='reembolsada'" : '') . "><td class='num'>#{$v['id_venta']}" . ($re ? '<br>' . sello_reembolso($v['fecha_reembolso'], $v['motivo_reembolso']) : '') . "</td><td class='num'>" . e(substr($v['hora'], 0, 5)) . "</td>
              <td class='titulo'>" . liga_usuario($v['id_usuario'], $v['nombre']) . "<small>" . e($v['email']) . "</small></td>
              <td class='num'>{$v['obras']}</td><td class='lista ancha tachar'>" . e($v['titulos']) . "</td><td class='num tachar'><b>{$v['total_tokens']}</b></td>
              <td><button type='button' class='btn btn-borde btn-chico' data-venta='{$v['id_venta']}' aria-expanded='false'>Detalles</button></td></tr>";
        }
        echo "</tbody></table></div>";
    }
    echo "</section>";
}

// ---------------- Lista de días ----------------
echo "<h2>Días del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . "</h2>";
if (!$dias) {
    echo "<p class='cuenta-filas'>No hay ventas en ese rango.</p>";
} else {
    echo "<div class='tabla-caja'><table class='tabla tabla-interactiva' data-csv='ventas_por_dia_{$desde}_a_{$hasta}'><thead><tr><th>Fecha</th><th>Día</th><th>Ventas</th>
      <th>Obras</th><th>Tokens</th><th data-sin-orden>&nbsp;</th><th>Compradores</th><th data-sin-orden>Ver</th></tr></thead><tbody>";
    foreach ($dias as $d) {
        $url = e(url_con(['dia' => $d['dia'], 'desde' => $desde, 'hasta' => $hasta])) . '#dia';
        $sem = DIAS_SEMANA[(int)(new DateTime($d['dia']))->format('w')];
        echo "<tr" . ($d['dia'] === $dia ? " class='elegida'" : '') . "><td class='nowrap' data-orden='{$d['dia']}'><a class='fecha-liga' href='$url'>" . e($d['dia']) . "</a></td>
          <td>" . e($sem) . "</td><td class='num'>{$d['ventas']}</td><td class='num'>{$d['obras_vendidas']}</td><td class='num'><b>{$d['tokens']}</b></td>
          <td class='celda-barra'>" . mini_barra((float)$d['tokens'], (float)$maxTokens) . "</td><td class='num'>{$d['compradores']}</td>
          <td><a class='btn btn-borde btn-chico' href='$url'>Detalles</a></td></tr>";
    }
    echo "</tbody></table></div>";
}
echo "<script src='../assets/js/ventas.js'></script>\n";
pie();
