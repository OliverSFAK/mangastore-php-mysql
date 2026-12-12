<?php
// MangaStore — admin/movimientos.php: historial de movimientos de tokens (solo lectura).
require __DIR__ . '/_comun.php';

const TIPOS_MOV = ['compra_paquete' => 'Compra de paquete', 'canje_codigo' => 'Canje de código',
                   'compra_manga' => 'Compra de obras', 'ajuste_admin' => 'Ajuste del admin', 'reembolso' => 'Reembolso'];
$fUsuario = (int)($_GET['usuario'] ?? 0);
$fTipo = array_key_exists($_GET['tipo'] ?? '', TIPOS_MOV) ? $_GET['tipo'] : '';
$donde = "WHERE (? = 0 OR m.id_usuario = ?) AND (? = '' OR m.tipo = ?)";
const POR_PAGINA = 30;
$total = (int)fila($conexion, "SELECT COUNT(*) AS n FROM movimiento_token m $donde", 'iiss', $fUsuario, $fUsuario, $fTipo, $fTipo)['n'];
$pagina = min(pagina_actual(), max(1, (int)ceil($total / POR_PAGINA)));
$movs = filas($conexion, "SELECT m.id_movimiento, m.fecha, m.id_usuario, u.nombre AS usuario, m.tipo, m.id_admin, m.cantidad, m.saldo_resultante,
                                 m.id_compra_token, c.codigo, m.id_venta, a.nombre AS admin, m.motivo
                            FROM movimiento_token m JOIN usuario u ON u.id_usuario = m.id_usuario
                            LEFT JOIN codigo_token c ON c.id_codigo = m.id_codigo
                            LEFT JOIN usuario a ON a.id_usuario = m.id_admin
                           $donde ORDER BY m.id_movimiento DESC LIMIT ? OFFSET ?",
              'iissii', $fUsuario, $fUsuario, $fTipo, $fTipo, POR_PAGINA, ($pagina - 1) * POR_PAGINA);
$resumen = filas($conexion, "SELECT tipo, COUNT(*) AS n, SUM(cantidad) AS tokens FROM movimiento_token GROUP BY tipo");

encabezado('Movimientos de tokens', 'movimientos', [
    'Tabla <code>movimiento_token</code>: una fila por cada cambio de saldo, con su origen (compra, código, venta o ajuste)',
    '<code>JOIN</code> a <code>usuario</code> (dueño) y <code>LEFT JOIN</code> a <code>codigo_token</code> y a <code>usuario</code> otra vez (el admin que ajustó)',
    'El saldo de cada usuario es la suma de sus movimientos (lo comprueba <code>validar.sql</code>)',
    'Tipo <code>reembolso</code> (CC7): devuelve los tokens de una venta reembolsada; apunta a la venta y guarda el admin y el motivo',
]);
echo "<div class='numeros'>";
foreach ($resumen as $r) echo "<div class='numero'><b>" . sprintf('%+d', $r['tokens']) . "</b><span>" . e(TIPOS_MOV[$r['tipo']]) . " · {$r['n']} movimientos</span></div>";
echo "</div>";
$usuarios = $conexion->query("SELECT id_usuario, nombre FROM usuario ORDER BY nombre");
echo "<form method='GET' class='panel filtros'><label class='campo-f'><span>Usuario</span><select name='usuario'><option value=''>Todos</option>";
while ($u = $usuarios->fetch_assoc()) echo "<option value='{$u['id_usuario']}'" . ($fUsuario == $u['id_usuario'] ? ' selected' : '') . ">" . e($u['nombre']) . "</option>";
echo "</select></label><label class='campo-f'><span>Tipo</span><select name='tipo'><option value=''>Todos</option>";
foreach (TIPOS_MOV as $k => $t) echo "<option value='$k'" . ($fTipo === $k ? ' selected' : '') . ">$t</option>";
echo "</select></label><button class='btn btn-principal'>Filtrar</button><a class='btn btn-borde' href='movimientos.php'>Limpiar</a>
<span class='cuenta-filas'><b>$total movimientos</b></span></form>";
echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>#</th><th>Fecha</th><th>Usuario</th><th>Tipo</th><th>Cantidad</th><th>Saldo después</th><th>Origen</th><th>Motivo</th></tr></thead><tbody>";
foreach ($movs as $m) {
    $origen = match ($m['tipo']) {
        'compra_paquete' => "Compra de paquete #{$m['id_compra_token']}",
        'canje_codigo'   => 'Código ' . e($m['codigo']),
        'compra_manga'   => "Venta #{$m['id_venta']} · <a class='enlace' href='../recibo.php?venta={$m['id_venta']}'>recibo</a>",
        'ajuste_admin'   => 'Ajustó: ' . liga_usuario($m['id_admin'], (string)$m['admin']),
        'reembolso'      => "Reembolso de la venta #{$m['id_venta']} · lo hizo " . liga_usuario($m['id_admin'], (string)$m['admin']),
    };
    $cls = $m['cantidad'] > 0 ? 'estado-si' : 'estado-no';
    echo "<tr><td class='num'>{$m['id_movimiento']}</td><td class='nowrap'>" . e($m['fecha']) . "</td><td>" . liga_usuario($m['id_usuario'], $m['usuario']) . "</td>
      <td>" . e(TIPOS_MOV[$m['tipo']]) . "</td><td class='num $cls'>" . sprintf('%+d', $m['cantidad']) . "</td><td class='num'>{$m['saldo_resultante']}</td>
      <td>$origen</td><td class='lista'>" . e($m['motivo'] ?? '—') . "</td></tr>";
}
if (!$movs) echo "<tr><td colspan='8'>Sin movimientos con esos filtros.</td></tr>";
echo "</tbody></table></div>";
paginacion($total, POR_PAGINA, $pagina);
pie();
