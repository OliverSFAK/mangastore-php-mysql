<?php
// MangaStore — admin/generos.php: agregar (INSERT), renombrar (UPDATE) y eliminar géneros sin obras (DELETE).
require __DIR__ . '/_comun.php';

if (es_post_valido()) {
    $accion = $_POST['accion'] ?? '';
    $nombre = trim(preg_replace('/\s+/', ' ', $_POST['nombre'] ?? ''));
    $id = (int)($_POST['id'] ?? 0);
    try {
        if (in_array($accion, ['agregar', 'renombrar'], true) && ($nombre === '' || mb_strlen($nombre) > 100)) {
            aviso('El nombre no puede quedar vacío ni pasar de 100 caracteres.', false);
        } elseif ($accion === 'agregar') {
            $nuevoId = en_transaccion(function () use ($conexion, $nombre) {
                ejecutar($conexion, "INSERT INTO genero (nombre) VALUES (?)", 's', $nombre);
                $nuevoId = $conexion->insert_id;
                bitacora('genero_alta', 'genero', $nuevoId, "Agregó el género «{$nombre}»");
                return $nuevoId;
            });
            aviso("Género «{$nombre}» agregado con id {$nuevoId}.");
        } elseif ($accion === 'renombrar') {
            $antes = fila($conexion, "SELECT nombre FROM genero WHERE id_genero = ?", 'i', $id);
            en_transaccion(function () use ($conexion, $nombre, $id, $antes) {
                ejecutar($conexion, "UPDATE genero SET nombre = ? WHERE id_genero = ?", 'si', $nombre, $id);
                bitacora('genero_renombrar', 'genero', $id, "Renombró el género «{$antes['nombre']}» → «{$nombre}»");
            });
            aviso("Género $id: «{$antes['nombre']}» → «{$nombre}».");
        } elseif ($accion === 'eliminar') {
            $g = fila($conexion, "SELECT g.nombre, (SELECT COUNT(*) FROM manga_genero mg WHERE mg.id_genero = g.id_genero) AS obras
                                    FROM genero g WHERE g.id_genero = ?", 'i', $id);
            if (!$g) aviso("No existe el género $id.", false);
            elseif ($g['obras'] > 0) aviso("No se puede eliminar «{$g['nombre']}»: lo tienen {$g['obras']} obras. Quítaselo primero (Editar obra) o renómbralo.", false);
            else {
                en_transaccion(function () use ($conexion, $id, $g) {
                    ejecutar($conexion, "DELETE FROM genero WHERE id_genero = ?", 'i', $id);
                    bitacora('genero_borrar', 'genero', $id, "Eliminó el género «{$g['nombre']}» (no tenía obras)");
                });
                aviso("Se eliminó el género «{$g['nombre']}».");
            }
        }
    } catch (RuntimeException $ex) {
        // nombre UNIQUE: la base rechaza un género repetido
        aviso(str_contains($ex->getMessage(), 'Duplicate') ? "Ya existe un género llamado «{$nombre}»." : 'La base rechazó el cambio: ' . $ex->getMessage(), false);
    }
    volver('generos.php');
}

$generos = filas($conexion, "SELECT g.id_genero, g.nombre, COUNT(mg.id_manga) AS obras,
                                    SUM(m.activo = 1 AND m.volumenes > 0) AS en_tienda
                               FROM genero g LEFT JOIN manga_genero mg ON mg.id_genero = g.id_genero
                               LEFT JOIN manga m ON m.id_manga = mg.id_manga
                              GROUP BY g.id_genero, g.nombre ORDER BY g.nombre");

encabezado('Géneros', 'generos', [
    'Tabla <code>genero</code> con <code>LEFT JOIN</code> a <code>manga_genero</code> y <code>manga</code> (<code>COUNT</code> de obras)',
    'Agregar: <code>INSERT INTO genero</code> (el nombre es <code>UNIQUE</code>)',
    'Renombrar: <code>UPDATE genero SET nombre = ?</code>',
    'Eliminar: <code>DELETE FROM genero</code> solo si ninguna obra lo tiene',
]);
echo "<form method='POST' class='panel filtros'>" . campo_csrf() . "<input type='hidden' name='accion' value='agregar'>
<label class='campo-f'><span>Género nuevo</span><input type='text' name='nombre' maxlength='100' required></label>
<button class='btn btn-principal'>Agregar</button></form>";
echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>ID</th><th>Nombre (renombrar)</th><th>Obras</th><th>En la tienda</th><th data-sin-orden>Eliminar</th></tr></thead><tbody>";
foreach ($generos as $g) {
    $id = (int)$g['id_genero'];
    echo "<tr><td class='num'>$id</td>
      <td><form method='POST' class='acciones-fila'>" . campo_csrf() . "<input type='hidden' name='accion' value='renombrar'><input type='hidden' name='id' value='$id'>
        <input type='text' name='nombre' maxlength='100' value='" . e($g['nombre']) . "' size='26'><button class='btn btn-chico btn-borde'>Guardar</button></form></td>
      <td class='num'>{$g['obras']}</td><td class='num'>" . (int)$g['en_tienda'] . "</td>
      <td><form method='POST' data-confirmar='¿Eliminar el género «" . e($g['nombre']) . "»?'>" . campo_csrf() . "<input type='hidden' name='accion' value='eliminar'>
        <input type='hidden' name='id' value='$id'><button class='btn btn-chico btn-peligro'" . ($g['obras'] ? " title='Tiene obras: no se puede eliminar'" : '') . ">Eliminar</button></form></td></tr>";
}
echo "</tbody></table></div><p class='cuenta-filas'>" . count($generos) . " géneros</p>";
pie();
