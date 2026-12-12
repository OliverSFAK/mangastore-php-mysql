<?php
// MangaStore — admin/mangas.php: catálogo del administrador.
// Filtros por GET (quedan en la URL), orden al pulsar el encabezado (lista blanca), paginación de 25 en 25.
// Activar/desactivar y eliminar van por POST con token CSRF (ningún GET modifica datos).
require __DIR__ . '/_obra.php';

if (es_post_valido()) {
    $id = (int)($_POST['id'] ?? 0);
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'activar') {
        [$filasCambiadas, $f] = en_transaccion(function () use ($conexion, $id) {
            $s = ejecutar($conexion, "UPDATE manga SET activo = 1 - activo WHERE id_manga = ?", 'i', $id);
            $f = fila($conexion, "SELECT titulo, activo, volumenes FROM manga WHERE id_manga = ?", 'i', $id);
            if ($s->affected_rows && $f) bitacora($f['activo'] ? 'obra_activar' : 'obra_desactivar', 'manga', $id,
                ($f['activo'] ? 'Activó' : 'Desactivó') . " «{$f['titulo']}»" . ($f['activo'] ? ' (vuelve a la tienda)' : ' (deja de venderse; sigue en las bibliotecas)'));
            return [$s->affected_rows, $f];
        });
        if ($filasCambiadas && $f) {
            aviso("«{$f['titulo']}» ahora está " . ($f['activo'] ? 'activa' : 'desactivada') . '.'
                  . ($f['activo'] && !$f['volumenes'] ? ' Aún no aparece en la tienda porque no tiene tomos.' : ''));
        } else aviso("No existe la obra $id.", false);
    } elseif ($accion === 'eliminar') {
        [$ok, $msg] = eliminar_obra($conexion, $id);
        aviso($msg, $ok, $ok ? "<a class='enlace' href='bitacora.php?accion=obra_borrar'>Ver el registro en la bitácora →</a>" : '');
    }
    $q = (string)($_POST['volver'] ?? '');
    volver('mangas.php' . (str_starts_with($q, '?') ? $q : ''));   // regresa con los mismos filtros, orden y página
}

// ---------------- Filtros ----------------
// Texto: título y autor (contiene). Casillas: varios géneros incluidos (g[]), excluidos (xg[]) y varios autores (a[]).
// Géneros incluidos: modo "todos" (la obra tiene todos los marcados) o "cualquiera" (al menos uno), como en la tienda.
// Una sola consulta: se agrega cada condición que aplique y sus ? se generan según cuántas casillas se marcaron.
/** Lista de ids enteros positivos de un parámetro GET de casillas (g[]=1&g[]=4). Cualquier otra cosa se ignora. */
function ids_get(string $nombre): array {
    $v = $_GET[$nombre] ?? [];
    if (!is_array($v)) $v = [$v];
    return array_slice(array_values(array_unique(array_filter(array_map('intval', $v), fn($n) => $n > 0))), 0, 60);
}
$marcas = fn(array $ids) => implode(',', array_fill(0, count($ids), '?'));
$fTitulo = trim((string)($_GET['titulo'] ?? ''));
$fAutor  = trim((string)($_GET['autor'] ?? ''));
$fG  = ids_get('g');
$fXg = array_values(array_diff(ids_get('xg'), $fG));          // un género no puede estar incluido y excluido a la vez
$fA  = ids_get('a');
$fModo = ($_GET['modo'] ?? '') === 'cualquiera' ? 'cualquiera' : 'todos';
$fEstado = $_GET['estado'] ?? 'todas';
$donde = [];  $tipos = '';  $valores = [];
if ($fTitulo !== '') { $donde[] = "v.titulo LIKE CONCAT('%', ?, '%')"; $tipos .= 's'; $valores[] = $fTitulo; }
if ($fAutor !== '') {
    $donde[] = "EXISTS (SELECT 1 FROM manga_autor ma JOIN autor a ON a.id_autor = ma.id_autor
                         WHERE ma.id_manga = v.id_manga AND a.nombre LIKE CONCAT('%', ?, '%'))";
    $tipos .= 's'; $valores[] = $fAutor;
}
if ($fG && $fModo === 'todos') {
    $donde[] = "v.id_manga IN (SELECT id_manga FROM manga_genero WHERE id_genero IN (" . $marcas($fG) . ") GROUP BY id_manga HAVING COUNT(*) = ?)";
    $tipos .= str_repeat('i', count($fG)) . 'i'; array_push($valores, ...$fG); $valores[] = count($fG);
} elseif ($fG) {
    $donde[] = "EXISTS (SELECT 1 FROM manga_genero mg WHERE mg.id_manga = v.id_manga AND mg.id_genero IN (" . $marcas($fG) . "))";
    $tipos .= str_repeat('i', count($fG)); array_push($valores, ...$fG);
}
if ($fXg) {
    $donde[] = "NOT EXISTS (SELECT 1 FROM manga_genero mg WHERE mg.id_manga = v.id_manga AND mg.id_genero IN (" . $marcas($fXg) . "))";
    $tipos .= str_repeat('i', count($fXg)); array_push($valores, ...$fXg);
}
if ($fA) {
    $donde[] = "EXISTS (SELECT 1 FROM manga_autor ma WHERE ma.id_manga = v.id_manga AND ma.id_autor IN (" . $marcas($fA) . "))";
    $tipos .= str_repeat('i', count($fA)); array_push($valores, ...$fA);
}
$estados = ['todas' => null, 'activas' => 'v.activo = 1', 'inactivas' => 'v.activo = 0', 'sin_tomos' => 'v.volumenes = 0'];
if (!array_key_exists($fEstado, $estados)) $fEstado = 'todas';
if ($estados[$fEstado]) $donde[] = $estados[$fEstado];
$where = $donde ? 'WHERE ' . implode(' AND ', $donde) : '';

