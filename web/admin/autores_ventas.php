<?php
// MangaStore — admin/autores_ventas.php: lo mismo que "Ventas por género", pero por autor (CC7).
//   - Todos los autores con los factores que explican sus ventas en el rango (D1).
//   - Al elegir uno (?autor=): sus obras (D2), su línea por semana (D3), los géneros de lo que se le compra (D4),
//     por nivel de precio (D5) y la explicación en palabras (explicacion_grupo() de _explicacion.php).
// Solo cuentan las ventas completadas (venta.estado = 'completada').
require __DIR__ . '/_comun.php';
require __DIR__ . '/_periodo.php';
require __DIR__ . '/_explicacion.php';

$atajos = atajos($conexion);
[$desde, $hasta, $fin] = rango_pedido($atajos['3meses'][1], $atajos['3meses'][2]);
$idAutor = (int)($_GET['autor'] ?? 0);

// D1. Por autor: cuánto vende y los factores. La fecha va DENTRO del LEFT JOIN para que los autores sin ventas salgan con 0.
$autores = filas($conexion,
    "SELECT a.id_autor, a.nombre AS autor,
            COUNT(d.id_detalle)                                   AS obras_vendidas,
            COALESCE(SUM(d.precio_tokens), 0)                     AS tokens,
            COUNT(DISTINCT ma.id_manga)                           AS obras_catalogo,
            COUNT(DISTINCT d.id_manga)                            AS obras_con_venta,
            ROUND(COUNT(d.id_detalle) / NULLIF(COUNT(DISTINCT ma.id_manga), 0), 1) AS ventas_por_obra,
            (SELECT ROUND(AVG(mm.precio_base_tokens), 1) FROM manga_autor x JOIN manga mm ON mm.id_manga = x.id_manga
              WHERE x.id_autor = a.id_autor AND mm.activo = 1)    AS precio_promedio,
            (SELECT ROUND(AVG(mm.puntaje), 2) FROM manga_autor x JOIN manga mm ON mm.id_manga = x.id_manga
              WHERE x.id_autor = a.id_autor AND mm.activo = 1)    AS puntaje_promedio,
            (SELECT ROUND(AVG(c.valor), 1) FROM calificacion c JOIN manga_autor x ON x.id_manga = c.id_manga
              WHERE x.id_autor = a.id_autor)                      AS calificacion_usuarios,
            COUNT(DISTINCT v.id_usuario)                          AS compradores
       FROM autor a
       JOIN manga_autor ma ON ma.id_autor = a.id_autor
       LEFT JOIN (detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
                                               AND v.fecha_venta >= ? AND v.fecha_venta < ?)
              ON d.id_manga = ma.id_manga
      GROUP BY a.id_autor
      ORDER BY tokens DESC, a.nombre", 'ss', $desde, $fin);

// D0. Promedios del catálogo y totales del rango (para comparar)
$global = fila($conexion,
    "SELECT (SELECT COUNT(*) FROM manga)                                                    AS obras,
            (SELECT ROUND(AVG(precio_base_tokens), 1) FROM manga WHERE activo = 1)          AS precio_promedio,
            (SELECT ROUND(AVG(puntaje), 2) FROM manga WHERE activo = 1)                     AS puntaje_promedio,
            (SELECT ROUND(AVG(valor), 1) FROM calificacion)                                 AS calificacion_usuarios,
            (SELECT COUNT(*) FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
              WHERE v.fecha_venta >= ? AND v.fecha_venta < ?)                               AS obras_vendidas,
            (SELECT COALESCE(SUM(total_tokens), 0) FROM venta
              WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)        AS tokens", 'ssss', $desde, $fin, $desde, $fin);
$totalTokens = (int)$global['tokens'];
$vpoGlobal = $global['obras'] > 0 ? round($global['obras_vendidas'] / $global['obras'], 1) : 0.0;
$promObras = $autores ? round(array_sum(array_column($autores, 'obras_catalogo')) / count($autores), 1) : 0.0;
$maxTokens = $autores ? max(array_column($autores, 'tokens')) : 0;
foreach ($autores as $i => &$a) {
    $a['pct_tokens'] = $totalTokens > 0 ? round(100 * $a['tokens'] / $totalTokens, 1) : 0.0;
    $a['lugar'] = $i + 1;
}
unset($a);
$autor = null;
foreach ($autores as $a) if ((int)$a['id_autor'] === $idAutor) $autor = $a;

$obras = $semanas = $generos = $niveles = [];
if ($autor) {
    // D2. Sus obras ordenadas por lo que generan en el rango
    $obras = filas($conexion,
        "SELECT m.id_manga, m.titulo, m.tipo, COALESCE(m.portada_local, m.url_imagen) AS portada, m.precio_base_tokens AS precio,
                (SELECT n.nombre FROM nivel_precio n WHERE n.tokens = m.precio_base_tokens LIMIT 1) AS nivel, m.puntaje,
                (SELECT ROUND(AVG(c.valor), 1) FROM calificacion c WHERE c.id_manga = m.id_manga) AS calificacion,
                COUNT(d.id_detalle) AS veces_vendida, COALESCE(SUM(d.precio_tokens), 0) AS tokens
           FROM manga_autor ma
           JOIN manga m ON m.id_manga = ma.id_manga
           LEFT JOIN (detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
                                                   AND v.fecha_venta >= ? AND v.fecha_venta < ?)
                  ON d.id_manga = m.id_manga
          WHERE ma.id_autor = ?
          GROUP BY m.id_manga ORDER BY tokens DESC, veces_vendida DESC, m.titulo", 'ssi', $desde, $fin, $idAutor);
    // D3. Por semana
    $porSemana = filas($conexion,
        "SELECT YEARWEEK(v.fecha_venta, 3) AS periodo, COUNT(*) AS obras_vendidas, SUM(d.precio_tokens) AS tokens
           FROM detalle_venta d
           JOIN venta v        ON v.id_venta = d.id_venta AND v.estado = 'completada'
           JOIN manga_autor ma ON ma.id_manga = d.id_manga AND ma.id_autor = ?
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY periodo ORDER BY periodo", 'iss', $idAutor, $desde, $fin);
    $semanas = array_map(fn($p) => $p + ['obras_vendidas' => 0, 'tokens' => 0], periodos_del_rango($desde, $hasta, 'semana'));
    foreach ($porSemana as $r) if (isset($semanas[$r['periodo']])) {
        $semanas[$r['periodo']]['obras_vendidas'] = (int)$r['obras_vendidas'];
        $semanas[$r['periodo']]['tokens'] = (int)$r['tokens'];
    }
    $semanas = array_values($semanas);
    // D4. Géneros de lo que se le compra (para la frase "lo que más se vende de este autor también es de…")
    $generos = filas($conexion,
        "SELECT g.nombre AS combinado_con, COUNT(*) AS obras_vendidas
           FROM detalle_venta d
           JOIN venta v         ON v.id_venta = d.id_venta AND v.estado = 'completada'
           JOIN manga_autor ma  ON ma.id_manga = d.id_manga AND ma.id_autor = ?
           JOIN manga_genero mg ON mg.id_manga = d.id_manga
           JOIN genero g        ON g.id_genero = mg.id_genero
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY g.id_genero ORDER BY obras_vendidas DESC LIMIT 8", 'iss', $idAutor, $desde, $fin);
    // D5. Por nivel de precio
    $niveles = filas($conexion,
        "SELECT n.nombre AS nivel, n.tokens AS precio, COUNT(*) AS obras_vendidas, SUM(d.precio_tokens) AS tokens
           FROM detalle_venta d
           JOIN venta v        ON v.id_venta = d.id_venta AND v.estado = 'completada'
           JOIN manga_autor ma ON ma.id_manga = d.id_manga AND ma.id_autor = ?
           JOIN nivel_precio n ON n.tokens = d.precio_tokens
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY n.id_nivel ORDER BY n.tokens", 'iss', $idAutor, $desde, $fin);
}

encabezado($autor ? 'Ventas por autor: ' . $autor['autor'] : 'Ventas por autor', 'autores_ventas', [
    'Igual que «Ventas por género»: <code>autor</code> ⨝ <code>manga_autor</code> ⟕ (<code>detalle_venta</code> ⨝ <code>venta</code>) con la fecha dentro del <code>LEFT JOIN</code> (D1)',
    'Solo cuentan las ventas con <code>estado = \'completada\'</code>; promedios con <code>AVG</code> en subconsultas y compradores con <code>COUNT(DISTINCT)</code>',
    'Al elegir un autor: sus obras (D2), su línea por semana con <code>YEARWEEK(fecha, 3)</code> (D3), los géneros de lo que se le compra (D4) y el nivel de precio (D5)',
    'La explicación en palabras es la misma función de los géneros, generalizada (<code>explicacion_grupo()</code> en <code>admin/_explicacion.php</code>)',
], 'Qué autor vende más y <b>por qué</b>. Da clic en un autor para ver su desglose.');

formulario_rango($desde, $hasta, $atajos, ['semana', 'semana_ant', 'mes', 'mes_ant', '3meses', 'todo'], '', ['autor' => $autor ? $idAutor : null]);
echo "<div class='aviso nota'><div><b>Una obra con varios autores cuenta en cada uno.</b><div class='detalle'>Total real del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . ": "
   . number_format($global['obras_vendidas']) . " obras vendidas y " . number_format($totalTokens) . " tokens.</div></div></div>";
$num = fn($v) => "<td class='num'>" . e($v ?? '—') . "</td>";
$rangoCsv = "{$desde}_a_{$hasta}";

if ($autor) {
    $conVenta = count(array_filter($autores, fn($a) => $a['obras_vendidas'] > 0));
    $frases = explicacion_grupo($autor, $autor['autor'], PALABRAS_AUTOR, $global, $promObras, $vpoGlobal, $conVenta, $obras, $generos, $niveles, $desde, $hasta);
    echo "<p><a class='btn btn-borde btn-chico' href='" . e(url_con(['autor' => null])) . "'>← Todos los autores</a></p>
      <section class='panel explicacion'><h2>¿Por qué " . e($autor['autor']) . " vende lo que vende?</h2>";
    foreach ($frases as $i => $f) echo "<p" . ($i === 0 ? " class='principal'" : '') . ">" . e($f) . "</p>";
    echo "<p class='ayuda'>Texto armado con los números de esta página (D1–D5); «cerca del promedio» = a 10 % o menos.</p></section>";
    echo "<div class='numeros'>"
       . "<div class='numero acento'><b>" . number_format($autor['tokens']) . "</b><span>tokens · {$autor['pct_tokens']} % del periodo</span></div>"
       . "<div class='numero'><b>{$autor['obras_vendidas']}</b><span>obras vendidas</span></div>"
       . "<div class='numero'><b>{$autor['obras_catalogo']}</b><span>obras en catálogo (promedio $promObras)</span></div>"
       . "<div class='numero'><b>" . e($autor['ventas_por_obra'] ?? '—') . "</b><span>ventas por obra (catálogo $vpoGlobal)</span></div>"
       . "<div class='numero'><b>" . e($autor['puntaje_promedio'] ?? '—') . "</b><span>puntaje promedio (catálogo {$global['puntaje_promedio']})</span></div>"
       . "<div class='numero'><b>{$autor['compradores']}</b><span>compradores distintos</span></div></div>";
    if ((int)$autor['obras_vendidas'] > 0) {
        echo "<section class='panel bloque-grafica'><h2>" . e($autor['autor']) . " por semana</h2>";
        grafica('gAutorSemana', 'linea', ['etiquetas' => array_column($semanas, 'etiqueta'),
            'series' => [['nombre' => 'Tokens', 'datos' => array_column($semanas, 'tokens')],
                         ['nombre' => 'Obras vendidas', 'datos' => array_column($semanas, 'obras_vendidas')]], 'tituloY' => 'Tokens y obras vendidas'], 260);
        echo "</section><div class='dos-col graficas-2'><section class='panel bloque-grafica'><h2>Géneros de lo que se le compra</h2>";
        grafica('gAutorGeneros', 'barras-h', ['etiquetas' => array_column($generos, 'combinado_con'),
            'series' => [['nombre' => 'Obras vendidas', 'datos' => array_map('intval', array_column($generos, 'obras_vendidas'))]], 'tituloY' => 'Obras vendidas'], 260);
        echo "</section><section class='panel bloque-grafica'><h2>Por nivel de precio</h2>";
        grafica('gAutorNivel', 'dona', ['etiquetas' => array_map(fn($n) => "{$n['nivel']} ({$n['precio']} tokens)", $niveles),
            'series' => [['nombre' => 'Obras vendidas', 'datos' => array_map('intval', array_column($niveles, 'obras_vendidas'))]]], 260);
        echo "</section></div>";
    }
    echo "<h2>Obras de " . e($autor['autor']) . "</h2><div class='tabla-caja'><table class='tabla tabla-interactiva' data-csv='obras_autor_{$idAutor}_$rangoCsv'><thead><tr>
      <th data-sin-orden>Portada</th><th>Obra</th><th>Precio</th><th>Nivel</th><th>Puntaje</th><th>Calif.</th><th>Veces vendida</th><th>Tokens</th></tr></thead><tbody>";
    foreach ($obras as $o) echo "<tr><td>" . html_portada($o['portada']) . "</td><td class='titulo'><a class='enlace' href='obra_ventas.php?id={$o['id_manga']}'>" . e($o['titulo']) . "</a><small>" . e($o['tipo']) . "</small></td>"
        . $num($o['precio']) . "<td>" . e($o['nivel'] ?? '—') . "</td>" . $num($o['puntaje']) . $num($o['calificacion']) . $num($o['veces_vendida']) . "<td class='num'><b>{$o['tokens']}</b></td></tr>";
    echo "</tbody></table></div><h2>Comparado con los demás autores</h2>";
} else {
    $top = array_slice(array_values(array_filter($autores, fn($a) => $a['tokens'] > 0)), 0, 15);
    if ($top) {
        echo "<section class='panel bloque-grafica'><h2>Los 15 autores que más generan</h2>";
        grafica('gAutores', 'barras-h', ['etiquetas' => array_column($top, 'autor'),
            'series' => [['nombre' => 'Tokens', 'datos' => array_map('intval', array_column($top, 'tokens'))]], 'tituloY' => 'Tokens generados'], 26 * count($top) + 70);
        echo "</section>";
    }
}
echo "<div class='tabla-caja alto-fijo'><table class='tabla tabla-interactiva' data-csv='ventas_por_autor_$rangoCsv'><thead><tr><th>Autor</th><th>Vendidas</th><th>Tokens</th>
  <th data-sin-orden>&nbsp;</th><th>% del total</th><th>Obras</th><th>Con venta</th><th>Ventas/obra</th><th>Precio</th><th>Puntaje</th><th>Calif.</th><th>Compran</th></tr></thead><tbody>";
foreach ($autores as $a) {
    echo "<tr" . ((int)$a['id_autor'] === $idAutor ? " class='elegida'" : '') . "><td class='titulo'><a href='" . e(url_con(['autor' => $a['id_autor']])) . "'>" . e($a['autor']) . "</a></td>"
       . $num($a['obras_vendidas']) . "<td class='num'><b>{$a['tokens']}</b></td><td class='celda-barra'>" . mini_barra((float)$a['tokens'], (float)$maxTokens) . "</td>"
       . $num(number_format($a['pct_tokens'], 1) . ' %') . $num($a['obras_catalogo']) . $num($a['obras_con_venta']) . $num($a['ventas_por_obra'])
       . $num($a['precio_promedio']) . $num($a['puntaje_promedio']) . $num($a['calificacion_usuarios']) . $num($a['compradores']) . "</tr>";
}
echo "</tbody></table></div><p class='cuenta-filas'>Promedios: $promObras obras por autor · $vpoGlobal ventas por obra en el catálogo · precio {$global['precio_promedio']} · puntaje {$global['puntaje_promedio']}.</p>";
scripts_graficas();
pie();
