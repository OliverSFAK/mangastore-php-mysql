<?php
// MangaStore — api/registro.php: POST → alta de una cuenta de Cliente y sesión iniciada.
require __DIR__ . '/_api.php';

$d = api_post();
$nombre    = trim(preg_replace('/\s+/', ' ', (string)($d['nombre'] ?? '')));
$email     = mb_strtolower(trim((string)($d['email'] ?? '')));
$clave     = (string)($d['password'] ?? '');
$confirmar = (string)($d['confirmar'] ?? '');

if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100) api_error('Escribe tu nombre (de 2 a 100 caracteres).');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) api_error('Ese correo no es válido.');
if (strlen($clave) < 8) api_error('La contraseña debe tener al menos 8 caracteres.');
if ($clave !== $confirmar) api_error('Las dos contraseñas no coinciden.');

// El rol siempre es Cliente: no se acepta un rol enviado por el navegador.
$hash = password_hash($clave, PASSWORD_DEFAULT);
$s = $conexion->prepare("INSERT INTO usuario (id_rol, nombre, email, password)
                         VALUES ((SELECT id_rol FROM rol WHERE nombre_rol = 'Cliente'), ?, ?, ?)");
$s->bind_param('sss', $nombre, $email, $hash);
if (!$s->execute()) {
    if ($s->errno === 1062) api_error('Ya existe una cuenta con ese correo. Inicia sesión o usa otro correo.', 409);   // email UNIQUE
    api_error(mensaje_bd($s->sqlstate, $s->error, 'No se pudo crear la cuenta.'), 500);
}
$id = $conexion->insert_id;
$s->close();

iniciar_sesion_de($id);
$u = usuario_actual();
responder(['ok' => true, 'usuario' => ['id' => $u['id'], 'nombre' => $u['nombre'], 'rol' => $u['rol'], 'saldo' => $u['saldo']],
           'carrito' => 0, 'volver' => ruta_interna($d['volver'] ?? '')]);
