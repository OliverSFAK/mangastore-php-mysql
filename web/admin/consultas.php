<?php
require __DIR__ . '/_comun.php';

// Mismas consultas que consultas_admin.sql. Se muestran el SQL y el resultado para explicarlas.
$consultas = [
 ['Ventas por día (SUM, GROUP BY)',
  "SELECT DATE(fecha_venta) AS dia, COUNT(*) AS ventas, SUM(total_tokens) AS tokens
     FROM venta WHERE estado = 'completada' GROUP BY DATE(fecha_venta) ORDER BY dia"],
 ['Top 10 obras más vendidas (COUNT, JOIN, LIMIT)',
  "SELECT m.titulo, COUNT(*) AS veces_vendida, SUM(d.precio_tokens) AS tokens
     FROM detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada'
     JOIN manga m ON m.id_manga = d.id_manga
    GROUP BY m.id_manga, m.titulo ORDER BY veces_vendida DESC, tokens DESC LIMIT 10"],
 ['Obras que nunca se han vendido (LEFT JOIN ... IS NULL)',
  "SELECT m.id_manga, m.titulo, m.precio_base_tokens
     FROM manga m LEFT JOIN (detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada')
          ON d.id_manga = m.id_manga
    WHERE d.id_detalle IS NULL ORDER BY m.titulo"],
 ['Tokens vendidos y calificación promedio por género (JOIN con tabla asociativa, AVG en subconsulta)',
  // La calificación va en una subconsulta: con dos LEFT JOIN (ventas y calificaciones) cada venta se repetía
  // por cada calificación de la obra y SUM(tokens) salía inflado (corregido en CC5).
  "SELECT g.nombre AS genero, COUNT(d.id_detalle) AS obras_vendidas,
          COALESCE(SUM(d.precio_tokens), 0) AS tokens,
          (SELECT ROUND(AVG(c.valor), 2) FROM calificacion c JOIN manga_genero x ON x.id_manga = c.id_manga
            WHERE x.id_genero = g.id_genero) AS calificacion_promedio
     FROM genero g JOIN manga_genero mg ON mg.id_genero = g.id_genero
     LEFT JOIN (detalle_venta d JOIN venta v ON v.id_venta = d.id_venta AND v.estado = 'completada')
          ON d.id_manga = mg.id_manga
    GROUP BY g.id_genero, g.nombre ORDER BY tokens DESC"],
 ['Usuarios que más gastan (GROUP BY + HAVING)',
  "SELECT u.nombre, u.email, COUNT(v.id_venta) AS compras, SUM(v.total_tokens) AS tokens_gastados
     FROM usuario u JOIN venta v ON v.id_usuario = u.id_usuario AND v.estado = 'completada'
    GROUP BY u.id_usuario, u.nombre, u.email
   HAVING SUM(v.total_tokens) > 10 ORDER BY tokens_gastados DESC"],
 ['Obras con precio arriba del promedio (subconsulta)',
  "SELECT titulo, precio_base_tokens FROM manga
    WHERE precio_base_tokens > (SELECT AVG(precio_base_tokens) FROM manga)
    ORDER BY precio_base_tokens DESC, titulo"],
 ['Paquetes de tokens vendidos e ingreso simulado',
  "SELECT p.nombre AS paquete, COUNT(c.id_compra) AS compras, COALESCE(SUM(c.tokens), 0) AS tokens_vendidos,
          COALESCE(SUM(c.monto_mxn), 0) AS ingreso_simulado_mxn
     FROM paquete_token p LEFT JOIN compra_token c ON c.id_paquete = p.id_paquete
    GROUP BY p.id_paquete, p.nombre ORDER BY p.tokens"],
 ['Códigos activos contra canjeados por valor',
  "SELECT valor_tokens, estado, COUNT(*) AS codigos FROM codigo_token
    GROUP BY valor_tokens, estado ORDER BY valor_tokens, estado"],
 ['Autores con más de una obra (HAVING)',
  "SELECT a.nombre AS autor, COUNT(*) AS obras, GROUP_CONCAT(m.titulo ORDER BY m.titulo SEPARATOR '; ') AS titulos
     FROM autor a JOIN manga_autor ma ON ma.id_autor = a.id_autor JOIN manga m ON m.id_manga = ma.id_manga
    GROUP BY a.id_autor, a.nombre HAVING COUNT(*) > 1 ORDER BY obras DESC"],
 ['Clasificación por puntaje (CASE)',
  "SELECT CASE WHEN puntaje >= 8.5 THEN 'Excelente' WHEN puntaje >= 7.5 THEN 'Muy bueno'
               WHEN puntaje >= 6.5 THEN 'Bueno' ELSE 'Regular o sin puntaje' END AS clasificacion,
          COUNT(*) AS obras
     FROM manga GROUP BY clasificacion ORDER BY MIN(puntaje) DESC"],
 ['Obras con datos faltantes (COALESCE)',
  "SELECT id_manga, titulo, COALESCE(tipo, 'Sin tipo') AS tipo, COALESCE(estado, 'Sin estado') AS estado,
          COALESCE((SELECT GROUP_CONCAT(g.nombre SEPARATOR ', ') FROM manga_genero mg
                     JOIN genero g ON g.id_genero = mg.id_genero WHERE mg.id_manga = manga.id_manga), 'Sin género') AS generos
     FROM manga
    WHERE tipo IS NULL OR estado IS NULL OR NOT EXISTS (SELECT 1 FROM manga_genero mg WHERE mg.id_manga = manga.id_manga)"],
 ['Ajustes de tokens hechos por administradores (usuario unida consigo misma)',
  "SELECT mv.fecha, adm.nombre AS administrador, u.nombre AS usuario, mv.cantidad, mv.saldo_resultante, mv.motivo
     FROM movimiento_token mv JOIN usuario u ON u.id_usuario = mv.id_usuario
     JOIN usuario adm ON adm.id_usuario = mv.id_admin
    WHERE mv.tipo = 'ajuste_admin' ORDER BY mv.fecha DESC"],
];

encabezado('Consultas del administrador', 'consultas', [
    'Las 12 consultas de <code>bd_v2/consultas_admin.sql</code>: JOIN, LEFT JOIN … IS NULL, GROUP BY, HAVING, subconsultas, CASE, COALESCE y una tabla unida consigo misma',
    'Cada consulta muestra su SQL (plegable) y su resultado',
    'Desde CC7 las consultas 1 a 5 cuentan solo ventas con <code>estado = &#39;completada&#39;</code> (una venta reembolsada no cuenta)',
    'Todas las tablas tienen <b>buscador</b> y <b>orden</b> al dar clic en el encabezado (<code>assets/js/tabla.js</code>)',
], 'La consulta 1 se amplía en <a href="ventas.php">Ventas por día</a> y la 4 en <a href="generos_ventas.php">Ventas por género</a>; los periodos (semana, mes, rango) están en <a href="reportes.php">Reportes</a>.');
// Consultas que tienen una página con más detalle: número => [texto del botón, página]
$ampliadas = [1 => ['Ver detalle por día →', 'ventas.php'], 4 => ['Ver desglose →', 'generos_ventas.php?rango=todo']];
echo "<div class='panel'><ol style='margin:0;columns:2'>";
foreach ($consultas as $i => [$titulo]) echo "<li><a class='enlace' href='#c" . ($i + 1) . "'>" . e($titulo) . "</a></li>";
echo "</ol></div>";
foreach ($consultas as $i => [$titulo, $sql]) {
    $boton = isset($ampliadas[$i + 1]) ? " <a class='btn btn-principal btn-chico' href='" . e($ampliadas[$i + 1][1]) . "'>" . e($ampliadas[$i + 1][0]) . "</a>" : '';
    echo "<h2 id='c" . ($i + 1) . "' class='con-boton'><span>" . ($i + 1) . ". " . e($titulo) . "</span>$boton</h2><details class='usa'><summary>Ver SQL</summary><pre class='sql' style='margin:0 12px 12px'>" . e($sql) . "</pre></details>";
    $res = $conexion->query($sql);
    if ($res) tabla_resultado($res); else echo "<div class='aviso error'><b>Error: " . e($conexion->error) . "</b></div>";
}
pie();
