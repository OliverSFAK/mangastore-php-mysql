<?php
// MangaStore — admin/generos_ventas.php: la consulta 4 ampliada. "Ya sé que Acción vende más, pero ¿por qué?"
//   - Todos los géneros del rango con los factores que explican sus ventas (C1 de bd_v2/reportes.sql).
//   - Al elegir un género (?genero=1): sus obras (C2), su línea por semana (C3), con qué géneros se combina (C4),
//     por nivel de precio (C5) y una explicación en palabras armada SOLO con esos números.
require __DIR__ . '/_comun.php';
require __DIR__ . '/_periodo.php';
require __DIR__ . '/_explicacion.php';


$atajos = atajos($conexion);
if (($_GET['rango'] ?? '') === 'todo') {      // así llega el botón "Ver desglose" de la consulta 4, que es de todo el historial
    [$_GET['desde'], $_GET['hasta']] = [$atajos['todo'][1], $atajos['todo'][2]];
    unset($_GET['rango']);
}
[$desde, $hasta, $fin] = rango_pedido($atajos['3meses'][1], $atajos['3meses'][2]);
$idGenero = (int)($_GET['genero'] ?? 0);

// C1. Por género: cuánto vende y los factores que lo explican.
// La fecha va DENTRO del LEFT JOIN para que los géneros sin ventas en el rango salgan con 0.
$generos = filas($conexion,
    "SELECT g.id_genero, g.nombre AS genero,
            COUNT(d.id_detalle)                                   AS obras_vendidas,
            COALESCE(SUM(d.precio_tokens), 0)                     AS tokens,
            COUNT(DISTINCT mg.id_manga)                           AS obras_catalogo,
            COUNT(DISTINCT d.id_manga)                            AS obras_con_venta,
            ROUND(COUNT(d.id_detalle) / NULLIF(COUNT(DISTINCT mg.id_manga), 0), 1) AS ventas_por_obra,
            (SELECT ROUND(AVG(mm.precio_base_tokens), 1) FROM manga_genero x JOIN manga mm ON mm.id_manga = x.id_manga
              WHERE x.id_genero = g.id_genero AND mm.activo = 1)  AS precio_promedio,
            (SELECT ROUND(AVG(mm.puntaje), 2) FROM manga_genero x JOIN manga mm ON mm.id_manga = x.id_manga
              WHERE x.id_genero = g.id_genero AND mm.activo = 1)  AS puntaje_promedio,
            (SELECT ROUND(AVG(c.valor), 1) FROM calificacion c JOIN manga_genero x ON x.id_manga = c.id_manga
              WHERE x.id_genero = g.id_genero)                    AS calificacion_usuarios,
            COUNT(DISTINCT v.id_usuario)                          AS compradores
       FROM genero g
       LEFT JOIN manga_genero mg ON mg.id_genero = g.id_genero
       LEFT JOIN (detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
                                               AND v.fecha_venta >= ? AND v.fecha_venta < ?)
              ON d.id_manga = mg.id_manga
      GROUP BY g.id_genero
      ORDER BY tokens DESC, g.nombre", 'ss', $desde, $fin);

// C0. Los promedios contra los que se compara cada género: todo el catálogo y todas las ventas del rango
$global = fila($conexion,
    "SELECT (SELECT COUNT(*) FROM manga)                                                    AS obras,
            (SELECT ROUND(AVG(precio_base_tokens), 1) FROM manga WHERE activo = 1)          AS precio_promedio,
            (SELECT ROUND(AVG(puntaje), 2) FROM manga WHERE activo = 1)                     AS puntaje_promedio,
            (SELECT ROUND(AVG(valor), 1) FROM calificacion)                                 AS calificacion_usuarios,
            (SELECT COUNT(*) FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
              WHERE v.fecha_venta >= ? AND v.fecha_venta < ?)                               AS obras_vendidas,
            (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)                                   AS tokens", 'ssss', $desde, $fin, $desde, $fin);
$totalTokens = (int)$global['tokens'];
$ventasPorObraGlobal = $global['obras'] > 0 ? round($global['obras_vendidas'] / $global['obras'], 1) : 0.0;
$conObras = array_filter($generos, fn($g) => $g['obras_catalogo'] > 0);
$promObrasPorGenero = $conObras ? round(array_sum(array_column($conObras, 'obras_catalogo')) / count($conObras), 1) : 0.0;
$maxTokens = $generos ? max(array_column($generos, 'tokens')) : 0;
foreach ($generos as $i => &$g) {
    $g['pct_tokens'] = $totalTokens > 0 ? round(100 * $g['tokens'] / $totalTokens, 1) : 0.0;
    $g['lugar'] = $i + 1;
}
unset($g);

$genero = null;
foreach ($generos as $g) if ((int)$g['id_genero'] === $idGenero) $genero = $g;

// ============================ Un género elegido =============================
$obras = $semanas = $combinados = $niveles = [];
if ($genero) {
    // C2. Sus obras ordenadas por lo que generan en el rango
    $obras = filas($conexion,
        "SELECT m.id_manga, m.titulo, m.tipo, COALESCE(m.portada_local, m.url_imagen) AS portada, m.precio_base_tokens AS precio,
                (SELECT n.nombre FROM nivel_precio n WHERE n.tokens = m.precio_base_tokens LIMIT 1) AS nivel,
                m.puntaje,
                (SELECT ROUND(AVG(c.valor), 1) FROM calificacion c WHERE c.id_manga = m.id_manga) AS calificacion,
                COUNT(d.id_detalle) AS veces_vendida, COALESCE(SUM(d.precio_tokens), 0) AS tokens,
                DATE(m.fecha_alta) AS en_catalogo_desde
           FROM manga_genero mg
           JOIN manga m ON m.id_manga = mg.id_manga
           LEFT JOIN (detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
                                                   AND v.fecha_venta >= ? AND v.fecha_venta < ?)
                  ON d.id_manga = m.id_manga
          WHERE mg.id_genero = ?
          GROUP BY m.id_manga
          ORDER BY tokens DESC, veces_vendida DESC, m.titulo", 'ssi', $desde, $fin, $idGenero);
    // C3. El género a lo largo del tiempo, por semana
    $porSemana = filas($conexion,
        "SELECT YEARWEEK(v.fecha_venta, 3) AS periodo, COUNT(*) AS obras_vendidas, SUM(d.precio_tokens) AS tokens
           FROM detalle_venta d
           JOIN venta v         ON v.id_venta = d.id_venta AND v.estado = 'completada'
           JOIN manga_genero mg ON mg.id_manga = d.id_manga AND mg.id_genero = ?
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY periodo ORDER BY periodo", 'iss', $idGenero, $desde, $fin);
    $semanas = array_map(fn($p) => $p + ['obras_vendidas' => 0, 'tokens' => 0], periodos_del_rango($desde, $hasta, 'semana'));
    foreach ($porSemana as $r) if (isset($semanas[$r['periodo']])) {
        $semanas[$r['periodo']]['obras_vendidas'] = (int)$r['obras_vendidas'];
        $semanas[$r['periodo']]['tokens'] = (int)$r['tokens'];
    }
    $semanas = array_values($semanas);
    // C4. Con qué otros géneros se combina en lo vendido
    $combinados = filas($conexion,
        "SELECT g2.nombre AS combinado_con, COUNT(*) AS obras_vendidas
           FROM detalle_venta d
           JOIN venta v          ON v.id_venta = d.id_venta AND v.estado = 'completada'
           JOIN manga_genero mg1 ON mg1.id_manga = d.id_manga AND mg1.id_genero = ?
           JOIN manga_genero mg2 ON mg2.id_manga = d.id_manga AND mg2.id_genero <> ?
           JOIN genero g2        ON g2.id_genero = mg2.id_genero
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY g2.id_genero ORDER BY obras_vendidas DESC LIMIT 8", 'iiss', $idGenero, $idGenero, $desde, $fin);
    // C5. Por nivel de precio dentro del género
    $niveles = filas($conexion,
        "SELECT n.nombre AS nivel, n.tokens AS precio, COUNT(*) AS obras_vendidas, SUM(d.precio_tokens) AS tokens
           FROM detalle_venta d
           JOIN venta v         ON v.id_venta = d.id_venta AND v.estado = 'completada'
           JOIN manga_genero mg ON mg.id_manga = d.id_manga AND mg.id_genero = ?
           JOIN nivel_precio n  ON n.tokens = d.precio_tokens
          WHERE v.fecha_venta >= ? AND v.fecha_venta < ?
          GROUP BY n.id_nivel ORDER BY n.tokens", 'iss', $idGenero, $desde, $fin);
}

/** La explicación de un género (la función general está en _explicacion.php). */
function explicacion_genero(array $g, array $global, float $promObras, float $vpoGlobal, int $generosConVenta,
                            array $obras, array $combinados, array $niveles, string $desde, string $hasta): array {
    return explicacion_grupo($g, $g['genero'], PALABRAS_GENERO, $global, $promObras, $vpoGlobal, $generosConVenta, $obras, $combinados, $niveles, $desde, $hasta);
}

// ============================ Página ========================================
encabezado($genero ? 'Ventas por género: ' . $genero['genero'] : 'Ventas por género', 'generos_ventas', [
    'Es la <a class="enlace" href="consultas.php#c4">consulta 4</a> ampliada: <code>genero</code> ⟕ <code>manga_genero</code> ⟕ (<code>detalle_venta</code> ⨝ <code>venta</code>); la fecha va dentro del <code>LEFT JOIN</code> para que los géneros sin ventas salgan con 0 (C1 de <code>bd_v2/reportes.sql</code>)',
    'Factores por género: obras en catálogo, obras con venta, ventas por obra, precio y puntaje promedio (subconsultas con <code>AVG</code>), calificación de usuarios y compradores (<code>COUNT(DISTINCT)</code>)',
    'Al elegir un género: sus obras (C2), su línea por semana con <code>YEARWEEK(fecha, 3)</code> (C3), con qué géneros se combina: <code>manga_genero</code> unida consigo misma (C4), y por nivel de precio (C5)',
    'La explicación en palabras se arma en PHP comparando esos números con el promedio; un factor se menciona como causa si se aleja más de 10 %',
], 'No basta saber qué género vende más: aquí se ve <b>por qué</b>. Da clic en un género para ver su desglose.');

formulario_rango($desde, $hasta, $atajos, ['semana', 'semana_ant', 'mes', 'mes_ant', '3meses', 'todo'], '', ['genero' => $genero ? $idGenero : null]);
echo "<div class='aviso nota'><div><b>Una obra con varios géneros cuenta en cada uno; por eso la suma por género es mayor que el total.</b>
  <div class='detalle'>Total real del " . e(fecha_es($desde)) . " al " . e(fecha_es($hasta)) . ": " . number_format($global['obras_vendidas']) . " obras vendidas y "
  . number_format($totalTokens) . " tokens.</div></div></div>";

$num = fn($v) => "<td class='num'>" . e($v ?? '—') . "</td>";
$rangoCsv = "{$desde}_a_{$hasta}";

if ($genero) {
    $conVenta = count(array_filter($generos, fn($g) => $g['obras_vendidas'] > 0));
    $frases = explicacion_genero($genero, $global, $promObrasPorGenero, $ventasPorObraGlobal, $conVenta, $obras, $combinados, $niveles, $desde, $hasta);
    echo "<p><a class='btn btn-borde btn-chico' href='" . e(url_con(['genero' => null])) . "'>← Todos los géneros</a></p>";
    echo "<section class='panel explicacion'><h2>¿Por qué " . e($genero['genero']) . " vende lo que vende?</h2>";
    foreach ($frases as $i => $f) echo "<p" . ($i === 0 ? " class='principal'" : '') . ">" . e($f) . "</p>";
    echo "<p class='ayuda'>Texto armado con los números de esta página (consultas C1–C5); «cerca del promedio» = a 10 % o menos.</p></section>";

    echo "<div class='numeros'>"
       . "<div class='numero acento'><b>" . number_format($genero['tokens']) . "</b><span>tokens · {$genero['pct_tokens']} % del periodo</span></div>"
       . "<div class='numero'><b>{$genero['obras_vendidas']}</b><span>obras vendidas</span></div>"
       . "<div class='numero'><b>{$genero['obras_catalogo']}</b><span>obras en catálogo (promedio $promObrasPorGenero)</span></div>"
       . "<div class='numero'><b>" . e($genero['ventas_por_obra'] ?? '—') . "</b><span>ventas por obra (catálogo $ventasPorObraGlobal)</span></div>"
       . "<div class='numero'><b>" . e($genero['puntaje_promedio'] ?? '—') . "</b><span>puntaje promedio (catálogo {$global['puntaje_promedio']})</span></div>"
       . "<div class='numero'><b>" . e($genero['precio_promedio'] ?? '—') . "</b><span>precio promedio (catálogo {$global['precio_promedio']})</span></div>"
       . "<div class='numero'><b>" . e($genero['calificacion_usuarios'] ?? '—') . "</b><span>calificación de usuarios (general {$global['calificacion_usuarios']})</span></div></div>";

    if ((int)$genero['obras_vendidas'] > 0) {
        echo "<section class='panel bloque-grafica'><h2>" . e($genero['genero']) . " por semana</h2>";
        grafica('gGeneroSemana', 'linea', [
            'etiquetas' => array_column($semanas, 'etiqueta'),
            'series' => [['nombre' => 'Tokens', 'datos' => array_column($semanas, 'tokens')],
                         ['nombre' => 'Obras vendidas', 'datos' => array_column($semanas, 'obras_vendidas')]],
            'tituloY' => 'Tokens y obras vendidas',
        ], 280);
        echo "</section><div class='dos-col graficas-2'><section class='panel bloque-grafica'><h2>Se combina con…</h2>";
        grafica('gCombina', 'barras-h', [
            'etiquetas' => array_column($combinados, 'combinado_con'),
            'series' => [['nombre' => 'Obras vendidas que también son de ese género', 'datos' => array_map('intval', array_column($combinados, 'obras_vendidas'))]],
            'tituloY' => 'Obras vendidas',
        ], 280);
        echo "</section><section class='panel bloque-grafica'><h2>Por nivel de precio</h2>";
        grafica('gGeneroNivel', 'dona', [
            'etiquetas' => array_map(fn($n) => "{$n['nivel']} ({$n['precio']} tokens)", $niveles),
            'series' => [['nombre' => 'Obras vendidas', 'datos' => array_map('intval', array_column($niveles, 'obras_vendidas'))]],
        ], 280);
        echo "</section></div>";
    }

    echo "<h2>Obras de " . e($genero['genero']) . " ordenadas por lo que generan</h2>
      <div class='tabla-caja alto-fijo'><table class='tabla tabla-interactiva' data-csv='obras_" . e(mb_strtolower($genero['genero'])) . "_$rangoCsv'><thead><tr><th data-sin-orden>Portada</th><th>Obra</th>
      <th>Precio</th><th>Nivel</th><th>Puntaje</th><th>Calif.</th><th>Veces vendida</th><th>Tokens</th><th data-sin-orden>&nbsp;</th><th>En catálogo desde</th></tr></thead><tbody>";
    $maxObra = $obras ? max(array_column($obras, 'tokens')) : 0;
    foreach ($obras as $o) {
        echo "<tr><td>" . html_portada($o['portada']) . "</td><td class='titulo'><a class='enlace' href='obra_ventas.php?id={$o['id_manga']}'>" . e($o['titulo']) . "</a><small>" . e($o['tipo']) . " · id {$o['id_manga']}</small></td>"
           . $num($o['precio']) . "<td>" . e($o['nivel'] ?? '—') . "</td>" . $num($o['puntaje']) . $num($o['calificacion']) . $num($o['veces_vendida'])
           . "<td class='num'><b>{$o['tokens']}</b></td><td class='celda-barra'>" . mini_barra((float)$o['tokens'], (float)$maxObra) . "</td>"
           . "<td class='nowrap'>" . e($o['en_catalogo_desde'] ?? '—') . "</td></tr>";
    }
    echo "</tbody></table></div>";
    echo "<h2>Comparado con los demás géneros</h2>";
}

// ---------------- Todos los géneros ----------------
if (!$genero) {
    $conVentas = array_values(array_filter($generos, fn($g) => $g['tokens'] > 0));
    if ($conVentas) {
        echo "<section class='panel bloque-grafica'><h2>Tokens por género</h2>";
        grafica('gGeneros', 'barras-h', [
            'etiquetas' => array_column($conVentas, 'genero'),
            'series' => [['nombre' => 'Tokens', 'datos' => array_map('intval', array_column($conVentas, 'tokens'))]],
            'tituloY' => 'Tokens generados (una obra cuenta en cada uno de sus géneros)',
        ], max(240, 26 * count($conVentas) + 60));
        echo "</section>";
    }
}
echo "<div class='tabla-caja'><table class='tabla tabla-interactiva' data-csv='ventas_por_genero_$rangoCsv'><thead><tr><th>Género</th><th title='Obras vendidas'>Vendidas</th><th>Tokens</th>
  <th data-sin-orden>&nbsp;</th><th title='Porcentaje de los tokens del periodo'>% del total</th><th title='Obras de ese género en el catálogo'>Catálogo</th>
  <th title='Obras del género que se vendieron al menos una vez'>Con venta</th><th title='Obras vendidas entre obras en catálogo'>Ventas/obra</th>
  <th title='Precio promedio de sus obras, en tokens'>Precio</th><th title='Puntaje promedio de sus obras'>Puntaje</th>
  <th title='Calificación promedio que le dieron los usuarios'>Calif.</th><th title='Personas distintas que compraron obras del género'>Compran</th></tr></thead><tbody>";
foreach ($generos as $g) {
    $url = e(url_con(['genero' => $g['id_genero']]));
    echo "<tr" . ((int)$g['id_genero'] === $idGenero ? " class='elegida'" : '') . "><td class='titulo'><a href='$url' title='Ver el desglose de " . e($g['genero']) . "'>" . e($g['genero']) . "</a></td>"
       . $num($g['obras_vendidas']) . "<td class='num'><b>{$g['tokens']}</b></td><td class='celda-barra'>" . mini_barra((float)$g['tokens'], (float)$maxTokens) . "</td>"
       . $num(number_format($g['pct_tokens'], 1) . ' %') . $num($g['obras_catalogo']) . $num($g['obras_con_venta']) . $num($g['ventas_por_obra'])
       . $num($g['precio_promedio']) . $num($g['puntaje_promedio']) . $num($g['calificacion_usuarios']) . $num($g['compradores']) . "</tr>";
}
echo "</tbody></table></div>
<p class='cuenta-filas'>Promedios para comparar: $promObrasPorGenero obras por género · $ventasPorObraGlobal ventas por obra en todo el catálogo ·
  precio {$global['precio_promedio']} tokens · puntaje {$global['puntaje_promedio']} · calificación de usuarios " . e($global['calificacion_usuarios'] ?? '—') . ".</p>";
scripts_graficas();
pie();
