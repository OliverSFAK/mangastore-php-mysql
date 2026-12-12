<?php
// MangaStore — admin/usuario.php?id=: ficha de un usuario para el administrador.
// Encabezado con sus datos y totales; secciones: compras (Detalles, recibo y reembolso), biblioteca (portada,
// fecha, calificación y progreso), movimientos de tokens con el saldo resultante, paquetes y canjes,
// favoritos y carrito, y lo que el panel ha hecho con su cuenta (bitácora).
// Acciones (POST + CSRF, quedan en la bitácora): ajustar tokens, bloquear/activar, cambiar rol y reembolsar.
require __DIR__ . '/_acciones_usuario.php';

$id = (int)($_GET['id'] ?? 0);
$u = $id > 0 ? fila($conexion, "SELECT u.id_usuario, u.nombre, u.email, u.saldo_tokens, u.activo, u.fecha_registro, r.nombre_rol AS rol
                                  FROM usuario u JOIN rol r ON r.id_rol = u.id_rol WHERE u.id_usuario = ?", 'i', $id) : null;
if (!$u) { aviso("No existe el usuario con id $id.", false); volver('usuarios.php'); }

if (es_post_valido()) {
    $_POST['id_usuario'] = $id;                       // las acciones de esta página son siempre sobre este usuario
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'reembolsar') {                   // la venta debe ser de este usuario
        $v = fila($conexion, "SELECT id_usuario FROM venta WHERE id_venta = ?", 'i', (int)($_POST['id_venta'] ?? 0));
        if (!$v || (int)$v['id_usuario'] !== $id) { aviso('Esa venta no es de este usuario.', false); volver("usuario.php?id=$id"); }
    }
    try { accion_usuario($conexion, $accion); }
    catch (Throwable $ex) { aviso('No se hizo ningún cambio (ROLLBACK): ' . $ex->getMessage(), false); }
    volver("usuario.php?id=$id" . ($accion === 'reembolsar' ? '#compras' : ''));
}

// ---------------- Totales ----------------
$t = fila($conexion,
    "SELECT (SELECT COALESCE(SUM(tokens), 0) FROM compra_token WHERE id_usuario = ?)                                AS tokens_comprados,
            (SELECT COALESCE(SUM(monto_mxn), 0) FROM compra_token WHERE id_usuario = ?)                             AS pesos,
            (SELECT COALESCE(SUM(valor_tokens), 0) FROM codigo_token WHERE id_usuario_canjea = ?)                   AS tokens_codigos,
            (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE id_usuario = ? AND estado = 'completada')       AS tokens_gastados,
            (SELECT COUNT(*) FROM venta WHERE id_usuario = ? AND estado = 'completada')                             AS ventas,
            (SELECT COUNT(*) FROM venta WHERE id_usuario = ? AND estado = 'reembolsada')                            AS reembolsos,
            (SELECT COALESCE(SUM(total_tokens), 0) FROM venta WHERE id_usuario = ? AND estado = 'reembolsada')      AS tokens_reembolsados,
            (SELECT COUNT(*) FROM biblioteca_usuario WHERE id_usuario = ?)                                           AS obras,
            (SELECT COALESCE(SUM(cantidad), 0) FROM movimiento_token WHERE id_usuario = ? AND tipo = 'ajuste_admin') AS ajustes,
            (SELECT MAX(fecha_venta) FROM venta WHERE id_usuario = ? AND estado = 'completada')                     AS ultima_compra",
    str_repeat('i', 10), ...array_fill(0, 10, $id));

