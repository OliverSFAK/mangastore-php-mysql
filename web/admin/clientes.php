<?php
// MangaStore — admin/clientes.php: reporte de clientes (CC7).
//   F1. Los que más compran en el rango: tokens, obras, compras y su última compra.
//   F2. Clientes nuevos por semana o mes (gráfica) con cuántos ya compraron.
//   F3. Clientes inactivos: sin comprar en los últimos 30 días y con saldo > 0 (tokens que no están usando).
// Solo cuentan las ventas completadas. Cada nombre lleva a la ficha del usuario.
require __DIR__ . '/_comun.php';
require __DIR__ . '/_periodo.php';

const AGRUPAR_CLIENTES = ['semana' => ['Semana', "YEARWEEK(%s, 3)"], 'mes' => ['Mes', "DATE_FORMAT(%s, '%%Y-%%m')"]];
$agrupar = array_key_exists($_GET['agrupar'] ?? '', AGRUPAR_CLIENTES) ? $_GET['agrupar'] : 'semana';
$atajos = atajos($conexion);
[$desde, $hasta, $fin] = rango_pedido($atajos['3meses'][1], $atajos['3meses'][2]);
$hace30 = mas_dias(hoy(), -29);

// F1. Los que más compran en el rango
$top = filas($conexion,
    "SELECT u.id_usuario, u.nombre, u.email, u.saldo_tokens,
            COUNT(DISTINCT v.id_venta) AS compras, COUNT(d.id_detalle) AS obras, SUM(d.precio_tokens) AS tokens,
            MAX(v.fecha_venta) AS ultima_compra
       FROM usuario u
       JOIN rol r           ON r.id_rol = u.id_rol AND r.nombre_rol = 'Cliente'
       JOIN venta v         ON v.id_usuario = u.id_usuario AND v.estado = 'completada'
       JOIN detalle_venta d ON d.id_venta = v.id_venta
      WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY u.id_usuario ORDER BY tokens DESC, obras DESC LIMIT 20", 'ss', $desde, $fin);

// F2. Registros por periodo (y cuántos de ellos ya compraron algo)
$exp = sprintf(AGRUPAR_CLIENTES[$agrupar][1], 'u.fecha_registro');
$nuevos = filas($conexion,
    "SELECT $exp AS periodo, COUNT(*) AS registros,
            SUM(EXISTS (SELECT 1 FROM venta v WHERE v.id_usuario = u.id_usuario AND v.estado = 'completada')) AS ya_compraron
       FROM usuario u JOIN rol r ON r.id_rol = u.id_rol AND r.nombre_rol = 'Cliente'
      WHERE u.fecha_registro >= ? AND u.fecha_registro < ?
      GROUP BY periodo ORDER BY periodo", 'ss', $desde, $fin);
$serie = array_map(fn($p) => $p + ['registros' => 0, 'ya_compraron' => 0], periodos_del_rango($desde, $hasta, $agrupar));
foreach ($nuevos as $n) if (isset($serie[$n['periodo']])) { $serie[$n['periodo']]['registros'] = (int)$n['registros']; $serie[$n['periodo']]['ya_compraron'] = (int)$n['ya_compraron']; }
$serie = array_values($serie);
$listaNuevos = filas($conexion,
    "SELECT u.id_usuario, u.nombre, u.email, u.fecha_registro, u.saldo_tokens,
            (SELECT COUNT(*) FROM venta v WHERE v.id_usuario = u.id_usuario AND v.estado = 'completada') AS compras
       FROM usuario u JOIN rol r ON r.id_rol = u.id_rol AND r.nombre_rol = 'Cliente'
      WHERE u.fecha_registro >= ? AND u.fecha_registro < ? ORDER BY u.fecha_registro DESC", 'ss', $desde, $fin);

// F3. Inactivos: ninguna compra completada desde hace 30 días y saldo > 0
$inactivos = filas($conexion,
    "SELECT u.id_usuario, u.nombre, u.email, u.saldo_tokens, u.fecha_registro,
            (SELECT MAX(v.fecha_venta) FROM venta v WHERE v.id_usuario = u.id_usuario AND v.estado = 'completada') AS ultima_compra,
            (SELECT COUNT(*) FROM venta v WHERE v.id_usuario = u.id_usuario AND v.estado = 'completada') AS compras
       FROM usuario u JOIN rol r ON r.id_rol = u.id_rol AND r.nombre_rol = 'Cliente'
      WHERE u.activo = 1 AND u.saldo_tokens > 0
        AND NOT EXISTS (SELECT 1 FROM venta v WHERE v.id_usuario = u.id_usuario AND v.estado = 'completada' AND v.fecha_venta >= ?)
      ORDER BY u.saldo_tokens DESC, ultima_compra", 's', $hace30);

encabezado('Clientes', 'clientes', [
    'Los que más compran: <code>usuario</code> ⨝ <code>rol</code> ⨝ <code>venta</code> ⨝ <code>detalle_venta</code> con <code>SUM</code>, <code>COUNT(DISTINCT)</code> y <code>MAX(fecha_venta)</code>, <code>LIMIT 20</code> (F1)',
    'Nuevos: <code>GROUP BY</code> de <code>fecha_registro</code> por semana o mes (lista blanca) y <code>SUM(EXISTS(…))</code> para los que ya compraron (F2)',
    'Inactivos: <code>NOT EXISTS</code> una compra en los últimos 30 días y <code>saldo_tokens &gt; 0</code> (F3)',
    'Solo cuentan las ventas con <code>estado = \'completada\'</code>',
], 'Quién compra más, cuántos clientes llegan y quién tiene tokens sin usar. Da clic en un nombre para abrir su ficha.');

$selector = "<label class='campo-f'><span>Agrupar por</span><select name='agrupar'>";
foreach (AGRUPAR_CLIENTES as $k => [$t]) $selector .= "<option value='$k'" . ($k === $agrupar ? ' selected' : '') . ">$t</option>";
$selector .= "</select></label>";
formulario_rango($desde, $hasta, $atajos, ['mes', 'mes_ant', '3meses', 'todo'], $selector);

$totNuevos = array_sum(array_column($serie, 'registros'));
echo "<div class='numeros'><div class='numero acento'><b>" . count($top) . "</b><span>clientes con compras en el rango (top 20)</span></div>
  <div class='numero'><b>$totNuevos</b><span>clientes nuevos del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . "</span></div>
  <div class='numero'><b>" . array_sum(array_column($serie, 'ya_compraron')) . "</b><span>de ellos ya compraron</span></div>
  <div class='numero'><b>" . count($inactivos) . "</b><span>inactivos con saldo</span></div>
  <div class='numero'><b>" . number_format(array_sum(array_column($inactivos, 'saldo_tokens'))) . "</b><span>tokens sin usar de los inactivos</span></div></div>";

echo "<h2>1. Los que más compran</h2>";
if (!$top) echo "<p class='cuenta-filas'>Nadie compró en ese rango.</p>";
else {
    $max = max(array_column($top, 'tokens'));
    echo "<div class='tabla-caja'><table class='tabla tabla-interactiva' data-csv='clientes_top_{$desde}_a_$hasta'><thead><tr><th>#</th><th>Cliente</th><th>Tokens</th><th data-sin-orden>&nbsp;</th>
      <th>Obras</th><th>Compras</th><th>Última compra</th><th>Saldo</th></tr></thead><tbody>";
    foreach ($top as $i => $c) echo "<tr><td class='num'>" . ($i + 1) . "</td><td class='titulo'>" . liga_usuario($c['id_usuario'], $c['nombre']) . "<small>" . e($c['email']) . "</small></td>
        <td class='num'><b>{$c['tokens']}</b></td><td class='celda-barra'>" . mini_barra((float)$c['tokens'], (float)$max) . "</td><td class='num'>{$c['obras']}</td>
        <td class='num'>{$c['compras']}</td><td class='nowrap' data-orden='" . e($c['ultima_compra']) . "'>" . e(substr($c['ultima_compra'], 0, 10)) . "</td><td class='num'>{$c['saldo_tokens']}</td></tr>";
    echo "</tbody></table></div>";
}

echo "<section class='panel bloque-grafica'><h2>2. Clientes nuevos por " . mb_strtolower(AGRUPAR_CLIENTES[$agrupar][0]) . "</h2>";
grafica('gNuevos', 'barras', ['etiquetas' => array_column($serie, 'etiqueta'),
    'series' => [['nombre' => 'Registros', 'datos' => array_column($serie, 'registros')], ['nombre' => 'De ellos ya compraron', 'datos' => array_column($serie, 'ya_compraron')]],
    'tituloY' => 'Clientes'], 260);
if ($listaNuevos) {
    echo "<details class='usa tabla-plegable'><summary>Ver los $totNuevos clientes nuevos</summary><div class='tabla-plegable-cuerpo'><div class='tabla-caja'>
      <table class='tabla tabla-interactiva' data-csv='clientes_nuevos_{$desde}_a_$hasta'><thead><tr><th>Cliente</th><th>Registro</th><th>Compras</th><th>Saldo</th></tr></thead><tbody>";
    foreach ($listaNuevos as $c) echo "<tr><td class='titulo'>" . liga_usuario($c['id_usuario'], $c['nombre']) . "<small>" . e($c['email']) . "</small></td>
        <td class='nowrap'>" . e(substr($c['fecha_registro'], 0, 10)) . "</td><td class='num'>{$c['compras']}</td><td class='num'>{$c['saldo_tokens']}</td></tr>";
    echo "</tbody></table></div></div></details>";
}
echo "</section>";

echo "<h2>3. Inactivos con saldo (sin comprar desde el " . e(fecha_es($hace30)) . ")</h2>";
if (!$inactivos) echo "<p class='cuenta-filas'>Todos los clientes con saldo compraron en los últimos 30 días.</p>";
else {
    echo "<div class='tabla-caja alto-fijo'><table class='tabla tabla-interactiva' data-csv='clientes_inactivos'><thead><tr><th>Cliente</th><th>Saldo</th><th>Última compra</th><th>Días sin comprar</th>
      <th>Compras</th><th>Registro</th></tr></thead><tbody>";
    foreach ($inactivos as $c) {
        $dias = $c['ultima_compra'] ? dias_entre(substr($c['ultima_compra'], 0, 10), hoy()) - 1 : null;
        echo "<tr><td class='titulo'>" . liga_usuario($c['id_usuario'], $c['nombre']) . "<small>" . e($c['email']) . "</small></td><td class='num'><b>{$c['saldo_tokens']}</b></td>
          <td class='nowrap'>" . e($c['ultima_compra'] ? substr($c['ultima_compra'], 0, 10) : 'nunca') . "</td><td class='num'>" . ($dias ?? '—') . "</td>
          <td class='num'>{$c['compras']}</td><td class='nowrap'>" . e(substr($c['fecha_registro'], 0, 10)) . "</td></tr>";
    }
    echo "</tbody></table></div>";
}
scripts_graficas();
pie();
