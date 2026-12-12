<?php
// MangaStore — api/clave.php: POST actual, nueva, confirmar → cambia la contraseña del usuario de la sesión.
require __DIR__ . '/_api.php';

$u = api_usuario();
$d = api_post();
$actual = (string)($d['actual'] ?? '');
$nueva = (string)($d['nueva'] ?? '');
if (strlen($nueva) < 8) api_error('La contraseña nueva debe tener al menos 8 caracteres.');
if ($nueva !== (string)($d['confirmar'] ?? '')) api_error('Las dos contraseñas nuevas no coinciden.');

$f = consultar_una("SELECT password FROM usuario WHERE id_usuario = ?", 'i', $u['id']);
if (!password_verify($actual, $f['password'])) api_error('La contraseña actual no es correcta.', 403);
if (password_verify($nueva, $f['password'])) api_error('La contraseña nueva es igual a la actual.');

$hash = password_hash($nueva, PASSWORD_DEFAULT);
$s = $conexion->prepare("UPDATE usuario SET password = ? WHERE id_usuario = ?");
$s->bind_param('si', $hash, $u['id']);
if (!$s->execute()) api_error('No se pudo cambiar la contraseña.', 500);
session_regenerate_id(true);       // la sesión sigue, con un id nuevo
responder(['ok' => true, 'mensaje' => 'Contraseña cambiada.']);