// ---------------- Secciones ----------------
$compras = filas($conexion,
    "SELECT v.id_venta, v.fecha_venta, v.total_tokens, v.estado, v.fecha_reembolso, v.motivo_reembolso,
            COUNT(d.id_detalle) AS obras, GROUP_CONCAT(m.titulo ORDER BY m.titulo SEPARATOR ', ') AS titulos
       FROM venta v JOIN detalle_venta d ON d.id_venta = v.id_venta JOIN manga m ON m.id_manga = d.id_manga
      WHERE v.id_usuario = ? GROUP BY v.id_venta ORDER BY v.fecha_venta DESC", 'i', $id);
$biblioteca = filas($conexion,
    "SELECT b.id_manga, m.titulo, COALESCE(m.portada_local, m.url_imagen) AS portada, b.fecha_adquisicion, b.id_venta,
            c.valor AS calificacion, p.numero_tomo, p.numero_pagina, p.fecha AS fecha_lectura,
            (SELECT COALESCE(SUM(t.total_paginas), 0) FROM tomo t WHERE t.id_manga = b.id_manga) AS total_paginas,
            (SELECT COALESCE(SUM(t.total_paginas), 0) FROM tomo t WHERE t.id_manga = b.id_manga AND t.numero_tomo < p.numero_tomo)
              + p.numero_pagina AS leidas
       FROM biblioteca_usuario b
       JOIN manga m                ON m.id_manga = b.id_manga
       LEFT JOIN calificacion c    ON c.id_usuario = b.id_usuario AND c.id_manga = b.id_manga
       LEFT JOIN progreso_lectura p ON p.id_usuario = b.id_usuario AND p.id_manga = b.id_manga
      WHERE b.id_usuario = ? ORDER BY b.fecha_adquisicion DESC, m.titulo", 'i', $id);
$movs = filas($conexion,
    "SELECT mv.id_movimiento, mv.fecha, mv.tipo, mv.cantidad, mv.saldo_resultante, mv.motivo, mv.id_venta, mv.id_compra_token,
            mv.id_admin, a.nombre AS admin, ct.referencia, cod.codigo
       FROM movimiento_token mv
       LEFT JOIN usuario a         ON a.id_usuario = mv.id_admin
       LEFT JOIN compra_token ct   ON ct.id_compra = mv.id_compra_token
       LEFT JOIN codigo_token cod  ON cod.id_codigo = mv.id_codigo
      WHERE mv.id_usuario = ? ORDER BY mv.id_movimiento DESC", 'i', $id);
$paquetes = filas($conexion,
    "SELECT c.id_compra, c.referencia, c.fecha, c.tokens, c.monto_mxn, p.nombre
       FROM compra_token c JOIN paquete_token p ON p.id_paquete = c.id_paquete
      WHERE c.id_usuario = ? ORDER BY c.fecha DESC", 'i', $id);
$canjes = filas($conexion, "SELECT codigo, valor_tokens, fecha_canje FROM codigo_token WHERE id_usuario_canjea = ? ORDER BY fecha_canje DESC", 'i', $id);
$favoritos = filas($conexion, "SELECT f.id_manga, m.titulo, f.fecha, m.precio_base_tokens FROM favorito f JOIN manga m ON m.id_manga = f.id_manga
                                WHERE f.id_usuario = ? ORDER BY f.fecha DESC", 'i', $id);
$carrito = filas($conexion, "SELECT c.id_manga, m.titulo, c.fecha_agregado, m.precio_base_tokens FROM carrito c JOIN manga m ON m.id_manga = c.id_manga
                              WHERE c.id_usuario = ? ORDER BY c.fecha_agregado DESC", 'i', $id);
$bitacora = filas($conexion,
    "SELECT b.fecha, b.accion, b.detalle, b.id_admin, a.nombre AS admin
       FROM bitacora_admin b JOIN usuario a ON a.id_usuario = b.id_admin
      WHERE (b.tabla_afectada = 'usuario' AND b.id_registro = ?)
         OR (b.tabla_afectada = 'venta' AND EXISTS (SELECT 1 FROM venta v WHERE v.id_usuario = ? AND v.id_venta = CAST(b.id_registro AS UNSIGNED)))
      ORDER BY b.id_bitacora DESC LIMIT 50", 'si', (string)$id, $id);
$esAdmin = $u['rol'] === ROL_ADMIN;
$hechasPorEl = $esAdmin ? (int)fila($conexion, "SELECT COUNT(*) AS n FROM bitacora_admin WHERE id_admin = ?", 'i', $id)['n'] : 0;

encabezado('Ficha de usuario', 'usuarios', [
    'Encabezado: <code>usuario</code> ⨝ <code>rol</code> y subconsultas <code>SUM</code>/<code>COUNT</code> sobre <code>compra_token</code>, <code>codigo_token</code>, <code>venta</code> (solo <code>estado = \'completada\'</code> en lo gastado), <code>biblioteca_usuario</code> y <code>movimiento_token</code>',
    'Compras: <code>venta</code> ⨝ <code>detalle_venta</code> ⨝ <code>manga</code> con <code>GROUP_CONCAT</code>; Detalles = <code>admin/api_venta.php</code>; Reembolsar = <code>CALL sp_reembolsar_venta</code>',
    'Biblioteca: <code>biblioteca_usuario</code> ⨝ <code>manga</code> ⟕ <code>calificacion</code> ⟕ <code>progreso_lectura</code>; el avance suma las páginas de los tomos anteriores (subconsulta sobre <code>tomo</code>)',
    'Movimientos con su saldo resultante (<code>movimiento_token</code> ⟕ <code>compra_token</code>, <code>codigo_token</code> y <code>usuario</code> del admin)',
    'Acciones: <code>sp_ajustar_saldo</code>, <code>UPDATE usuario</code> (activo, rol); todo queda en <code>bitacora_admin</code>',
], "<a href='usuarios.php'>← Usuarios y tokens</a>");

$n = fn($v, $txt, $acento = false) => "<div class='numero" . ($acento ? ' acento' : '') . "'><b>" . e($v) . "</b><span>$txt</span></div>";
$yo = $id === ADMIN_ID;
echo "<section class='panel ficha-cabeza'><div class='avatar-grande'>" . e(mb_strtoupper(mb_substr($u['nombre'], 0, 1))) . "</div>
  <div><h2>" . e($u['nombre']) . " <small class='ayuda'>id $id</small></h2><div class='meta'><span>" . e($u['email']) . "</span>
    <span>" . ($esAdmin ? "<span class='pastilla roja'>Administrador</span>" : "<span class='pastilla'>Cliente</span>") . "</span>
    <span>" . ($u['activo'] ? "<span class='pastilla verde'>Activa</span>" : "<span class='pastilla roja'>Bloqueada</span>") . "</span>
    <span>Registrada el " . e(substr($u['fecha_registro'], 0, 10)) . "</span>
    <span>Última compra: " . e($t['ultima_compra'] ? substr($t['ultima_compra'], 0, 10) : 'ninguna') . "</span>"
  . ($esAdmin ? "<span><a class='enlace' href='bitacora.php?admin=$id'>$hechasPorEl acciones en la bitácora</a></span>" : '') . "</div></div>
  <div class='ficha-acciones'>";
if (!$yo) {
    echo "<form method='POST' data-confirmar='¿" . ($u['activo'] ? 'Bloquear' : 'Activar') . " la cuenta de " . e($u['nombre']) . "?'>" . campo_csrf()
       . "<input type='hidden' name='accion' value='activo'><button class='btn btn-chico " . ($u['activo'] ? 'btn-peligro' : 'btn-verde') . "'>"
       . ($u['activo'] ? 'Bloquear cuenta' : 'Activar cuenta') . "</button></form>
      <form method='POST' data-confirmar='¿" . ($esAdmin ? 'Quitarle el rol de administrador a ' : 'Hacer administrador a ') . e($u['nombre']) . "?'>" . campo_csrf()
       . "<input type='hidden' name='accion' value='rol'><button class='btn btn-chico btn-borde'>" . ($esAdmin ? 'Hacer cliente' : 'Hacer admin') . "</button></form>";
} else echo "<span class='ayuda'>Es tu cuenta: no puedes bloquearla ni cambiar su rol.</span>";
echo "</div></section>";

echo "<div class='numeros'>" . $n($u['saldo_tokens'], 'saldo actual en tokens', true)
   . $n(number_format($t['tokens_comprados']), 'tokens comprados ($' . number_format($t['pesos'], 2) . ' MXN simulado)')
   . $n($t['tokens_codigos'], 'tokens por códigos') . $n(sprintf('%+d', $t['ajustes']), 'tokens por ajustes del admin')
   . $n($t['tokens_gastados'], 'tokens gastados en obras') . $n($t['obras'], 'obras en su biblioteca')
   . $n($t['ventas'], 'compras completadas') . $n($t['reembolsos'] . ' · ' . $t['tokens_reembolsados'] . ' tk', 'reembolsos') . "</div>";

echo "<form method='POST' class='panel filtros'>" . campo_csrf() . "<input type='hidden' name='accion' value='ajustar'>
<label class='campo-f'><span>Ajustar tokens (+ suma, − resta)</span><input type='number' name='cantidad' value='5' style='width:110px'></label>
<label class='campo-f' style='flex:1'><span>Motivo</span><input type='text' name='motivo' maxlength='255' required placeholder='p. ej. Bonificación por error en una compra'></label>
<button class='btn btn-principal'>Ajustar saldo</button></form>";

echo "<nav class='ficha-indice'><a href='#compras'>Compras (" . count($compras) . ")</a><a href='#biblioteca'>Biblioteca (" . count($biblioteca) . ")</a>
  <a href='#movimientos'>Movimientos (" . count($movs) . ")</a><a href='#paquetes'>Paquetes y canjes (" . (count($paquetes) + count($canjes)) . ")</a>
  <a href='#favoritos'>Favoritos y carrito (" . (count($favoritos) + count($carrito)) . ")</a><a href='#bitacora'>Bitácora (" . count($bitacora) . ")</a></nav>";

// ---------------- Compras ----------------
echo "<h2 id='compras'>Compras</h2>";
if (!$compras) echo "<p class='cuenta-filas'>No ha comprado obras.</p>";
else {
    echo "<div class='tabla-caja'><table class='tabla tabla-interactiva' data-detalle-ventas data-csv='compras_usuario_$id' data-csrf='" . e(csrf_token()) . "'
      data-accion='usuario.php?id=$id'><thead><tr><th>Venta</th><th>Fecha</th><th>Obras</th><th>Títulos</th><th>Tokens</th><th>Estado</th><th data-sin-orden>Acciones</th></tr></thead><tbody>";
    foreach ($compras as $c) {
        $re = $c['estado'] === 'reembolsada';
        echo "<tr" . ($re ? " class='reembolsada'" : '') . "><td class='num'>#{$c['id_venta']}</td><td class='nowrap'>" . e(substr($c['fecha_venta'], 0, 16)) . "</td>
          <td class='num'>{$c['obras']}</td><td class='lista ancha tachar'>" . e($c['titulos']) . "</td><td class='num tachar'><b>{$c['total_tokens']}</b></td>
          <td>" . ($re ? sello_reembolso($c['fecha_reembolso'], $c['motivo_reembolso']) . "<small class='ayuda' style='display:block'>" . e($c['motivo_reembolso']) . "</small>" : "<span class='pastilla verde'>Completada</span>") . "</td>
          <td><div class='acciones-fila'><button type='button' class='btn btn-borde btn-chico' data-venta='{$c['id_venta']}' aria-expanded='false'>Detalles</button>
            <a class='btn btn-borde btn-chico' href='../recibo.php?venta={$c['id_venta']}'>Recibo</a></div></td></tr>";
    }
    echo "</tbody></table></div><p class='ayuda'>«Detalles» abre la compra debajo de su fila, con el botón <b>Reembolsar</b> (motivo obligatorio).</p>";
}

// ---------------- Biblioteca ----------------
echo "<h2 id='biblioteca'>Biblioteca</h2>";
if (!$biblioteca) echo "<p class='cuenta-filas'>Su biblioteca está vacía.</p>";
else {
    echo "<div class='biblio-ficha'>";
    foreach ($biblioteca as $b) {
        $pct = $b['leidas'] !== null && $b['total_paginas'] > 0 ? min(100, round(100 * $b['leidas'] / $b['total_paginas'])) : 0;
        $estrellas = $b['calificacion'] === null ? "<small>Sin calificar</small>"
                   : "<span class='estrellas' title='{$b['calificacion']} de 5'>" . str_repeat('★', (int)$b['calificacion']) . str_repeat('☆', 5 - (int)$b['calificacion']) . "</span>";
        echo "<div class='obra-mini'>" . html_portada($b['portada'], 'portada-mini') . "<div><b><a class='enlace' href='obra_ventas.php?id={$b['id_manga']}'>" . e($b['titulo']) . "</a></b>
          <small>Desde el " . e(substr($b['fecha_adquisicion'], 0, 10)) . " · venta #{$b['id_venta']}</small>$estrellas
          <small>" . ($b['numero_tomo'] === null ? 'Sin empezar' : "Tomo {$b['numero_tomo']}, pág. {$b['numero_pagina']} · $pct %") . "</small>
          <div class='progreso-barra' title='$pct % leído'><i style='width:$pct%'></i></div></div></div>";
    }
    echo "</div>";
}

// ---------------- Movimientos ----------------
const TIPO_MOV_FICHA = ['compra_paquete' => 'Compra de paquete', 'canje_codigo' => 'Canje de código', 'compra_manga' => 'Compra de obras',
                        'ajuste_admin' => 'Ajuste del admin', 'reembolso' => 'Reembolso'];
echo "<h2 id='movimientos'>Movimientos de tokens</h2>";
if (!$movs) echo "<p class='cuenta-filas'>Sin movimientos.</p>";
else {
    echo "<div class='tabla-caja alto-fijo'><table class='tabla tabla-interactiva' data-csv='movimientos_usuario_$id'><thead><tr><th>#</th><th>Fecha</th><th>Tipo</th><th>Cantidad</th>
      <th>Saldo después</th><th>Origen</th><th>Motivo</th></tr></thead><tbody>";
    foreach ($movs as $m) {
        $origen = match ($m['tipo']) {
            'compra_paquete' => "Paquete <a class='enlace' href='../recibo.php?paquete={$m['id_compra_token']}'>" . e($m['referencia']) . "</a>",
            'canje_codigo'   => 'Código ' . e($m['codigo']),
            'compra_manga'   => "Venta <a class='enlace' href='../recibo.php?venta={$m['id_venta']}'>#{$m['id_venta']}</a>",
            'ajuste_admin'   => 'Ajustó ' . liga_usuario($m['id_admin'], (string)$m['admin']),
            'reembolso'      => "Reembolso de la venta <a class='enlace' href='../recibo.php?venta={$m['id_venta']}'>#{$m['id_venta']}</a> · " . liga_usuario($m['id_admin'], (string)$m['admin']),
            default          => e($m['tipo']),
        };
        echo "<tr><td class='num'>{$m['id_movimiento']}</td><td class='nowrap'>" . e(substr($m['fecha'], 0, 16)) . "</td><td>" . e(TIPO_MOV_FICHA[$m['tipo']] ?? $m['tipo']) . "</td>
          <td class='num " . ($m['cantidad'] > 0 ? 'estado-si' : 'estado-no') . "'>" . sprintf('%+d', $m['cantidad']) . "</td><td class='num'><b>{$m['saldo_resultante']}</b></td>
          <td>$origen</td><td class='lista'>" . e($m['motivo'] ?? '—') . "</td></tr>";
    }
    echo "</tbody></table></div>";
}

// ---------------- Paquetes y canjes ----------------
echo "<h2 id='paquetes'>Paquetes y canjes</h2><div class='dos-col'><div>";
if (!$paquetes) echo "<p class='cuenta-filas'>No ha comprado paquetes.</p>";
else {
    echo "<div class='tabla-caja'><table class='tabla'><thead><tr><th>Referencia</th><th>Fecha</th><th>Paquete</th><th>Tokens</th><th>MXN</th></tr></thead><tbody>";
    foreach ($paquetes as $p) echo "<tr><td class='nowrap'><a class='enlace' href='../recibo.php?paquete={$p['id_compra']}' title='Ver recibo'>" . e($p['referencia']) . "</a></td>
        <td class='nowrap'>" . e(substr($p['fecha'], 0, 16)) . "</td><td>" . e($p['nombre']) . "</td><td class='num'>+{$p['tokens']}</td><td class='num'>\$" . number_format($p['monto_mxn'], 2) . "</td></tr>";
    echo "</tbody></table></div>";
}
echo "</div><div>";
if (!$canjes) echo "<p class='cuenta-filas'>No ha canjeado códigos.</p>";
else {
    echo "<div class='tabla-caja'><table class='tabla'><thead><tr><th>Código</th><th>Tokens</th><th>Canjeado</th></tr></thead><tbody>";
    foreach ($canjes as $c) echo "<tr><td><code>" . e($c['codigo']) . "</code></td><td class='num'>+{$c['valor_tokens']}</td><td class='nowrap'>" . e(substr($c['fecha_canje'], 0, 16)) . "</td></tr>";
    echo "</tbody></table></div>";
}
echo "</div></div>";

// ---------------- Favoritos y carrito ----------------
echo "<h2 id='favoritos'>Favoritos y carrito</h2><div class='dos-col'>";
foreach ([['Favoritos', $favoritos, 'fecha'], ['Carrito', $carrito, 'fecha_agregado']] as [$titulo, $lista, $col]) {
    echo "<div><h3>$titulo (" . count($lista) . ")</h3>";
    if (!$lista) echo "<p class='cuenta-filas'>Vacío.</p>";
    else {
        echo "<div class='tabla-caja'><table class='tabla'><thead><tr><th>Obra</th><th>Precio</th><th>Desde</th></tr></thead><tbody>";
        foreach ($lista as $f) echo "<tr><td><a class='enlace' href='obra_ventas.php?id={$f['id_manga']}'>" . e($f['titulo']) . "</a></td><td class='num'>{$f['precio_base_tokens']}</td>
            <td class='nowrap'>" . e(substr($f[$col], 0, 10)) . "</td></tr>";
        echo "</tbody></table></div>";
    }
    echo "</div>";
}
echo "</div>";

// ---------------- Bitácora ----------------
echo "<h2 id='bitacora'>Lo que el panel ha hecho con esta cuenta</h2>";
if (!$bitacora) echo "<p class='cuenta-filas'>Ningún administrador ha modificado esta cuenta ni sus compras.</p>";
else {
    echo "<div class='tabla-caja'><table class='tabla'><thead><tr><th>Fecha</th><th>Admin</th><th>Acción</th><th>Detalle</th></tr></thead><tbody>";
    foreach ($bitacora as $b) echo "<tr><td class='nowrap'>" . e(substr($b['fecha'], 0, 16)) . "</td><td>" . liga_usuario($b['id_admin'], $b['admin']) . "</td>
        <td><span class='bitacora-accion'>" . e($b['accion']) . "</span></td><td class='detalle-bitacora'>" . e($b['detalle']) . "</td></tr>";
    echo "</tbody></table></div>";
}
echo "<script src='../assets/js/ventas.js'></script>\n";
pie();
