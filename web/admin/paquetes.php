<?php
// MangaStore — admin/paquetes.php: editar los paquetes de tokens (UPDATE). No se borran: tienen compras
// (compra_token guarda el id del paquete); para dejar de venderlos se desactivan.
require __DIR__ . '/_comun.php';

if (es_post_valido()) {
    $id      = (int)($_POST['id'] ?? 0);
    $tokens  = (int)($_POST['tokens'] ?? 0);
    $regalo  = (int)($_POST['tokens_regalo'] ?? 0);
    $precio  = (float)($_POST['precio_mxn'] ?? 0);
    $activo  = isset($_POST['activo']) ? 1 : 0;
    if ($tokens <= 0 || $regalo < 0 || $precio <= 0) {
        aviso('Los tokens y el precio deben ser mayores que 0, y el regalo no puede ser negativo.', false);
    } else {
        try {   // los CHECK de paquete_token también lo revisan en la base
            $p = en_transaccion(function () use ($conexion, $id, $tokens, $regalo, $precio, $activo) {
                $a = fila($conexion, "SELECT nombre, tokens, tokens_regalo, precio_mxn, activo FROM paquete_token WHERE id_paquete = ? FOR UPDATE", 'i', $id);
                if (!$a) throw new RuntimeException("No existe el paquete $id.");
                ejecutar($conexion, "UPDATE paquete_token SET tokens = ?, tokens_regalo = ?, precio_mxn = ?, activo = ? WHERE id_paquete = ?",
                         'iidii', $tokens, $regalo, $precio, $activo, $id);
                $cambios = [];
                if ((int)$a['tokens'] !== $tokens) $cambios[] = "tokens {$a['tokens']}→$tokens";
                if ((int)$a['tokens_regalo'] !== $regalo) $cambios[] = "regalo {$a['tokens_regalo']}→$regalo";
                if ((float)$a['precio_mxn'] !== $precio) $cambios[] = 'precio $' . number_format($a['precio_mxn'], 2) . '→$' . number_format($precio, 2);
                if ((int)$a['activo'] !== $activo) $cambios[] = $activo ? 'lo activó' : 'lo desactivó';
                bitacora('paquete_editar', 'paquete_token', $id, "Editó el paquete «{$a['nombre']}»: " . ($cambios ? implode('; ', $cambios) : 'sin cambios'));
                return $a;
            });
            aviso("«{$p['nombre']}» guardado: $tokens tokens + $regalo de regalo por $" . number_format($precio, 2) . ' MXN, '
                . ($activo ? 'a la venta.' : 'desactivado (ya no se ofrece).'));
        } catch (RuntimeException $ex) { aviso('La base rechazó el cambio: ' . $ex->getMessage(), false); }
    }
    volver('paquetes.php');
}

$paquetes = filas($conexion, "SELECT p.id_paquete, p.nombre, p.tokens, p.tokens_regalo, p.precio_mxn, p.activo,
                                     COUNT(c.id_compra) AS compras, COALESCE(SUM(c.monto_mxn), 0) AS ingreso
                                FROM paquete_token p LEFT JOIN compra_token c ON c.id_paquete = p.id_paquete
                               GROUP BY p.id_paquete ORDER BY p.tokens");

encabezado('Paquetes de tokens', 'paquetes', [
    'Tabla <code>paquete_token</code> con <code>LEFT JOIN</code> a <code>compra_token</code> (compras e ingreso simulado)',
    'Editar: <code>UPDATE paquete_token SET tokens, tokens_regalo, precio_mxn, activo</code> (los <code>CHECK</code> de la tabla validan)',
    'No hay DELETE: <code>compra_token.id_paquete</code> apunta al paquete; se desactiva con <code>activo = 0</code>',
    'Las compras ya hechas no cambian: <code>compra_token</code> guarda los tokens y el monto de ese día',
], 'Cambiar un precio solo afecta las compras nuevas; el historial guarda lo que se cobró ese día.');

echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>ID</th><th>Paquete</th><th>Tokens</th><th>Regalo</th><th>Precio MXN</th><th>$ por token</th>
<th>Activo</th><th>Compras</th><th>Ingreso simulado</th><th></th></tr></thead><tbody>";
foreach ($paquetes as $p) {
    $id = (int)$p['id_paquete'];
    $porToken = number_format($p['precio_mxn'] / ($p['tokens'] + $p['tokens_regalo']), 2);
    $f = "form='paq$id'";   // cada fila es un formulario: los campos se ligan con el atributo form
    echo "<tr><td class='num'>$id<form id='paq$id' method='POST'>" . campo_csrf() . "<input type='hidden' name='id' value='$id'></form></td>
      <td class='titulo'>" . e($p['nombre']) . "</td>
      <td><input $f type='number' name='tokens' min='1' value='{$p['tokens']}' style='width:80px'></td>
      <td><input $f type='number' name='tokens_regalo' min='0' value='{$p['tokens_regalo']}' style='width:80px'></td>
      <td><input $f type='number' name='precio_mxn' min='0.01' step='0.01' value='{$p['precio_mxn']}' style='width:100px'></td>
      <td class='num'>\$$porToken</td>
      <td><label><input $f type='checkbox' name='activo' value='1'" . ($p['activo'] ? ' checked' : '') . "> " . ($p['activo'] ? 'Sí' : 'No') . "</label></td>
      <td class='num'>{$p['compras']}</td><td class='num'>\$" . number_format($p['ingreso'], 2) . "</td>
      <td><button $f class='btn btn-chico btn-principal'>Guardar</button></td></tr>";
}
echo "</tbody></table></div>";
pie();
