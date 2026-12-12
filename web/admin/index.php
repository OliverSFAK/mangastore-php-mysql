<?php
// MangaStore — admin/index.php: inicio del panel del administrador.
require __DIR__ . '/_comun.php';

// (CC7) "Poner datos de demostración al día": CALL sp_demo_al_dia(@dias) recorre todas las fechas para que la última
// venta quede en hoy. El procedimiento abre y cierra su transacción; la bitácora se escribe en cuanto termina bien.
if (es_post_valido() && ($_POST['accion'] ?? '') === 'demo_al_dia') {
    try {
        ejecutar($conexion, "CALL sp_demo_al_dia(@dias)")->close();
        $r = fila($conexion, "SELECT @dias AS dias, (SELECT MAX(fecha_venta) FROM venta) AS ultima");
        $dias = (int)$r['dias'];
        if ($dias > 0) {
            bitacora('demo_al_dia', 'venta', null, "Puso los datos de demostración al día: recorrió $dias días todas las fechas; la última venta ahora es del " . substr($r['ultima'], 0, 16));
            aviso("Se recorrieron $dias días; la última venta ahora es del " . substr($r['ultima'], 0, 10) . ' a las ' . substr($r['ultima'], 11, 5) . '.');
        } else {
            aviso('Los datos ya estaban al día: la última venta es de hoy (' . substr($r['ultima'], 0, 16) . '). No se movió nada.');
        }
    } catch (Throwable $ex) {
        aviso('No se movió ninguna fecha (ROLLBACK): ' . $ex->getMessage(), false);
    }
    volver('index.php');
}

