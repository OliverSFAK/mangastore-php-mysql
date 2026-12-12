<?php
// MangaStore — admin/reportes.php: reporte de ventas por periodo (semana, mes o rango de días) con gráficas.
// Consultas B1–B6 de bd_v2/reportes.sql. El rango se elige en dos calendarios y se agrupa por día, semana o mes.
require __DIR__ . '/_comun.php';
require __DIR__ . '/_periodo.php';

// Lista blanca de la agrupación: lo que llega por GET solo ELIGE una de estas tres expresiones fijas;
// el texto del navegador nunca se pega en el SQL. %s es la columna de fecha (también fija en el código).
const AGRUPAR = [
    'dia'    => ['Día',    "DATE(%s)"],                       // 2026-10-17
    'semana' => ['Semana', "YEARWEEK(%s, 3)"],                // 202642 (semana ISO: empieza en lunes)
    'mes'    => ['Mes',    "DATE_FORMAT(%s, '%%Y-%%m')"],     // 2026-10
];
$agrupar = array_key_exists($_GET['agrupar'] ?? '', AGRUPAR) ? $_GET['agrupar'] : 'semana';
$periodo = fn(string $columna): string => sprintf(AGRUPAR[$agrupar][1], $columna);

$atajos = atajos($conexion);
[$desde, $hasta, $fin] = rango_pedido($atajos['3meses'][1], $atajos['3meses'][2]);
$largo = dias_entre($desde, $hasta);
[$antesDesde, $antesFin] = [mas_dias($desde, -$largo), $desde];     // periodo anterior del mismo largo

// B1. Indicadores del rango (y los mismos del periodo anterior, para comparar)
function indicadores(mysqli $c, string $desde, string $fin): array {
    return fila($c,
        "SELECT (SELECT COUNT(*) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)                         AS ventas,
                (SELECT COUNT(*) FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
                  WHERE v.fecha_venta >= ? AND v.fecha_venta < ?)                                               AS obras_vendidas,
                (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)   AS tokens_gastados,
                (SELECT COUNT(*) FROM compra_token WHERE fecha >= ? AND fecha < ?)                              AS paquetes_vendidos,
                (SELECT COALESCE(SUM(monto_mxn), 0) FROM compra_token WHERE fecha >= ? AND fecha < ?)           AS ingreso_mxn,
                (SELECT COUNT(DISTINCT id_usuario) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)       AS compradores,
                (SELECT COUNT(*) FROM usuario WHERE fecha_registro >= ? AND fecha_registro < ?)                 AS registros_nuevos,
                (SELECT COUNT(*) FROM venta WHERE estado = 'reembolsada' AND fecha_reembolso >= ? AND fecha_reembolso < ?) AS reembolsos,
                (SELECT COALESCE(SUM(total_tokens), 0) FROM venta
                  WHERE estado = 'reembolsada' AND fecha_reembolso >= ? AND fecha_reembolso < ?)               AS tokens_reembolsados",
        str_repeat('ss', 9), ...array_merge(...array_fill(0, 9, [$desde, $fin])));
}
$ahora = indicadores($conexion, $desde, $fin);
$antes = indicadores($conexion, $antesDesde, $antesFin);

