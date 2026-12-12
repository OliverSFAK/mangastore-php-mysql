<?php
// MangaStore — admin/obra_ventas.php?id=: las ventas de una obra (CC7).
// Ventas por semana, compradores, distribución de calificaciones 0–5, reembolsos y su lugar dentro de cada uno de sus géneros.
// Solo cuentan como venta las completadas; los reembolsos se muestran aparte.
require __DIR__ . '/_comun.php';
require __DIR__ . '/_periodo.php';

$id = (int)($_GET['id'] ?? 0);
$obra = $id > 0 ? fila($conexion, "SELECT id_manga, titulo, tipo, estado, puntaje, precio_base_tokens, nivel, volumenes, total_paginas, activo, portada,
                                          autores, generos, fecha_alta, calificacion_promedio, votos, ventas
                                     FROM v_catalogo WHERE id_manga = ?", 'i', $id) : null;
if (!$obra) { aviso("No existe la obra con id $id.", false); volver('mangas.php'); }

$atajos = atajos($conexion);
[$desde, $hasta, $fin] = rango_pedido($atajos['3meses'][1], $atajos['3meses'][2]);

// E1. Resumen del rango
$r = fila($conexion,
    "SELECT COUNT(*) AS ventas, COALESCE(SUM(d.precio_tokens), 0) AS tokens, COUNT(DISTINCT v.id_usuario) AS compradores
       FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
      WHERE d.id_manga = ? AND v.fecha_venta >= ? AND v.fecha_venta < ?", 'iss', $id, $desde, $fin);
$reemb = fila($conexion,
    "SELECT COUNT(*) AS n, COALESCE(SUM(d.precio_tokens), 0) AS tokens
       FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'reembolsada'
      WHERE d.id_manga = ?", 'i', $id);

// E2. Por semana
$porSemana = filas($conexion,
    "SELECT YEARWEEK(v.fecha_venta, 3) AS periodo, COUNT(*) AS ventas, SUM(d.precio_tokens) AS tokens
       FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
      WHERE d.id_manga = ? AND v.fecha_venta >= ? AND v.fecha_venta < ?
      GROUP BY periodo ORDER BY periodo", 'iss', $id, $desde, $fin);
$semanas = array_map(fn($p) => $p + ['ventas' => 0, 'tokens' => 0], periodos_del_rango($desde, $hasta, 'semana'));
foreach ($porSemana as $s) if (isset($semanas[$s['periodo']])) { $semanas[$s['periodo']]['ventas'] = (int)$s['ventas']; $semanas[$s['periodo']]['tokens'] = (int)$s['tokens']; }
$semanas = array_values($semanas);

// E3. Compradores (todo el historial, también los reembolsos)
$compradores = filas($conexion,
    "SELECT v.id_venta, v.fecha_venta, v.estado, v.motivo_reembolso, v.fecha_reembolso, d.precio_tokens, u.id_usuario, u.nombre, u.email,
            c.valor AS calificacion
       FROM detalle_venta d
       JOIN venta v          ON v.id_venta = d.id_venta
       JOIN usuario u        ON u.id_usuario = v.id_usuario
       LEFT JOIN calificacion c ON c.id_usuario = v.id_usuario AND c.id_manga = d.id_manga
      WHERE d.id_manga = ? ORDER BY v.fecha_venta DESC", 'i', $id);

// E4. Distribución de calificaciones 0–5
$dist = array_fill(0, 6, 0);
foreach (filas($conexion, "SELECT valor, COUNT(*) AS n FROM calificacion WHERE id_manga = ? GROUP BY valor", 'i', $id) as $c) $dist[(int)$c['valor']] = (int)$c['n'];
$maxDist = max($dist) ?: 1;

// E5. Lugar dentro de cada uno de sus géneros (por tokens en el rango): tokens de TODAS las obras de esos géneros;
// el lugar se cuenta en PHP (1 + cuántas obras del género generaron más).
$tokensGenero = filas($conexion,
    "SELECT mg.id_genero, g.nombre, mg2.id_manga, COALESCE(SUM(d2.precio_tokens), 0) AS tokens
       FROM manga_genero mg
       JOIN genero g         ON g.id_genero = mg.id_genero
       JOIN manga_genero mg2 ON mg2.id_genero = mg.id_genero
       LEFT JOIN (detalle_venta d2 JOIN venta v2 ON v2.id_venta = d2.id_venta AND v2.estado = 'completada'
                                              AND v2.fecha_venta >= ? AND v2.fecha_venta < ?)
              ON d2.id_manga = mg2.id_manga
      WHERE mg.id_manga = ?
      GROUP BY mg.id_genero, g.nombre, mg2.id_manga", 'ssi', $desde, $fin, $id);
$lugares = [];
foreach ($tokensGenero as $t) {
    $l = &$lugares[$t['id_genero']];
    $l ??= ['id_genero' => $t['id_genero'], 'nombre' => $t['nombre'], 'obras_genero' => 0, 'lugar' => 1];
    $l['obras_genero']++;
    if ((int)$t['tokens'] > (int)$r['tokens']) $l['lugar']++;
    unset($l);
}
usort($lugares, fn($a, $b) => strcmp($a['nombre'], $b['nombre']));

encabezado('Ventas de una obra', 'catalogo', [
    'Resumen y semanas: <code>detalle_venta</code> ⨝ <code>venta</code> con <code>estado = \'completada\'</code> y <code>YEARWEEK(fecha, 3)</code>',
    'Compradores: <code>detalle_venta</code> ⨝ <code>venta</code> ⨝ <code>usuario</code> ⟕ <code>calificacion</code> (también los reembolsos, con su sello)',
    'Distribución 0–5: <code>calificacion</code> con <code>GROUP BY valor</code>',
    'Lugar en su género: <code>manga_genero</code> unida consigo misma ⟕ ventas del rango; el lugar = 1 + las obras del género que generaron más tokens',
], "<a href='mangas.php'>← Catálogo</a> · <a href='editar_manga.php?id=$id'>Editar la obra</a> · <a href='tomos.php?id_manga=$id'>Tomos</a>");

echo "<section class='panel obra-cabeza'>" . html_portada($obra['portada'], 'portada-grande') . "<div><h2 style='margin:0'>" . e($obra['titulo']) . "</h2>
  <p class='sub'>" . e($obra['tipo']) . " · " . e($obra['estado']) . " · " . e($obra['autores'] ?? 'Sin autor') . "<br>" . e($obra['generos'] ?? 'Sin género') . "</p>
  <p class='sub'>{$obra['volumenes']} tomos · " . number_format($obra['total_paginas']) . " páginas · nivel " . e($obra['nivel'] ?? '—') . " ({$obra['precio_base_tokens']} tokens) · puntaje "
  . e((float)$obra['puntaje']) . " · " . ($obra['activo'] ? "<span class='pastilla verde'>Activa</span>" : "<span class='pastilla roja'>Desactivada</span>") . "</p></div></section>";

formulario_rango($desde, $hasta, $atajos, ['mes', 'mes_ant', '3meses', 'todo'], '', ['id' => $id]);
echo "<div class='numeros'>"
   . "<div class='numero acento'><b>{$r['ventas']}</b><span>ventas del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . "</span></div>"
   . "<div class='numero'><b>{$r['tokens']}</b><span>tokens en el rango</span></div>"
   . "<div class='numero'><b>{$r['compradores']}</b><span>compradores distintos</span></div>"
   . "<div class='numero'><b>{$obra['ventas']}</b><span>ventas en total (completadas)</span></div>"
   . "<div class='numero'><b>{$reemb['n']} · {$reemb['tokens']} tk</b><span>reembolsos (todo el historial)</span></div>"
   . "<div class='numero'><b>" . e($obra['calificacion_promedio'] ?? '—') . "</b><span>calificación de usuarios ({$obra['votos']} votos)</span></div></div>";

echo "<section class='panel bloque-grafica'><h2>Ventas por semana</h2>";
grafica('gObraSemana', 'linea', ['etiquetas' => array_column($semanas, 'etiqueta'),
    'series' => [['nombre' => 'Ventas', 'datos' => array_column($semanas, 'ventas')], ['nombre' => 'Tokens', 'datos' => array_column($semanas, 'tokens'), 'eje' => 'y2']],
    'tituloY' => 'Ventas', 'tituloY2' => 'Tokens'], 260);
echo "</section>";

echo "<div class='dos-col'><section class='panel'><h2>Calificaciones (0 a 5)</h2><div class='distribucion'>";
for ($v = 5; $v >= 0; $v--) {
    echo "<span class='estrellas'>" . ($v ? str_repeat('★', $v) : '0 ★') . "</span><span class='barra-h'><i style='width:" . round(100 * $dist[$v] / $maxDist) . "%'></i></span><b class='num'>{$dist[$v]}</b>";
}
echo "</div><p class='ayuda'>" . array_sum($dist) . " calificaciones; solo califica quien la tiene en su biblioteca.</p></section>
  <section class='panel'><h2>Lugar en sus géneros</h2>";
if (!$lugares) echo "<p class='cuenta-filas'>La obra no tiene géneros.</p>";
else {
    echo "<table class='tabla'><thead><tr><th>Género</th><th>Lugar por tokens</th><th></th></tr></thead><tbody>";
    foreach ($lugares as $l) echo "<tr><td><a class='enlace' href='generos_ventas.php?genero={$l['id_genero']}&amp;desde=$desde&amp;hasta=$hasta'>" . e($l['nombre']) . "</a></td>
        <td class='num'><b>{$l['lugar']}</b> de {$l['obras_genero']}</td><td class='ayuda'>en el rango elegido</td></tr>";
    echo "</tbody></table><p class='ayuda'>Si varias obras empatan, comparten el lugar.</p>";
}
echo "</section></div>";

echo "<h2>Compradores (" . count($compradores) . ")</h2>";
if (!$compradores) echo "<p class='cuenta-filas'>Nadie la ha comprado.</p>";
else {
    echo "<div class='tabla-caja alto-fijo'><table class='tabla tabla-interactiva' data-csv='compradores_obra_$id'><thead><tr><th>Fecha</th><th>Comprador</th><th>Pagó</th><th>Calificó</th><th>Venta</th><th>Estado</th></tr></thead><tbody>";
    foreach ($compradores as $c) {
        $re = $c['estado'] === 'reembolsada';
        echo "<tr" . ($re ? " class='reembolsada'" : '') . "><td class='nowrap'>" . e(substr($c['fecha_venta'], 0, 16)) . "</td><td class='titulo'>" . liga_usuario($c['id_usuario'], $c['nombre']) . "<small>" . e($c['email']) . "</small></td>
          <td class='num tachar'>{$c['precio_tokens']}</td><td class='num'>" . e($c['calificacion'] ?? '—') . "</td>
          <td><a class='enlace' href='../recibo.php?venta={$c['id_venta']}'>#{$c['id_venta']}</a></td>
          <td>" . ($re ? sello_reembolso($c['fecha_reembolso'], $c['motivo_reembolso']) : "<span class='pastilla verde'>Completada</span>") . "</td></tr>";
    }
    echo "</tbody></table></div>";
}
scripts_graficas();
pie();