// ---------------- Orden (lista blanca: nunca se concatena texto del usuario) ----------------
$columnas = [
    'id'           => 'v.id_manga',
    'titulo'       => 'v.titulo',
    'autor'        => 'v.autores',
    'paginas'      => 'v.total_paginas',
    'calificacion' => 'v.calificacion_promedio',
    'precio'       => 'v.precio_base_tokens',
    'ventas'       => 'v.ventas',
    'fecha'        => 'v.fecha_alta',
];
$o = array_key_exists($_GET['o'] ?? '', $columnas) ? $_GET['o'] : 'titulo';
$d = ($_GET['d'] ?? '') === 'desc' ? 'DESC' : 'ASC';
$col = $columnas[$o];
$orden = "($col IS NULL), $col $d, v.titulo";          // los NULL (sin calificación, sin autor) siempre al final

// ---------------- Consulta: total y una página de 25 ----------------
const POR_PAGINA = 25;
$total = (int)fila($conexion, "SELECT COUNT(*) AS n FROM v_catalogo v $where", $tipos, ...$valores)['n'];
$pagina = min(pagina_actual(), max(1, (int)ceil($total / POR_PAGINA)));
$desde = ($pagina - 1) * POR_PAGINA;
$obras = filas($conexion, "SELECT v.id_manga, v.titulo, v.tipo, v.estado, v.autores, v.generos, v.volumenes, v.total_paginas,
                                  v.nivel, v.precio_base_tokens, v.ventas, v.calificacion_promedio, v.votos, v.activo, v.portada, v.fecha_alta
                             FROM v_catalogo v $where ORDER BY $orden LIMIT ? OFFSET ?",
               $tipos . 'ii', ...[...$valores, POR_PAGINA, $desde]);

encabezado('Catálogo', 'catalogo', [
    'Vista <code>v_catalogo</code> (manga + autores + géneros + tomos + calificaciones + ventas)',
    'Varios géneros, modo «todos»: <code>id_manga IN (SELECT id_manga FROM manga_genero WHERE id_genero IN (?,?,…) GROUP BY id_manga HAVING COUNT(*) = ?)</code>',
    'Modo «cualquiera»: <code>EXISTS (… id_genero IN (?,?,…))</code>; géneros excluidos: <code>NOT EXISTS (… IN (?,?,…))</code>; varios autores: <code>EXISTS</code> sobre <code>manga_autor</code>',
    'Los <code>?</code> se generan según cuántas casillas se marcaron y sus tipos van en <code>bind_param</code>: una sola consulta, sin concatenar texto del usuario',
    '<code>ORDER BY</code> con lista blanca de columnas (como <code>api/buscar.php</code>); <code>LIMIT</code>/<code>OFFSET</code> para las páginas',
    'Activar/Desactivar: <code>UPDATE manga SET activo = 1 - activo</code> por POST con token CSRF',
    'Eliminar: transacción con DELETE en 7 tablas, solo si la obra no tiene ventas',
]);

