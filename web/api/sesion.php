<?php
// MangaStore — api/sesion.php
//   GET                      → { ok, usuario: {id, nombre, rol, saldo} | null, carrito: n }
//   POST accion=entrar       → inicia sesión (email, password)
//   POST accion=salir        → cierra la sesión
require __DIR__ . '/_api.php';

function estado_sesion(): array {
    $u = usuario_actual();
    return ['ok' => true,
            'usuario' => $u ? ['id' => $u['id'], 'nombre' => $u['nombre'], 'rol' => $u['rol'], 'saldo' => $u['saldo']] : null,
            'carrito' => $u ? cuenta_carrito($u['id']) : 0];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') responder(estado_sesion());

$d = api_post();
$accion = (string)($d['accion'] ?? '');

if ($accion === 'salir') {
    cerrar_sesion();
    responder(['ok' => true, 'usuario' => null, 'carrito' => 0]);
}
if ($accion !== 'entrar') api_error('Acción desconocida.');

// ---------------- Iniciar sesión ----------------
// Límite simple: 5 intentos fallidos seguidos en esta sesión → esperar 1 minuto.
$espera = (int)($_SESSION['espera_hasta'] ?? 0) - time();
if ($espera > 0) api_error("Demasiados intentos fallidos. Espera $espera segundos y vuelve a intentarlo.", 429, ['espera' => $espera]);

$email = mb_strtolower(trim((string)($d['email'] ?? '')));
$clave = (string)($d['password'] ?? '');
if ($email === '' || $clave === '') api_error('Escribe tu correo y tu contraseña.');

$u = consultar_una("SELECT id_usuario, password, activo FROM usuario WHERE email = ?", 's', $email);
// password_verify compara la contraseña escrita con el hash guardado (password_hash). Nunca se guarda ni se compara en texto plano.
if (!$u || !password_verify($clave, $u['password'])) {
    $_SESSION['fallos'] = (int)($_SESSION['fallos'] ?? 0) + 1;
    if ($_SESSION['fallos'] >= MAX_FALLOS_LOGIN) {
        $_SESSION['fallos'] = 0;
        $_SESSION['espera_hasta'] = time() + ESPERA_LOGIN;
        api_error('Demasiados intentos fallidos. Espera ' . ESPERA_LOGIN . ' segundos y vuelve a intentarlo.', 429, ['espera' => ESPERA_LOGIN]);
    }
    $quedan = MAX_FALLOS_LOGIN - $_SESSION['fallos'];
    api_error('Correo o contraseña incorrectos. ' . ($quedan === 1 ? 'Te queda 1 intento.' : "Te quedan $quedan intentos."), 401);
}
if (!$u['activo']) api_error('Tu cuenta está bloqueada. Escribe al administrador de MangaStore.', 403);

iniciar_sesion_de((int)$u['id_usuario']);      // session_regenerate_id(true) + token CSRF nuevo
responder(estado_sesion() + ['volver' => ruta_interna($d['volver'] ?? '')]);
