<?php
// MangaStore — admin/codigos.php: generar códigos promocionales (INSERT) y eliminar los que siguen Activos (DELETE).
// Un código Canjeado no se borra: movimiento_token apunta a él (historial del saldo del usuario).
require __DIR__ . '/_comun.php';

const VALORES = [1, 2, 5, 10];                         // los que permite el CHECK chk_codigo_valor
const LETRAS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';     // sin 0/O ni 1/I para que no se confundan

function codigo_nuevo(): string {                      // MS-XXXX-XXXX-XXXX, como los de los datos de prueba
    $bloque = fn() => implode('', array_map(fn() => LETRAS[random_int(0, strlen(LETRAS) - 1)], range(1, 4)));
    return 'MS-' . $bloque() . '-' . $bloque() . '-' . $bloque();
}

if (es_post_valido()) {
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'generar') {
        $n = (int)($_POST['cantidad'] ?? 0);
        $valor = (int)($_POST['valor'] ?? 0);
        if ($n < 1 || $n > 50 || !in_array($valor, VALORES, true)) {
            aviso('Elige entre 1 y 50 códigos y un valor de 1, 2, 5 o 10 tokens.', false);
        } else {
            $conexion->begin_transaction();
            try {
                $nuevos = [];
                while (count($nuevos) < $n) {
                    $codigo = codigo_nuevo();
                    $s = $conexion->prepare("INSERT IGNORE INTO codigo_token (codigo, valor_tokens) VALUES (?, ?)");   // si se repite (UNIQUE), se intenta otro
                    $s->bind_param('si', $codigo, $valor);
                    if (!$s->execute()) throw new RuntimeException($s->error);
                    if ($s->affected_rows === 1) $nuevos[] = $codigo;
                }
                bitacora('codigos_generar', 'codigo_token', null, "Generó $n códigos de $valor tokens: " . implode(', ', $nuevos));
                $conexion->commit();
                aviso("Se generaron $n códigos de $valor tokens.", true,
                      implode(' ', array_map(fn($c) => "<code class='pastilla verde'>" . e($c) . "</code>", $nuevos)));
                $_SESSION['codigos_nuevos'] = $nuevos;
            } catch (Throwable $ex) {
                $conexion->rollback();
                aviso('No se generó ninguno (ROLLBACK): ' . $ex->getMessage(), false);
            }
        }
    } elseif ($accion === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        $c = fila($conexion, "SELECT codigo, estado FROM codigo_token WHERE id_codigo = ?", 'i', $id);
        if (!$c) aviso("No existe el código $id.", false);
        elseif ($c['estado'] !== 'Activo') aviso("El código {$c['codigo']} ya fue canjeado: se conserva porque está en el historial de tokens del usuario.", false);
        else {
            en_transaccion(function () use ($conexion, $id, $c) {
                ejecutar($conexion, "DELETE FROM codigo_token WHERE id_codigo = ? AND estado = 'Activo'", 'i', $id);
                bitacora('codigo_borrar', 'codigo_token', $id, "Eliminó el código {$c['codigo']} (nadie lo había canjeado)");
            });
            aviso("Se eliminó el código {$c['codigo']} (nadie lo había canjeado).");
        }
    }
    $q = (string)($_POST['volver'] ?? '');
    volver('codigos.php' . (str_starts_with($q, '?') ? $q : ''));
}

$nuevos = $_SESSION['codigos_nuevos'] ?? [];   // los de la última generación se marcan como «nuevo»
$fEstado = in_array($_GET['estado'] ?? '', ['Activo', 'Canjeado'], true) ? $_GET['estado'] : '';
$fValor = in_array((int)($_GET['valor'] ?? 0), VALORES, true) ? (int)$_GET['valor'] : 0;
$donde = "WHERE (? = '' OR c.estado = ?) AND (? = 0 OR c.valor_tokens = ?)";
const POR_PAGINA = 30;
$total = (int)fila($conexion, "SELECT COUNT(*) AS n FROM codigo_token c $donde", 'ssii', $fEstado, $fEstado, $fValor, $fValor)['n'];
$pagina = min(pagina_actual(), max(1, (int)ceil($total / POR_PAGINA)));
$codigos = filas($conexion, "SELECT c.id_codigo, c.codigo, c.valor_tokens, c.estado, u.nombre AS canjeado_por, c.fecha_canje
                               FROM codigo_token c LEFT JOIN usuario u ON u.id_usuario = c.id_usuario_canjea
                              $donde ORDER BY c.id_codigo DESC LIMIT ? OFFSET ?",
                 'ssiiii', $fEstado, $fEstado, $fValor, $fValor, POR_PAGINA, ($pagina - 1) * POR_PAGINA);
