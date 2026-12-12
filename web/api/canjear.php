<?php
// MangaStore — api/canjear.php: POST codigo → canjea un código promocional (CALL sp_canjear_codigo).
// Cada código sirve una sola vez: el procedimiento lo bloquea (FOR UPDATE), lo marca Canjeado y suma su valor al saldo.
require __DIR__ . '/_api.php';

$u = api_usuario();
$d = api_post();
$codigo = mb_strtoupper(trim((string)($d['codigo'] ?? '')));
if ($codigo === '') api_error('Escribe el código.');
if (mb_strlen($codigo) > 50) api_error('El código no existe');

[$ok, $resultado] = llamar_procedimiento("CALL sp_canjear_codigo(?, ?, @valor)", 'is', [$u['id'], $codigo], '@valor');
if (!$ok) api_error($resultado, 409);          // "El código no existe", "El código ya fue canjeado"…

responder(['ok' => true, 'codigo' => $codigo, 'valor' => (int)$resultado] + api_estado($u['id']));
