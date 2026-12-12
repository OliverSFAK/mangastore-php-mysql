<?php
// MangaStore — admin/bitacora.php: quién hizo qué en el panel y cuándo (tabla bitacora_admin, CC7).
// Filtros por GET: administrador, acción y rango de fechas. Solo lectura. Cada renglón enlaza al registro afectado.
require __DIR__ . '/_comun.php';
require __DIR__ . '/_periodo.php';

$atajos = atajos($conexion);
[$desde, $hasta, $fin] = rango_pedido($atajos['todo'][1], hoy());
$fAdmin = (int)($_GET['admin'] ?? 0);
$acciones = array_column(filas($conexion, "SELECT DISTINCT accion FROM bitacora_admin ORDER BY accion"), 'accion');
$fAccion = in_array($_GET['accion'] ?? '', $acciones, true) ? $_GET['accion'] : '';   // lista blanca: solo acciones que existen

$filas = filas($conexion,
    "SELECT b.id_bitacora, b.fecha, b.id_admin, a.nombre AS admin, b.accion, b.tabla_afectada, b.id_registro, b.detalle
       FROM bitacora_admin b JOIN usuario a ON a.id_usuario = b.id_admin
      WHERE b.fecha >= ? AND b.fecha < ? AND (? = 0 OR b.id_admin = ?) AND (? = '' OR b.accion = ?)
      ORDER BY b.id_bitacora DESC LIMIT 1000", 'ssiiss', $desde, $fin, $fAdmin, $fAdmin, $fAccion, $fAccion);
$resumen = filas($conexion,
    "SELECT accion, COUNT(*) AS n FROM bitacora_admin WHERE fecha >= ? AND fecha < ? AND (? = 0 OR id_admin = ?)
      GROUP BY accion ORDER BY n DESC", 'ssii', $desde, $fin, $fAdmin, $fAdmin);
$admins = filas($conexion, "SELECT DISTINCT a.id_usuario, a.nombre FROM bitacora_admin b JOIN usuario a ON a.id_usuario = b.id_admin ORDER BY a.nombre");

/** Enlace al registro afectado según la tabla (si todavía existe; un borrado solo se describe). */
function liga_registro(string $tabla, ?string $id, string $accion): string {
    if ($id === null || $id === '') return "<span class='ayuda'>" . e($tabla) . "</span>";
    $n = (int)$id;
    $url = match ($tabla) {
        'manga'         => str_ends_with($accion, 'borrar') ? null : "obra_ventas.php?id=$n",
        'tomo'          => 'tomos.php?id_manga=' . (int)explode('/', $id)[0],
        'usuario'       => "usuario.php?id=$n",
        'venta'         => "../recibo.php?venta=$n",
        'autor'         => str_ends_with($accion, 'borrar') ? null : 'autores.php',
        'genero'        => str_ends_with($accion, 'borrar') ? null : 'generos.php',
        'paquete_token' => 'paquetes.php',
        'codigo_token'  => str_ends_with($accion, 'borrar') ? null : 'codigos.php',
        default         => null,
    };
    $texto = e($tabla) . ' ' . e($id);
    return $url ? "<a class='enlace' href='$url'>$texto</a>" : "<span class='ayuda'>$texto (ya no existe)</span>";
}
/** Clase de color de la acción (verde: altas; rojo: borrados, bloqueos y reembolsos). */
function clase_accion(string $a): string {
    foreach (['borrar', 'reembolso', 'bloquear', 'desactivar', 'alta', 'subir', 'activar', 'generar'] as $k) if (str_contains($a, $k)) return $k;
    return '';
}

encabezado('Bitácora del administrador', 'bitacora', [
    'Tabla <code>bitacora_admin</code> (id_admin → <code>usuario</code>, fecha, acción, tabla afectada, id del registro y detalle en palabras), con índices por fecha y por administrador',
    'La escribe <code>bitacora()</code> de <code>admin/_comun.php</code> dentro de la misma transacción de cada acción: si la acción hace ROLLBACK, su renglón también. '
      . 'Las acciones que van por procedimiento (<code>sp_ajustar_saldo</code>, <code>sp_reembolsar_venta</code>) abren su propia transacción; su renglón se escribe en cuanto el CALL termina bien',
    'Filtros: <code>WHERE fecha &gt;= ? AND fecha &lt; ? AND (? = 0 OR id_admin = ?) AND (? = \'\' OR accion = ?)</code>; la acción se elige de la lista de las que existen',
], 'Todo lo que se modifica desde el panel queda aquí: obras, tomos, autores, géneros, paquetes, códigos, saldos, cuentas, reembolsos y la actualización de los datos de demostración.');

$extra = "<label class='campo-f'><span>Administrador</span><select name='admin'><option value=''>Todos</option>";
foreach ($admins as $a) $extra .= "<option value='{$a['id_usuario']}'" . ($fAdmin === (int)$a['id_usuario'] ? ' selected' : '') . ">" . e($a['nombre']) . "</option>";
$extra .= "</select></label><label class='campo-f'><span>Acción</span><select name='accion'><option value=''>Todas</option>";
foreach ($acciones as $a) $extra .= "<option" . ($fAccion === $a ? ' selected' : '') . ">" . e($a) . "</option>";
$extra .= "</select></label>";
formulario_rango($desde, $hasta, $atajos, ['hoy', '7dias', '30dias', 'mes', 'todo'], $extra);

echo "<div class='numeros'><div class='numero acento'><b>" . count($filas) . "</b><span>acciones con estos filtros</span></div>";
foreach (array_slice($resumen, 0, 7) as $r) echo "<div class='numero'><b>{$r['n']}</b><span>" . e($r['accion']) . "</span></div>";
echo "</div>";

if (!$filas) echo "<p class='cuenta-filas'>No hay acciones con esos filtros.</p>";
else {
    echo "<div class='tabla-caja'><table class='tabla tabla-interactiva' data-csv='bitacora_{$desde}_a_$hasta'><thead><tr><th>#</th><th>Fecha</th><th>Administrador</th><th>Acción</th>
      <th>Registro</th><th>Detalle</th></tr></thead><tbody>";
    foreach ($filas as $f) {
        echo "<tr><td class='num'>{$f['id_bitacora']}</td><td class='nowrap'>" . e(substr($f['fecha'], 0, 16)) . "</td><td>" . liga_usuario($f['id_admin'], $f['admin']) . "</td>
          <td><span class='bitacora-accion " . clase_accion($f['accion']) . "'>" . e($f['accion']) . "</span></td><td class='nowrap'>" . liga_registro($f['tabla_afectada'], $f['id_registro'], $f['accion']) . "</td>
          <td class='detalle-bitacora'>" . e($f['detalle']) . "</td></tr>";
    }
    echo "</tbody></table></div>";
}
pie();
