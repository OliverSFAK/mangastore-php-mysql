<?php
// MangaStore — api/_api.php: lo común de los puntos de la API del usuario.
// Todos responden JSON: { ok: true, ... } o { ok: false, error: "mensaje" } (con responder() de config/conexion.php).
// Quien cambia datos usa api_post(): exige método POST, sesión iniciada y el token CSRF (encabezado X-CSRF-Token).
require_once __DIR__ . '/../config/sesion.php';

function api_error(string $mensaje, int $codigo = 400, array $extra = []): never {
    responder(['ok' => false, 'error' => $mensaje] + $extra, $codigo);
}

/** Usuario de la sesión o 401. El id SIEMPRE sale de la sesión, nunca de lo que mande el navegador. */
function api_usuario(): array {
    $u = usuario_actual();
    if (!$u) api_error('Inicia sesión para continuar.', 401, ['login' => true]);
    return $u;
}

/** Datos enviados: JSON en el cuerpo (fetch) o un formulario normal. */
function api_datos(): array {
    static $datos = null;
    if ($datos !== null) return $datos;
    $json = json_decode(file_get_contents('php://input') ?: '', true);
    return $datos = is_array($json) ? $json : $_POST;
}

/** Para acciones que modifican: POST + CSRF. Devuelve los datos enviados. */
function api_post(): array {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_error('Esta acción solo se acepta por POST.', 405);
    if (!verificar_csrf()) api_error('La página caducó (token CSRF). Recárgala y vuelve a intentarlo.', 403);
    return api_datos();
}

/** Saldo y contador del carrito actuales, para que el encabezado se actualice sin recargar. */
function api_estado(int $idUsuario): array {
    global $conexion;
    $s = $conexion->prepare("SELECT saldo_tokens FROM usuario WHERE id_usuario = ?");
    $s->bind_param('i', $idUsuario);
    $s->execute();
    $saldo = (int)($s->get_result()->fetch_assoc()['saldo_tokens'] ?? 0);
    $s->close();
    return ['saldo' => $saldo, 'carrito' => cuenta_carrito($idUsuario)];
}

/**
 * Mensaje para el usuario a partir de un error de la base.
 * Los procedimientos y el trigger avisan con SIGNAL SQLSTATE '45000': ese texto se muestra tal cual.
 * Cualquier otro error (sintaxis, conexión…) se guarda en el registro de PHP y se responde algo general.
 */
function mensaje_bd(string $sqlstate, string $error, string $general = 'No se pudo completar la operación.'): string {
    if ($sqlstate === '45000') return $error;
    error_log("MangaStore API: [$sqlstate] $error");
    return $general;
}

/**
 * CALL a un procedimiento con un parámetro de salida. $sql lleva la variable, p. ej. "CALL sp_comprar_carrito(?, @id_venta)".
 * Devuelve [true, valor de la variable] o [false, mensaje]. Después del CALL se vacían los resultados pendientes
 * (si no, la siguiente consulta falla con "Commands out of sync") y la variable se lee con otro SELECT.
 */
function llamar_procedimiento(string $sql, string $tipos, array $valores, string $variable): array {
    global $conexion;
    $s = $conexion->prepare($sql);
    if (!$s) return [false, mensaje_bd($conexion->sqlstate, $conexion->error)];
    $s->bind_param($tipos, ...$valores);
    $ok = $s->execute();
    $estado = $s->sqlstate;
    $error = $s->error;
    $s->close();
    while ($conexion->more_results() && $conexion->next_result()) { /* vaciar */ }
    if (!$ok) return [false, mensaje_bd($estado, $error)];
    $salida = $conexion->query("SELECT $variable AS valor")->fetch_assoc()['valor'];   // $variable es texto fijo del código (@id_venta…)
    return [true, $salida];
}
