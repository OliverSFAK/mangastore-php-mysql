<?php
// MangaStore — admin/autores.php: corregir el nombre de un autor (UPDATE) y eliminar autores sin obras (DELETE).
// Los autores nuevos se agregan desde el alta/edición de una obra, así nunca queda un autor sin obras.
require __DIR__ . '/_comun.php';

if (es_post_valido()) {
    $id = (int)($_POST['id'] ?? 0);
    $autor = fila($conexion, "SELECT nombre FROM autor WHERE id_autor = ?", 'i', $id);
    if (!$autor) aviso("No existe el autor $id.", false);
    elseif (($_POST['accion'] ?? '') === 'renombrar') {
        $nombre = trim(preg_replace('/\s+/', ' ', $_POST['nombre'] ?? ''));
        if ($nombre === '' || mb_strlen($nombre) > 150) aviso('El nombre no puede quedar vacío ni pasar de 150 caracteres.', false);
        else {
            en_transaccion(function () use ($conexion, $nombre, $id, $autor) {
                ejecutar($conexion, "UPDATE autor SET nombre = ? WHERE id_autor = ?", 'si', $nombre, $id);
                bitacora('autor_renombrar', 'autor', $id, "Renombró al autor «{$autor['nombre']}» → «{$nombre}»");
            });
            aviso("Autor $id: «{$autor['nombre']}» → «{$nombre}».");
        }
    } elseif (($_POST['accion'] ?? '') === 'eliminar') {
        $obras = filas($conexion, "SELECT m.titulo FROM manga_autor ma JOIN manga m ON m.id_manga = ma.id_manga WHERE ma.id_autor = ? ORDER BY m.titulo", 'i', $id);
        if ($obras) {
            aviso("No se puede eliminar a «{$autor['nombre']}»: tiene " . count($obras) . ' obra(s): '
                . implode('; ', array_column($obras, 'titulo')) . '. Primero quítalo de esas obras (Editar obra).', false);
        } else {
            en_transaccion(function () use ($conexion, $id, $autor) {
                ejecutar($conexion, "DELETE FROM autor WHERE id_autor = ?", 'i', $id);
                bitacora('autor_borrar', 'autor', $id, "Eliminó al autor «{$autor['nombre']}» (no tenía obras)");
            });
            aviso("Se eliminó al autor «{$autor['nombre']}».");
        }
    }
    $q = (string)($_POST['volver'] ?? '');
    volver('autores.php' . (str_starts_with($q, '?') ? $q : ''));
}

$buscar = trim($_GET['q'] ?? '');
const POR_PAGINA = 30;
$total = (int)fila($conexion, "SELECT COUNT(*) AS n FROM autor WHERE nombre LIKE CONCAT('%', ?, '%')", 's', $buscar)['n'];
$pagina = min(pagina_actual(), max(1, (int)ceil($total / POR_PAGINA)));
$autores = filas($conexion, "SELECT a.id_autor, a.nombre, COUNT(ma.id_manga) AS obras,
                                    GROUP_CONCAT(m.titulo ORDER BY m.titulo SEPARATOR '; ') AS titulos
                               FROM autor a LEFT JOIN manga_autor ma ON ma.id_autor = a.id_autor
                               LEFT JOIN manga m ON m.id_manga = ma.id_manga
                              WHERE a.nombre LIKE CONCAT('%', ?, '%')
                              GROUP BY a.id_autor, a.nombre ORDER BY a.nombre LIMIT ? OFFSET ?",
                 'sii', $buscar, POR_PAGINA, ($pagina - 1) * POR_PAGINA);

encabezado('Autores', 'autores', [
    'Tabla <code>autor</code> con <code>LEFT JOIN</code> a <code>manga_autor</code> y <code>manga</code> (<code>COUNT</code> y <code>GROUP_CONCAT</code> de sus obras)',
    'Corregir nombre: <code>UPDATE autor SET nombre = ?</code> (formato «Apellido, Nombre»)',
    'Eliminar: <code>DELETE FROM autor</code> solo si no tiene filas en <code>manga_autor</code>; si tiene, dice cuáles obras',
], 'Los nombres van como «Apellido, Nombre». Un autor nuevo se agrega desde el alta o la edición de la obra.');

echo "<form method='GET' class='panel filtros'><label class='campo-f'><span>Buscar autor</span><input type='search' name='q' value='" . e($buscar) . "'></label>
<button class='btn btn-principal'>Buscar</button><a class='btn btn-borde' href='autores.php'>Limpiar</a></form>
<p class='cuenta-filas'><b>$total autores</b></p>";
$volver = e(url_con([]));
echo "<div class='tabla-caja'><table class='tabla tabla-interactiva'><thead><tr><th>ID</th><th>Nombre (corregir)</th><th>Obras</th><th>Títulos</th><th data-sin-orden>Eliminar</th></tr></thead><tbody>";
foreach ($autores as $a) {
    $id = (int)$a['id_autor'];
    echo "<tr><td class='num'>$id</td>
      <td><form method='POST' class='acciones-fila'>" . campo_csrf() . "<input type='hidden' name='accion' value='renombrar'><input type='hidden' name='id' value='$id'>
        <input type='hidden' name='volver' value='$volver'><input type='text' name='nombre' maxlength='150' value='" . e($a['nombre']) . "' size='30'>
        <button class='btn btn-chico btn-borde'>Guardar</button></form></td>
      <td class='num'>{$a['obras']}</td><td class='lista'>" . e($a['titulos'] ?? '—') . "</td>
      <td><form method='POST' data-confirmar='¿Eliminar al autor «" . e($a['nombre']) . "»?'>" . campo_csrf() . "<input type='hidden' name='accion' value='eliminar'>
        <input type='hidden' name='id' value='$id'><input type='hidden' name='volver' value='$volver'>
        <button class='btn btn-chico btn-peligro'" . ($a['obras'] ? " title='Tiene obras: no se puede eliminar'" : '') . ">Eliminar</button></form></td></tr>";
}
if (!$autores) echo "<tr><td colspan='5'>Ningún autor coincide.</td></tr>";
echo "</tbody></table></div>";
paginacion($total, POR_PAGINA, $pagina);
pie();