// B2. Serie por periodo: ventas y tokens (tabla venta) e ingreso en pesos (tabla compra_token), con la MISMA agrupación
$serieVentas = filas($conexion,
    "SELECT {$periodo('v.fecha_venta')} AS periodo, COUNT(*) AS ventas, SUM(v.total_tokens) AS tokens
       FROM venta v
      WHERE v.estado = 'completada' AND v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY periodo ORDER BY periodo", 'ss', $desde, $fin);
$serieIngreso = filas($conexion,
    "SELECT {$periodo('c.fecha')} AS periodo, COUNT(*) AS paquetes, SUM(c.monto_mxn) AS ingreso_mxn
       FROM compra_token c
      WHERE c.fecha >= ? AND c.fecha < ?
      GROUP BY periodo ORDER BY periodo", 'ss', $desde, $fin);

// Todos los periodos del rango, también los que no tuvieron ventas (así la línea no se salta huecos).
$serie = array_map(fn($p) => $p + ['ventas' => 0, 'tokens' => 0, 'paquetes' => 0, 'ingreso' => 0.0], periodos_del_rango($desde, $hasta, $agrupar));
foreach ($serieVentas as $r) if (isset($serie[$r['periodo']])) { $serie[$r['periodo']]['ventas'] = (int)$r['ventas']; $serie[$r['periodo']]['tokens'] = (int)$r['tokens']; }
foreach ($serieIngreso as $r) if (isset($serie[$r['periodo']])) { $serie[$r['periodo']]['paquetes'] = (int)$r['paquetes']; $serie[$r['periodo']]['ingreso'] = (float)$r['ingreso_mxn']; }
$serie = array_values($serie);

// B3. Ingreso en pesos por mes y paquete
$paquetesMes = filas($conexion,
    "SELECT DATE_FORMAT(c.fecha, '%Y-%m') AS mes, p.nombre AS paquete,
            COUNT(*) AS vendidos, SUM(c.tokens) AS tokens, SUM(c.monto_mxn) AS ingreso_mxn
       FROM compra_token c
       JOIN paquete_token p ON p.id_paquete = c.id_paquete
      WHERE c.fecha >= ? AND c.fecha < ?
      GROUP BY mes, p.id_paquete
      ORDER BY mes, p.tokens", 'ss', $desde, $fin);

// B4. Top 10 obras del rango (las que más generan)
$top = filas($conexion,
    "SELECT m.id_manga, m.titulo, COUNT(*) AS veces_vendida, SUM(d.precio_tokens) AS tokens, m.puntaje,
            (SELECT ROUND(AVG(c.valor), 1) FROM calificacion c WHERE c.id_manga = m.id_manga) AS calificacion
       FROM detalle_venta d
       JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
       JOIN manga m ON m.id_manga = d.id_manga
      WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY m.id_manga
      ORDER BY tokens DESC, veces_vendida DESC
      LIMIT 10", 'ss', $desde, $fin);

// B5. Ventas por día de la semana (DAYOFWEEK: 1 = domingo … 7 = sábado)
$porDiaSemana = filas($conexion,
    "SELECT DAYOFWEEK(v.fecha_venta) AS n, COUNT(*) AS ventas, SUM(v.total_tokens) AS tokens
       FROM venta v
      WHERE v.estado = 'completada' AND v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY n ORDER BY n", 'ss', $desde, $fin);
$semana = [];                                         // de lunes a domingo, con 0 en los días sin ventas
foreach ([2, 3, 4, 5, 6, 7, 1] as $n) $semana[$n] = ['dia' => ucfirst(DIAS_SEMANA[$n - 1]), 'ventas' => 0, 'tokens' => 0];
foreach ($porDiaSemana as $r) { $semana[$r['n']]['ventas'] = (int)$r['ventas']; $semana[$r['n']]['tokens'] = (int)$r['tokens']; }
$semana = array_values($semana);

// B6. Obras vendidas por nivel de precio (con el precio que se pagó ese día)
$niveles = filas($conexion,
    "SELECT n.nombre AS nivel, n.tokens AS precio, COUNT(*) AS obras_vendidas, SUM(d.precio_tokens) AS tokens
       FROM detalle_venta d
       JOIN venta v        ON v.id_venta = d.id_venta AND v.estado = 'completada'
       JOIN nivel_precio n ON n.tokens = d.precio_tokens
      WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY n.id_nivel ORDER BY n.tokens", 'ss', $desde, $fin);

// ============================ Página ========================================
encabezado('Reportes por periodo', 'reportes', [
    'Solo cuentan las ventas con <code>estado = &#39;completada&#39;</code>; la tarjeta <b>Reembolsos</b> cuenta las reembolsadas en el rango (por <code>fecha_reembolso</code>) y los tokens devueltos (CC7)',
    'Indicadores: subconsultas <code>COUNT</code>/<code>SUM</code> sobre <code>venta</code>, <code>detalle_venta</code>, <code>compra_token</code> y <code>usuario</code>, dos veces: el rango elegido y el periodo anterior del mismo largo (B1)',
    'Serie por periodo: <code>GROUP BY</code> con <code>DATE()</code>, <code>YEARWEEK(fecha, 3)</code> o <code>DATE_FORMAT(fecha, \'%Y-%m\')</code>; la expresión se elige de una <b>lista blanca</b> en PHP (B2)',
    'Ingreso por paquete: <code>compra_token</code> ⨝ <code>paquete_token</code> (B3) · Top 10: <code>detalle_venta</code> ⨝ <code>venta</code> ⨝ <code>manga</code> con <code>LIMIT 10</code> (B4)',
    'Día de la semana: <code>DAYOFWEEK()</code> (B5) · Nivel de precio: <code>detalle_venta</code> ⨝ <code>nivel_precio</code> por el precio pagado (B6)',
    'Gráficas con Chart.js 4.4.9 guardado en <code>assets/js/vendor/</code> (funciona sin internet). El ingreso en pesos es simulado: no hay cobros reales',
], 'Elige el rango en los calendarios y cómo agruparlo. Cada gráfica tiene su tabla debajo, con buscador, orden y descarga en CSV.');

$selector = "<label class='campo-f'><span>Agrupar por</span><select name='agrupar'>";
foreach (AGRUPAR as $k => [$texto]) $selector .= "<option value='$k'" . ($k === $agrupar ? ' selected' : '') . ">$texto</option>";
$selector .= "</select></label>";
formulario_rango($desde, $hasta, $atajos, ['semana', 'semana_ant', 'mes', 'mes_ant', '3meses', 'todo'], $selector);

echo "<div class='reporte-titulo'><div><h2>Del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . " · $largo días · por " . mb_strtolower(AGRUPAR[$agrupar][0]) . "</h2>
  <p class='sub'>Las flechas comparan contra los $largo días anteriores (" . e(fecha_es($antesDesde)) . " – " . e(fecha_es(mas_dias($desde, -1))) . ").</p></div>
  <button type='button' class='btn btn-principal no-imprimir' data-imprimir>Imprimir reporte</button></div>";

$tarjeta = function (string $valor, string $texto, float $ahora, float $antes, bool $acento = false): string {
    return "<div class='numero" . ($acento ? ' acento' : '') . "'><b>" . e($valor) . "</b><span>$texto</span>" . comparacion($ahora, $antes) . "</div>";
};
echo "<div class='numeros indicadores siete ocho'>"
   . $tarjeta(number_format($ahora['ventas']), 'ventas', $ahora['ventas'], $antes['ventas'], true)
   . $tarjeta(number_format($ahora['obras_vendidas']), 'obras vendidas', $ahora['obras_vendidas'], $antes['obras_vendidas'])
   . $tarjeta(number_format($ahora['tokens_gastados']), 'tokens gastados en obras', $ahora['tokens_gastados'], $antes['tokens_gastados'])
   . $tarjeta(number_format($ahora['paquetes_vendidos']), 'paquetes de tokens vendidos', $ahora['paquetes_vendidos'], $antes['paquetes_vendidos'])
   . $tarjeta('$' . number_format($ahora['ingreso_mxn'], 2), 'ingreso en pesos (simulado)', $ahora['ingreso_mxn'], $antes['ingreso_mxn'], true)
   . $tarjeta(number_format($ahora['compradores']), 'compradores distintos', $ahora['compradores'], $antes['compradores'])
   . $tarjeta(number_format($ahora['registros_nuevos']), 'registros nuevos', $ahora['registros_nuevos'], $antes['registros_nuevos'])
   . $tarjeta($ahora['reembolsos'] . ' · ' . number_format($ahora['tokens_reembolsados']) . ' tk', 'reembolsos (ventas y tokens devueltos)', $ahora['reembolsos'], $antes['reembolsos'])
   . "</div>";

/** Tabla plegable debajo de una gráfica: tabla-interactiva (buscador y orden) con descarga en CSV. */
function tabla_plegable(string $csv, array $columnas, array $filasHtml): void {
    echo "<details class='usa tabla-plegable'><summary>Ver la tabla (" . count($filasHtml) . " filas)</summary><div class='tabla-plegable-cuerpo'>
      <div class='tabla-caja'><table class='tabla tabla-interactiva' data-csv='" . e($csv) . "'><thead><tr>";
    foreach ($columnas as $c) echo "<th>" . e($c) . "</th>";
    echo "</tr></thead><tbody>" . implode('', $filasHtml) . "</tbody></table></div></div></details>";
}
$num = fn($v) => "<td class='num'>" . e($v) . "</td>";
$rangoCsv = "{$desde}_a_{$hasta}";

if ((int)$ahora['ventas'] === 0 && (int)$ahora['paquetes_vendidos'] === 0) {
    echo "<div class='aviso error'><div><b>No hay ventas ni compras de paquetes en ese rango.</b><div class='detalle'>Prueba con el atajo «Todo» o «Últimos 3 meses».</div></div></div>";
    pie();
    exit;
}

// ---- 1. Línea: ventas y tokens por periodo, con el ingreso en pesos en un segundo eje ----
echo "<section class='panel bloque-grafica'><h2>1. Ventas, tokens e ingreso por " . mb_strtolower(AGRUPAR[$agrupar][0]) . "</h2>";
grafica('gSerie', 'linea', [
    'etiquetas' => array_column($serie, 'etiqueta'),
    'series' => [
        ['nombre' => 'Tokens gastados en obras', 'datos' => array_column($serie, 'tokens'), 'eje' => 'y'],
        ['nombre' => 'Ventas', 'datos' => array_column($serie, 'ventas'), 'eje' => 'y'],
        ['nombre' => 'Ingreso en pesos (simulado)', 'datos' => array_column($serie, 'ingreso'), 'eje' => 'y2', 'tipo' => 'bar'],
    ],
    'tituloY' => 'Ventas y tokens', 'tituloY2' => 'Pesos (MXN)', 'prefijoY2' => '$',
], 340);
tabla_plegable("reporte_por_{$agrupar}_$rangoCsv", [AGRUPAR[$agrupar][0], 'Desde', 'Hasta', 'Ventas', 'Tokens', 'Paquetes', 'Ingreso MXN'],
    array_map(fn($s) => "<tr><td class='nowrap' data-orden='{$s['desde']}'>" . e($s['etiqueta']) . "</td><td class='nowrap'>{$s['desde']}</td><td class='nowrap'>{$s['hasta']}</td>"
        . $num($s['ventas']) . $num($s['tokens']) . $num($s['paquetes']) . $num('$' . number_format($s['ingreso'], 2)) . "</tr>", $serie));
echo "</section>";

echo "<div class='dos-col graficas-2'>";
// ---- 2. Barras horizontales: top 10 obras ----
echo "<section class='panel bloque-grafica'><h2>2. Las 10 obras que más generan</h2>";
grafica('gTop', 'barras-h', [
    'etiquetas' => array_map(fn($t) => mb_strimwidth($t['titulo'], 0, 34, '…'), $top),
    'series' => [['nombre' => 'Tokens', 'datos' => array_map('intval', array_column($top, 'tokens'))]],
    'tituloY' => 'Tokens generados',
], 360);
tabla_plegable("top_obras_$rangoCsv", ['#', 'Obra', 'Veces vendida', 'Tokens', 'Puntaje', 'Calificación'],
    array_map(fn($t, $i) => "<tr>" . $num($i + 1) . "<td class='titulo'><a class='enlace' href='obra_ventas.php?id={$t['id_manga']}'>" . e($t['titulo']) . "</a><small>id {$t['id_manga']}</small></td>" . $num($t['veces_vendida'])
        . $num($t['tokens']) . $num($t['puntaje'] ?? '—') . $num($t['calificacion'] ?? '—') . "</tr>", $top, array_keys($top)));
echo "</section>";

// ---- 3. Barras: ventas por día de la semana ----
echo "<section class='panel bloque-grafica'><h2>3. ¿Qué días se vende más?</h2>";
grafica('gSemana', 'barras', [
    'etiquetas' => array_column($semana, 'dia'),
    'series' => [['nombre' => 'Ventas', 'datos' => array_column($semana, 'ventas')],
                 ['nombre' => 'Tokens', 'datos' => array_column($semana, 'tokens'), 'eje' => 'y2']],
    'tituloY' => 'Ventas', 'tituloY2' => 'Tokens',
], 360);
tabla_plegable("ventas_por_dia_de_la_semana_$rangoCsv", ['Día', 'Ventas', 'Tokens'],
    array_map(fn($s, $i) => "<tr><td data-orden='$i'>" . e($s['dia']) . "</td>" . $num($s['ventas']) . $num($s['tokens']) . "</tr>", $semana, array_keys($semana)));
echo "</section>";

// ---- 4. Dona: obras vendidas por nivel de precio ----
echo "<section class='panel bloque-grafica'><h2>4. Obras vendidas por nivel de precio</h2>";
grafica('gNivel', 'dona', [
    'etiquetas' => array_map(fn($n) => "{$n['nivel']} ({$n['precio']} tokens)", $niveles),
    'series' => [['nombre' => 'Obras vendidas', 'datos' => array_map('intval', array_column($niveles, 'obras_vendidas'))]],
], 300);
$totalNiveles = array_sum(array_column($niveles, 'obras_vendidas'));
tabla_plegable("ventas_por_nivel_$rangoCsv", ['Nivel', 'Precio', 'Obras vendidas', '% de las obras', 'Tokens'],
    array_map(fn($n) => "<tr><td>" . e($n['nivel']) . "</td>" . $num($n['precio']) . $num($n['obras_vendidas'])
        . $num(($totalNiveles ? round(100 * $n['obras_vendidas'] / $totalNiveles, 1) : 0) . ' %') . $num($n['tokens']) . "</tr>", $niveles));
echo "</section>";

// ---- 5. Barras apiladas: ingreso por paquete y mes ----
$mesesPaq = array_values(array_unique(array_column($paquetesMes, 'mes')));
$nombresPaq = array_values(array_unique(array_column($paquetesMes, 'paquete')));
$seriesPaq = [];
foreach ($nombresPaq as $nombre) {
    $datos = array_fill_keys($mesesPaq, 0.0);
    foreach ($paquetesMes as $r) if ($r['paquete'] === $nombre) $datos[$r['mes']] = (float)$r['ingreso_mxn'];
    $seriesPaq[] = ['nombre' => $nombre, 'datos' => array_values($datos)];
}
echo "<section class='panel bloque-grafica'><h2>5. Ingreso por paquete y mes (simulado)</h2>";
grafica('gPaquetes', 'barras', [
    'etiquetas' => array_map(fn($m) => mb_substr(MESES[(int)substr($m, 5, 2)], 0, 3) . ' ' . substr($m, 0, 4), $mesesPaq),
    'series' => $seriesPaq, 'apilada' => true, 'tituloY' => 'Pesos (MXN)',
], 300);
tabla_plegable("ingreso_por_paquete_$rangoCsv", ['Mes', 'Paquete', 'Vendidos', 'Tokens', 'Ingreso MXN'],
    array_map(fn($r) => "<tr><td class='nowrap'>" . e($r['mes']) . "</td><td>" . e($r['paquete']) . "</td>" . $num($r['vendidos']) . $num($r['tokens'])
        . $num('$' . number_format($r['ingreso_mxn'], 2)) . "</tr>", $paquetesMes));
echo "</section></div>";

echo "<p class='pie-impresion'>MangaStore · Reporte del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . " · generado el " . e(fecha_es(hoy())) . " a las " . date('H:i')
   . " por " . e($ADMIN['nombre']) . ". El ingreso en pesos es simulado.</p>";
scripts_graficas();
pie();