// ---------------- Formulario de filtros ----------------
$generos = filas($conexion, "SELECT g.id_genero, g.nombre, COUNT(mg.id_manga) AS obras FROM genero g LEFT JOIN manga_genero mg ON mg.id_genero = g.id_genero
                              GROUP BY g.id_genero, g.nombre ORDER BY g.nombre");
$autores = filas($conexion, "SELECT a.id_autor, a.nombre, COUNT(ma.id_manga) AS obras FROM autor a LEFT JOIN manga_autor ma ON ma.id_autor = a.id_autor
                              GROUP BY a.id_autor, a.nombre ORDER BY a.nombre");
$nomG = array_column($generos, 'nombre', 'id_genero');
$nomA = array_column($autores, 'nombre', 'id_autor');
// Los marcados primero, para verlos sin buscarlos.
usort($autores, fn($x, $y) => in_array((int)$y['id_autor'], $fA, true) <=> in_array((int)$x['id_autor'], $fA, true));

echo "<form method='GET' class='panel filtros filtros-catalogo' id='formFiltros'>
  <div class='filtros-fila'>
  <label class='campo-f'><span>Título</span><input type='search' name='titulo' value='" . e($fTitulo) . "' placeholder='p. ej. naruto'></label>
  <label class='campo-f'><span>Autor (contiene)</span><input type='search' name='autor' value='" . e($fAutor) . "' placeholder='p. ej. Fujimoto'></label>
  <label class='campo-f'><span>Estado</span><select name='estado'>";
foreach (['todas' => 'Todas', 'activas' => 'Activas', 'inactivas' => 'Inactivas', 'sin_tomos' => 'Sin tomos'] as $k => $t) {
    echo "<option value='$k'" . ($fEstado === $k ? ' selected' : '') . ">$t</option>";
}
echo "</select></label>
  <input type='hidden' name='o' value='" . e($o) . "'><input type='hidden' name='d' value='" . ($d === 'DESC' ? 'desc' : '') . "'>
  <button class='btn btn-principal' type='submit'>Buscar</button>
  <a class='btn btn-borde' href='mangas.php'>Limpiar</a>
  <a class='btn btn-borde' href='alta_manga.php' style='margin-left:auto'>+ Alta de obra</a></div>
  <div class='facetas-admin'>
  <details class='faceta-admin' id='facetaGeneros'><summary>Géneros <span class='contador'>(" . (count($fG) + count($fXg)) . ")</span>
      <span class='ayuda'>" . ($fG || $fXg ? count($fG) . ' incluidos · ' . count($fXg) . ' excluidos' : 'marca varios') . "</span></summary>
    <div class='faceta-cuerpo'>
      <div class='faceta-barra'><input type='search' class='filtro-faceta' placeholder='Filtrar géneros…' aria-label='Filtrar géneros'>
        <label class='campo-f modo'><span>Incluidos: la obra debe tener</span><select name='modo'>
          <option value='todos'" . ($fModo === 'todos' ? ' selected' : '') . ">todos los marcados</option>
          <option value='cualquiera'" . ($fModo === 'cualquiera' ? ' selected' : '') . ">cualquiera de ellos</option></select></label></div>
      <div class='lista-faceta'>";
foreach ($generos as $g) {
    $idg = (int)$g['id_genero'];
    echo "<div class='fila-faceta'><span class='nombre'>" . e($g['nombre']) . " <small>{$g['obras']}</small></span>
        <label class='inc'><input type='checkbox' name='g[]' value='$idg'" . (in_array($idg, $fG, true) ? ' checked' : '') . "> incluir</label>
        <label class='exc'><input type='checkbox' name='xg[]' value='$idg'" . (in_array($idg, $fXg, true) ? ' checked' : '') . "> sin</label></div>";
}
echo "</div><div class='botonera'><button class='btn btn-principal btn-chico' type='submit'>Aplicar</button></div></div></details>
  <details class='faceta-admin' id='facetaAutores'><summary>Autores <span class='contador'>(" . count($fA) . ")</span>
      <span class='ayuda'>" . ($fA ? 'obras de cualquiera de ellos' : 'marca varios') . "</span></summary>
    <div class='faceta-cuerpo'>
      <div class='faceta-barra'><input type='search' class='filtro-faceta' placeholder='Filtrar autores…' aria-label='Filtrar autores'></div>
      <div class='lista-faceta autores'>";
foreach ($autores as $a) {
    $ida = (int)$a['id_autor'];
    echo "<div class='fila-faceta'><label class='inc'><input type='checkbox' name='a[]' value='$ida'" . (in_array($ida, $fA, true) ? ' checked' : '') . "> "
       . e($a['nombre']) . " <small>{$a['obras']}</small></label></div>";
}
echo "</div><div class='botonera'><button class='btn btn-principal btn-chico' type='submit'>Aplicar</button></div></div></details></div>
</form>
<script>
// Filtrar las casillas por texto; marcar «incluir» quita «sin» del mismo género y al revés.
document.querySelectorAll('.faceta-admin').forEach(f => {
  const caja = f.querySelector('.filtro-faceta');
  const norm = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  caja.addEventListener('input', () => f.querySelectorAll('.fila-faceta').forEach(r => {
    r.style.display = norm(r.textContent).includes(norm(caja.value)) || r.querySelector('input:checked') ? '' : 'none';
  }));
  f.addEventListener('change', ev => {
    const fila = ev.target.closest('.fila-faceta');
    if (ev.target.checked && fila) fila.querySelectorAll('input').forEach(i => { if (i !== ev.target) i.checked = false; });
  });
});
</script>";

// Chips de los filtros activos, cada uno con su × (la misma URL sin ese filtro).
function url_sin(string $param, ?int $valor = null): string {
    $q = $_GET; unset($q['p']);
    if ($valor === null) unset($q[$param]);
    else $q[$param] = array_values(array_filter((array)($q[$param] ?? []), fn($v) => (int)$v !== $valor));
    return '?' . http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== []));
}
$chips = [];
$chip = fn(string $clase, string $texto, string $url) => "<a class='chip-admin $clase' href='" . e($url) . "' title='Quitar este filtro'>$texto <b>×</b></a>";
if ($fTitulo !== '') $chips[] = $chip('', 'Título: «' . e($fTitulo) . '»', url_sin('titulo'));
if ($fAutor !== '') $chips[] = $chip('', 'Autor contiene: «' . e($fAutor) . '»', url_sin('autor'));
foreach ($fG as $g) $chips[] = $chip('inc', '+ ' . e($nomG[$g] ?? "género $g"), url_sin('g', $g));
foreach ($fXg as $g) $chips[] = $chip('exc', '− sin ' . e($nomG[$g] ?? "género $g"), url_sin('xg', $g));
foreach ($fA as $a) $chips[] = $chip('aut', 'Autor: ' . e($nomA[$a] ?? "autor $a"), url_sin('a', $a));
if ($fEstado !== 'todas') $chips[] = $chip('', 'Estado: ' . e(['activas' => 'Activas', 'inactivas' => 'Inactivas', 'sin_tomos' => 'Sin tomos'][$fEstado]), url_sin('estado'));
if ($chips) {
    echo "<div class='chips-admin'>" . implode('', $chips)
       . (count($fG) > 1 ? "<span class='ayuda'>Géneros incluidos: " . ($fModo === 'todos' ? '<b>todos</b> los marcados' : '<b>cualquiera</b> de ellos') . "</span>" : '')
       . "<a class='enlace' href='mangas.php'>Limpiar todo</a></div>";
}