$resumen = filas($conexion, "SELECT valor_tokens, SUM(estado = 'Activo') AS activos, SUM(estado = 'Canjeado') AS canjeados
                               FROM codigo_token GROUP BY valor_tokens ORDER BY valor_tokens");

encabezado('Códigos promocionales', 'codigos', [
    'Tabla <code>codigo_token</code> (<code>codigo</code> UNIQUE, <code>CHECK</code> de valor 1, 2, 5 o 10) con <code>LEFT JOIN</code> a <code>usuario</code>',
    'Generar: N <code>INSERT</code> en una transacción; si un código sale repetido, <code>INSERT IGNORE</code> lo salta y se genera otro',
    'Eliminar: <code>DELETE … WHERE estado = \'Activo\'</code>; los canjeados se quedan (<code>movimiento_token.id_codigo</code> los usa)',
    'Canjear lo hace el usuario con <code>CALL sp_canjear_codigo</code> (<code>cuenta/tokens.php</code> → <code>api/canjear.php</code>)',
]);

echo "<div class='dos-col'><form method='POST' class='panel'>" . campo_csrf() . "<input type='hidden' name='accion' value='generar'>
<h2>Generar códigos</h2><div class='filtros'>
<label class='campo-f'><span>Cuántos</span><input type='number' name='cantidad' min='1' max='50' value='3' style='width:90px'></label>
<label class='campo-f'><span>Valor</span><select name='valor'>";
foreach (VALORES as $v) echo "<option value='$v'" . ($v === 5 ? ' selected' : '') . ">$v tokens</option>";
echo "</select></label><button class='btn btn-principal'>Generar</button></div></form>
<div class='panel'><h2>Resumen por valor</h2><div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>Valor</th><th>Activos</th><th>Canjeados</th></tr></thead><tbody>";
foreach ($resumen as $r) echo "<tr><td class='num'>{$r['valor_tokens']} tokens</td><td class='num'>{$r['activos']}</td><td class='num'>{$r['canjeados']}</td></tr>";
echo "</tbody></table></div></div></div>";

echo "<form method='GET' class='filtros' style='margin:8px 0'><label class='campo-f'><span>Estado</span><select name='estado'><option value=''>Todos</option>";
foreach (['Activo', 'Canjeado'] as $s) echo "<option" . ($fEstado === $s ? ' selected' : '') . ">$s</option>";
echo "</select></label><label class='campo-f'><span>Valor</span><select name='valor'><option value=''>Todos</option>";
foreach (VALORES as $v) echo "<option value='$v'" . ($fValor === $v ? ' selected' : '') . ">$v</option>";
echo "</select></label><button class='btn btn-borde'>Filtrar</button><span class='cuenta-filas'><b>$total códigos</b></span></form>";

$volver = e(url_con([]));
echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>ID</th><th>Código</th><th>Valor</th><th>Estado</th><th>Canjeado por</th><th>Fecha de canje</th><th></th></tr></thead><tbody>";
foreach ($codigos as $c) {
    $nuevo = in_array($c['codigo'], $nuevos, true);
    echo "<tr><td class='num'>{$c['id_codigo']}</td><td class='nowrap'><code>" . e($c['codigo']) . "</code>" . ($nuevo ? " <span class='pastilla verde'>nuevo</span>" : '') . "</td>
      <td class='num'>{$c['valor_tokens']}</td><td>" . ($c['estado'] === 'Activo' ? "<span class='pastilla verde'>Activo</span>" : "<span class='pastilla'>Canjeado</span>") . "</td>
      <td>" . e($c['canjeado_por'] ?? '—') . "</td><td class='nowrap'>" . e($c['fecha_canje'] ?? '—') . "</td><td>";
    if ($c['estado'] === 'Activo') {
        echo "<form method='POST' data-confirmar='¿Eliminar el código " . e($c['codigo']) . "?'>" . campo_csrf() . "<input type='hidden' name='accion' value='eliminar'>
          <input type='hidden' name='id' value='{$c['id_codigo']}'><input type='hidden' name='volver' value='$volver'><button class='btn btn-chico btn-peligro'>Eliminar</button></form>";
    } else echo "<span class='ayuda'>Se conserva</span>";
    echo "</td></tr>";
}
echo "</tbody></table></div>";
paginacion($total, POR_PAGINA, $pagina);
pie();