$r = $conexion->query("SELECT (SELECT COUNT(*) FROM manga) AS obras,
                              (SELECT COUNT(*) FROM manga WHERE activo = 1 AND volumenes > 0) AS en_tienda,
                              (SELECT COUNT(*) FROM manga WHERE volumenes = 0) AS sin_tomos,
                              (SELECT COUNT(*) FROM tomo) AS tomos, (SELECT COUNT(*) FROM pagina) AS paginas,
                              (SELECT COUNT(*) FROM autor) AS autores, (SELECT COUNT(*) FROM genero) AS generos,
                              (SELECT COUNT(*) FROM usuario) AS usuarios, (SELECT COUNT(*) FROM venta WHERE estado = 'completada') AS ventas,
                              (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE estado = 'completada') AS tokens_vendidos,
                              (SELECT COALESCE(SUM(monto_mxn), 0) FROM compra_token) AS pesos,
                              (SELECT COUNT(*) FROM codigo_token WHERE estado = 'Activo') AS codigos,
                              USER() AS conectado_como")->fetch_assoc();

encabezado('Inicio', 'inicio', [
    'Conexión con el usuario <code>' . e($r['conectado_como']) . '</code> (permisos SELECT, INSERT, UPDATE, DELETE y EXECUTE)',
    'Subconsultas <code>COUNT</code>/<code>SUM</code> sobre <code>manga</code>, <code>tomo</code>, <code>pagina</code>, <code>autor</code>, <code>genero</code>, <code>usuario</code>, <code>venta</code>, <code>compra_token</code> y <code>codigo_token</code>',
], 'Base <b>mangastore</b> · todo lo que se modifica aquí va por POST con token CSRF y en transacciones.');

$n = fn($v, $t, $acento = false) => "<div class='numero" . ($acento ? ' acento' : '') . "'><b>" . e($v) . "</b><span>$t</span></div>";
echo "<div class='numeros'>" . $n($r['obras'], 'obras en total', true) . $n($r['en_tienda'], 'visibles en la tienda') . $n($r['sin_tomos'], 'sin tomos (solo admin)')
   . $n($r['tomos'], 'tomos') . $n(number_format($r['paginas']), 'páginas') . $n($r['autores'], 'autores') . $n($r['generos'], 'géneros')
   . $n($r['usuarios'], 'usuarios') . $n($r['ventas'], 'ventas') . $n(number_format($r['tokens_vendidos']), 'tokens vendidos en obras')
   . $n('$' . number_format($r['pesos']), 'MXN en paquetes (simulado)') . $n($r['codigos'], 'códigos sin canjear') . "</div>";

// Últimos 30 días (hoy incluido) contra los 30 anteriores: ventas, tokens, ingreso y compradores
$hasta30 = date('Y-m-d', strtotime('+1 day'));            // límite exclusivo: mañana a las 00:00
$desde30 = date('Y-m-d', strtotime('-29 day'));
$antes30 = date('Y-m-d', strtotime('-59 day'));
$mes = fn(string $d, string $h) => fila($conexion,
    "SELECT (SELECT COUNT(*) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)                        AS ventas,
            (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)  AS tokens,
            (SELECT COALESCE(SUM(monto_mxn), 0) FROM compra_token WHERE fecha >= ? AND fecha < ?)          AS ingreso,
            (SELECT COUNT(DISTINCT id_usuario) FROM venta WHERE estado = 'completada' AND fecha_venta >= ? AND fecha_venta < ?)      AS compradores",
    'ssssssss', $d, $h, $d, $h, $d, $h, $d, $h);
$u30 = $mes($desde30, $hasta30);
$a30 = $mes($antes30, $desde30);
$flecha = function (float $ahora, float $antes): string {
    if ($antes == 0.0) return '';
    $pct = round(100 * ($ahora - $antes) / $antes);
    return $pct == 0 ? "<small class='comp igual'>= igual que los 30 días anteriores</small>"
                     : "<small class='comp " . ($pct > 0 ? 'sube' : 'baja') . "'>" . ($pct > 0 ? '▲' : '▼') . ' ' . abs($pct) . " % contra los 30 días anteriores</small>";
};
$t30 = fn($v, $t, $ahora, $antes) => "<a class='numero acento' href='reportes.php?desde=$desde30&amp;hasta=" . date('Y-m-d') . "&amp;agrupar=dia'><b>" . e($v) . "</b><span>$t</span>" . $flecha((float)$ahora, (float)$antes) . "</a>";
echo "<h2 class='con-boton'><span>Últimos 30 días</span> <a class='btn btn-principal btn-chico' href='reportes.php'>Ver reportes →</a></h2><div class='numeros indicadores'>"
   . $t30(number_format($u30['ventas']), 'ventas', $u30['ventas'], $a30['ventas'])
   . $t30(number_format($u30['tokens']), 'tokens gastados en obras', $u30['tokens'], $a30['tokens'])
   . $t30('$' . number_format($u30['ingreso'], 2), 'ingreso en pesos (simulado)', $u30['ingreso'], $a30['ingreso'])
   . $t30(number_format($u30['compradores']), 'compradores distintos', $u30['compradores'], $a30['compradores']) . "</div>";

$ultimaVenta = fila($conexion, "SELECT MAX(fecha_venta) AS f, DATEDIFF(CURDATE(), DATE(MAX(fecha_venta))) AS dias FROM venta");
echo "<form method='POST' class='panel filtros demo-al-dia' data-confirmar='¿Recorrer todas las fechas de los datos de demostración " . (int)$ultimaVenta['dias'] . " días hacia adelante? La última venta quedará en hoy.'>"
   . campo_csrf() . "<input type='hidden' name='accion' value='demo_al_dia'>
  <div style='flex:1'><b>Datos de demostración</b><div class='ayuda'>La última venta es del " . e(substr((string)$ultimaVenta['f'], 0, 16)) . " ("
   . ((int)$ultimaVenta['dias'] > 0 ? "hace {$ultimaVenta['dias']} días" : 'hoy') . "). El botón suma esos días a todas las fechas (ventas, tokens, registros, lecturas…) con <code>CALL sp_demo_al_dia</code>; nunca resta.</div></div>
  <button class='btn " . ((int)$ultimaVenta['dias'] > 0 ? 'btn-principal' : 'btn-borde') . "'>Poner datos de demostración al día</button></form>";

$sinTomos = filas($conexion, "SELECT id_manga, titulo, fecha_alta FROM manga WHERE volumenes = 0 ORDER BY fecha_alta DESC LIMIT 5");
if ($sinTomos) {
    echo "<div class='aviso error'><div><b>Obras sin tomos: no aparecen en la tienda hasta que tengan el primero.</b><div class='detalle'>";
    foreach ($sinTomos as $s) echo "<a class='enlace' href='tomos.php?id_manga={$s['id_manga']}'>" . e($s['titulo']) . " (id {$s['id_manga']})</a> · ";
    echo "</div></div></div>";
}

$accesos = [
    ['mangas.php', 'Catálogo', 'Buscar por título, autor y género; ordenar por título, autor, páginas, calificación, precio o ventas; editar, activar y eliminar.'],
    ['alta_manga.php', 'Alta de obra', 'Datos, portada como archivo o URL, autores y géneros con casillas.'],
    ['tomos.php', 'Tomos', 'Subir un tomo en ZIP o CBZ, registrar una carpeta del almacén o eliminar el último tomo.'],
    ['autores.php', 'Autores', 'Corregir nombres («Apellido, Nombre») y eliminar autores sin obras.'],
    ['generos.php', 'Géneros', 'Agregar, renombrar y eliminar géneros sin obras.'],
    ['usuarios.php', 'Usuarios y tokens', 'Ajustar saldos, bloquear o activar cuentas y abrir la ficha de cada usuario (compras, recibos, reembolsos).'],
    ['paquetes.php', 'Paquetes', 'Tokens, regalo y precio de cada paquete; activar o desactivar.'],
    ['codigos.php', 'Códigos', 'Generar códigos promocionales y eliminar los que nadie ha canjeado.'],
    ['movimientos.php', 'Movimientos', 'Historial de cada cambio de saldo y su origen.'],
    ['consultas.php', 'Consultas', 'Las 12 consultas del administrador con su SQL y su resultado.'],
    ['ventas.php', 'Ventas por día', 'Elegir un rango en el calendario, abrir un día, ver el detalle de cada compra y reembolsarla.'],
    ['reportes.php', 'Reportes', 'Ventas por semana, mes o rango de días, con gráficas, comparación e impresión.'],
    ['generos_ventas.php', 'Ventas por género', 'Qué género vende más y por qué: obras, precio, puntaje y combinaciones.'],
    ['autores_ventas.php', 'Ventas por autor', 'Lo mismo por autor, con la explicación en palabras.'],
    ['clientes.php', 'Clientes', 'Los que más compran, los nuevos por periodo y los inactivos con saldo.'],
    ['bitacora.php', 'Bitácora', 'Quién hizo qué en el panel y cuándo, con filtros por administrador, acción y fechas.'],
];
echo "<h2>Secciones</h2><div class='accesos'>";
foreach ($accesos as [$url, $titulo, $texto]) echo "<a class='acceso' href='$url'><b>" . e($titulo) . "</b><p>" . e($texto) . "</p></a>";
echo "</div>";
pie();