echo "<p class='cuenta-filas'><b>$total " . ($total === 1 ? 'obra' : 'obras') . "</b>"
   . ($total > POR_PAGINA ? " · mostrando " . ($desde + 1) . "–" . min($desde + POR_PAGINA, $total) : '') . "</p>";

// Encabezado que ordena: primera vez ascendente, otra vez descendente. Conserva filtros y vuelve a la página 1.
function liga_orden(string $clave, string $texto, string $o, string $d): string {
    $activo = $clave === $o;
    $nuevo = $activo && $d === 'ASC' ? 'desc' : null;
    $flecha = $activo ? " <span class='flecha'>" . ($d === 'ASC' ? '▲' : '▼') . "</span>" : '';
    return "<a href='" . e(url_con(['o' => $clave, 'd' => $nuevo, 'p' => null])) . "' title='Ordenar por " . e(mb_strtolower($texto)) . "'>" . e($texto) . "$flecha</a>";
}
function th_orden(array $ligas, string $o, string $d): string {      // [clave => texto, ...] (Título y Alta comparten columna)
    $activo = array_key_exists($o, $ligas);
    $partes = [];
    foreach ($ligas as $clave => $texto) $partes[] = liga_orden($clave, $texto, $o, $d);
    return "<th" . ($activo ? " class='orden' aria-sort='" . ($d === 'ASC' ? 'ascending' : 'descending') . "'" : '') . ">"
         . implode("<span class='y'>·</span>", $partes) . "</th>";
}
$claseTipo = fn($t) => 'tipo-' . str_replace(' ', '-', mb_strtolower((string)$t));

