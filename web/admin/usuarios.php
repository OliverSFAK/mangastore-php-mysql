<?php
// MangaStore — admin/usuarios.php: cuentas, ajuste de tokens (CALL sp_ajustar_saldo) y activar/bloquear (UPDATE usuario.activo).
// Los usuarios no se borran: tienen ventas, biblioteca y movimientos de tokens.
require __DIR__ . '/_acciones_usuario.php';

if (es_post_valido()) {
    try { accion_usuario($conexion, $_POST['accion'] ?? ''); }
    catch (Throwable $ex) { aviso('No se hizo ningún cambio (ROLLBACK): ' . $ex->getMessage(), false); }
    volver('usuarios.php');
}

$cuentas = filas($conexion, "SELECT id_usuario, nombre, email, rol, saldo_tokens, activo, compras, tokens_gastados,
                                    pesos_en_tokens, codigos_canjeados, obras_en_biblioteca FROM v_cuentas ORDER BY id_usuario");

encabezado('Usuarios y tokens', 'usuarios', [
    'Vista <code>v_cuentas</code> (usuario + rol + venta + compra_token + codigo_token + biblioteca_usuario)',
    'Ajuste de tokens: <code>CALL sp_ajustar_saldo(admin, usuario, cantidad, motivo)</code> → UPDATE de <code>usuario.saldo_tokens</code> + INSERT en <code>movimiento_token</code> en una transacción',
    'Activar/bloquear: <code>UPDATE usuario SET activo = 1 - activo</code> (los procedimientos de compra y canje rechazan cuentas bloqueadas)',
    'Cambiar rol: <code>UPDATE usuario SET id_rol = (SELECT id_rol FROM rol WHERE nombre_rol = ?)</code>; nadie puede cambiar su propio rol',
    'No hay DELETE de usuarios: tienen ventas, biblioteca y movimientos',
    'Cada acción queda en <a href="bitacora.php">la bitácora</a> (<code>bitacora_admin</code>) dentro de la misma transacción',
], 'Da clic en un nombre para abrir su ficha (compras, biblioteca, movimientos y recibos). El historial completo de cada saldo está en <a href="movimientos.php">Movimientos</a>.');

echo "<form method='POST' class='panel filtros'>" . campo_csrf() . "<input type='hidden' name='accion' value='ajustar'>
<label class='campo-f'><span>Usuario</span><select name='id_usuario'>";
foreach ($cuentas as $u) echo "<option value='{$u['id_usuario']}'>" . e($u['nombre']) . " (saldo {$u['saldo_tokens']})</option>";
echo "</select></label>
<label class='campo-f'><span>Cantidad (+ suma, − resta)</span><input type='number' name='cantidad' value='5' style='width:110px'></label>
<label class='campo-f' style='flex:1'><span>Motivo</span><input type='text' name='motivo' maxlength='255' required placeholder='p. ej. Bonificación por error en una compra'></label>
<button class='btn btn-principal'>Ajustar saldo</button></form>";

echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>ID</th><th>Nombre y correo</th><th>Rol</th><th>Saldo</th><th>Compras</th>
<th title='Tokens gastados en obras'>Gastados</th><th title='Pesos pagados por paquetes de tokens (simulado)'>Pagado MXN</th>
<th title='Códigos canjeados'>Códigos</th><th title='Obras en su biblioteca'>Obras</th><th>Cuenta</th><th data-sin-orden>Acciones</th></tr></thead><tbody>";
foreach ($cuentas as $u) {
    $id = (int)$u['id_usuario'];
    echo "<tr" . ($u['activo'] ? '' : " class='inactiva'") . "><td class='num'>$id</td><td class='titulo'>" . liga_usuario($id, $u['nombre']) . "<small>" . e($u['email']) . "</small></td>
      <td>" . ($u['rol'] === ROL_ADMIN ? "<span class='pastilla roja'>Administrador</span>" : e($u['rol'])) . "</td><td class='num'><b>{$u['saldo_tokens']}</b></td><td class='num'>{$u['compras']}</td><td class='num'>{$u['tokens_gastados']}</td>
      <td class='num'>\$" . number_format($u['pesos_en_tokens'], 2) . "</td><td class='num'>{$u['codigos_canjeados']}</td><td class='num'>{$u['obras_en_biblioteca']}</td>
      <td>" . ($u['activo'] ? "<span class='pastilla verde'>Activa</span>" : "<span class='pastilla roja'>Bloqueada</span>") . "</td><td>";
    if ($id !== ADMIN_ID) {
        $esAdmin = $u['rol'] === ROL_ADMIN;
        echo "<div class='acciones-fila'><form method='POST' data-confirmar='¿" . ($u['activo'] ? 'Bloquear' : 'Activar') . " la cuenta de " . e($u['nombre']) . "?'>" . campo_csrf()
           . "<input type='hidden' name='accion' value='activo'><input type='hidden' name='id_usuario' value='$id'>"
           . "<button class='btn btn-chico " . ($u['activo'] ? 'btn-peligro' : 'btn-verde') . "'>" . ($u['activo'] ? 'Bloquear' : 'Activar') . "</button></form>"
           . "<form method='POST' data-confirmar='¿" . ($esAdmin ? 'Quitarle el rol de administrador a ' : 'Hacer administrador a ') . e($u['nombre'])
           . ($esAdmin ? '? Ya no podrá entrar al panel.' : '? Podrá entrar al panel y modificar todo.') . "'>" . campo_csrf()
           . "<input type='hidden' name='accion' value='rol'><input type='hidden' name='id_usuario' value='$id'>"
           . "<button class='btn btn-chico btn-borde'>" . ($esAdmin ? 'Hacer cliente' : 'Hacer admin') . "</button></form></div>";
    } else {
        echo "<span class='ayuda'>Tu cuenta</span>";
    }
    echo "</td></tr>";
}
echo "</tbody></table></div>";
pie();
