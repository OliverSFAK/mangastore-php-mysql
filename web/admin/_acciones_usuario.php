<?php
// MangaStore — admin/_acciones_usuario.php: las acciones sobre una cuenta, compartidas por usuarios.php
// (la lista) y usuario.php (la ficha de un usuario). Todas llegan por POST con token CSRF y quedan en la bitácora.
//   ajustar    → CALL sp_ajustar_saldo (el procedimiento abre y cierra su transacción; la bitácora va al terminar)
//   activo     → UPDATE usuario.activo   (transacción con su renglón de bitácora)
//   rol        → UPDATE usuario.id_rol   (transacción con su renglón de bitácora)
//   reembolsar → CALL sp_reembolsar_venta (ver reembolsar_venta() en _comun.php)
require_once __DIR__ . '/_comun.php';

function accion_usuario(mysqli $conexion, string $accion): void {
    $usuario = (int)($_POST['id_usuario'] ?? 0);
    if ($accion === 'ajustar') {
        $cantidad = (int)($_POST['cantidad'] ?? 0);
        $motivo   = trim($_POST['motivo'] ?? '');
        // El procedimiento revisa todo: que quien ajusta sea administrador, que haya motivo y que el saldo no quede negativo.
        $stmt = $conexion->prepare("CALL sp_ajustar_saldo(?, ?, ?, ?)");
        $admin = ADMIN_ID;
        $stmt->bind_param('iiis', $admin, $usuario, $cantidad, $motivo);
        $ok = $stmt->execute();
        $error = $stmt->error;
        $stmt->close();                       // cerrar el CALL antes de la siguiente consulta
        if ($ok) {
            $u = fila($conexion, "SELECT nombre, saldo_tokens FROM usuario WHERE id_usuario = ?", 'i', $usuario);
            bitacora('ajuste_tokens', 'usuario', $usuario, "Ajustó el saldo de {$u['nombre']} en " . sprintf('%+d', $cantidad)
                   . " tokens (" . ($u['saldo_tokens'] - $cantidad) . "→{$u['saldo_tokens']}). Motivo: $motivo");
            aviso("Saldo de {$u['nombre']} ajustado en " . sprintf('%+d', $cantidad) . " tokens: ahora tiene {$u['saldo_tokens']}.");
        } else aviso('La base rechazó el ajuste: ' . $error, false);
    } elseif ($accion === 'activo') {
        if ($usuario === ADMIN_ID) { aviso('No puedes bloquear la cuenta del administrador con la que estás trabajando.', false); return; }
        $u = en_transaccion(function () use ($conexion, $usuario) {
            ejecutar($conexion, "UPDATE usuario SET activo = 1 - activo WHERE id_usuario = ?", 'i', $usuario);
            $u = fila($conexion, "SELECT nombre, email, activo FROM usuario WHERE id_usuario = ?", 'i', $usuario);
            if (!$u) throw new RuntimeException("No existe el usuario $usuario.");
            bitacora($u['activo'] ? 'cuenta_activar' : 'cuenta_bloquear', 'usuario', $usuario,
                     ($u['activo'] ? 'Activó' : 'Bloqueó') . " la cuenta de {$u['nombre']} ({$u['email']})");
            return $u;
        });
        aviso("La cuenta de {$u['nombre']} quedó " . ($u['activo'] ? 'activa.' : 'bloqueada: ya no puede comprar, canjear ni comprar paquetes (lo revisan los procedimientos).'));
    } elseif ($accion === 'rol') {
        // Cambia entre Cliente y Administrador. Nadie cambia su propio rol: así siempre queda al menos un administrador
        // (el que está haciendo el cambio) y no se puede quedar sin acceso al panel por error.
        $u = fila($conexion, "SELECT u.nombre, u.email, r.nombre_rol FROM usuario u JOIN rol r ON r.id_rol = u.id_rol WHERE u.id_usuario = ?", 'i', $usuario);
        if (!$u) aviso("No existe el usuario $usuario.", false);
        elseif ($usuario === ADMIN_ID) aviso('No puedes cambiar tu propio rol. Pídeselo a otro administrador.', false);
        else {
            $nuevo = $u['nombre_rol'] === ROL_ADMIN ? 'Cliente' : ROL_ADMIN;
            en_transaccion(function () use ($conexion, $usuario, $nuevo, $u) {
                ejecutar($conexion, "UPDATE usuario SET id_rol = (SELECT id_rol FROM rol WHERE nombre_rol = ?) WHERE id_usuario = ?", 'si', $nuevo, $usuario);
                bitacora('cambio_rol', 'usuario', $usuario, "Cambió el rol de {$u['nombre']} ({$u['email']}): {$u['nombre_rol']}→$nuevo");
            });
            aviso("{$u['nombre']} ahora es $nuevo." . ($nuevo === ROL_ADMIN ? ' Ya puede entrar al panel del administrador.' : ' Ya no puede entrar al panel del administrador.'));
        }
    } elseif ($accion === 'reembolsar') {
        $motivo = trim($_POST['motivo'] ?? '');
        $venta = (int)($_POST['id_venta'] ?? 0);
        if ($motivo === '') { aviso("No se reembolsó la venta #$venta: escribe el motivo del reembolso.", false); return; }
        [$ok, $msg] = reembolsar_venta($conexion, $venta, mb_substr($motivo, 0, 255));
        aviso($msg, $ok);
    }
}

/** Formulario "Reembolsar" (motivo obligatorio y confirmación). $volver = página a la que se regresa. */
function form_reembolso(int $idVenta, int $total, string $nombre, string $volver, string $accionUrl = ''): string {
    return "<form method='POST' class='form-reembolso'" . ($accionUrl !== '' ? " action='" . e($accionUrl) . "'" : '')
         . " data-confirmar='¿Reembolsar la venta #$idVenta? " . e($nombre) . " recibe $total tokens y las obras salen de su biblioteca. No se puede deshacer.'>"
         . campo_csrf() . "<input type='hidden' name='accion' value='reembolsar'><input type='hidden' name='id_venta' value='$idVenta'>"
         . "<input type='hidden' name='volver' value='" . e($volver) . "'>"
         . "<input type='text' name='motivo' maxlength='255' required placeholder='Motivo del reembolso' aria-label='Motivo del reembolso de la venta #$idVenta'>"
         . "<button class='btn btn-chico btn-peligro'>Reembolsar</button></form>";
}