$volver = e(url_con([]));
echo "<div class='tabla-caja'><table class='tabla'><thead><tr><th>Portada</th>"
   . th_orden(['id' => 'ID'], $o, $d) . th_orden(['titulo' => 'Título', 'fecha' => 'Alta'], $o, $d) . "<th>Tipo / estado</th>"
   . th_orden(['autor' => 'Autores'], $o, $d) . "<th>Géneros</th><th>Tomos</th>" . th_orden(['paginas' => 'Páginas'], $o, $d)
   . th_orden(['precio' => 'Precio'], $o, $d) . th_orden(['ventas' => 'Ventas'], $o, $d)
   . th_orden(['calificacion' => 'Calif.'], $o, $d) . "<th>Activa</th><th>Acciones</th></tr></thead><tbody>";
foreach ($obras as $f) {
    $id = (int)$f['id_manga'];
    $calif = $f['calificacion_promedio'] === null ? '—' : e($f['calificacion_promedio']) . "<small class='ayuda'> ({$f['votos']})</small>";
    echo "<tr" . ($f['activo'] ? '' : " class='inactiva'") . "><td>" . html_portada($f['portada']) . "</td>
      <td class='num'>$id</td><td class='titulo'><a class='enlace' href='obra_ventas.php?id=$id' title='Ver las ventas de la obra'>" . e($f['titulo']) . "</a><small>alta " . e(substr($f['fecha_alta'] ?? '', 0, 10)) . "</small></td>
      <td class='nowrap'><span class='tipo " . $claseTipo($f['tipo']) . "'>" . e($f['tipo']) . "</span><small class='ayuda' style='display:block;margin-top:4px'>" . e($f['estado']) . "</small></td>
      <td class='lista'>" . e($f['autores'] ?? '—') . "</td><td class='lista'>" . e($f['generos'] ?? '—') . "</td>
      <td class='num'>" . ($f['volumenes'] ? $f['volumenes'] : "<span class='pastilla roja'>0</span>") . "</td><td class='num'>" . number_format($f['total_paginas']) . "</td>
      <td class='num'>{$f['precio_base_tokens']}<small class='ayuda' style='display:block'>" . e($f['nivel'] ?? 'sin nivel') . "</small></td>
      <td class='num'>{$f['ventas']}</td><td class='num'>$calif</td>
      <td>" . ($f['activo'] ? "<span class='pastilla verde'>Sí</span>" : "<span class='pastilla roja'>No</span>") . "</td>
      <td><div class='acciones-obra'>
        <a class='btn btn-borde btn-chico' href='tomos.php?id_manga=$id#paginas' title='Ver las páginas de sus tomos'>Ver</a>
        <a class='btn btn-borde btn-chico' href='editar_manga.php?id=$id'>Editar</a>
        <a class='btn btn-borde btn-chico' href='tomos.php?id_manga=$id#subir'>Tomos</a>
        <form method='POST'>" . campo_csrf() . "<input type='hidden' name='accion' value='activar'><input type='hidden' name='id' value='$id'>
          <input type='hidden' name='volver' value='$volver'><button class='btn btn-chico " . ($f['activo'] ? 'btn-borde' : 'btn-verde') . "'>"
          . ($f['activo'] ? 'Desactivar' : 'Activar') . "</button></form>"
        . ($f['ventas']
            ? "<div class='eliminar-no'><button class='btn btn-chico btn-peligro' type='button' disabled>Eliminar</button><small>Tiene {$f['ventas']} " . ($f['ventas'] == 1 ? 'venta' : 'ventas') . ": solo se puede desactivar</small></div>"
            : "<form class='eliminar' method='POST' data-confirmar='¿Eliminar «" . e($f['titulo']) . "»? Se borran sus {$f['volumenes']} tomos y " . number_format($f['total_paginas'])
              . " páginas, y sale de carritos y favoritos. No se puede deshacer.'>" . campo_csrf() . "
          <input type='hidden' name='accion' value='eliminar'><input type='hidden' name='id' value='$id'><input type='hidden' name='volver' value='$volver'>
          <button class='btn btn-chico btn-peligro btn-eliminar'>Eliminar</button></form>") . "
      </div></td></tr>";
}
if (!$obras) echo "<tr><td colspan='13'>Ninguna obra cumple los filtros.</td></tr>";
echo "</tbody></table></div>";
paginacion($total, POR_PAGINA, $pagina);
pie();
