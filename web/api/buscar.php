<?php
// MangaStore — api/buscar.php
// La misma búsqueda por facetas que hace buscador.js en memoria, pero resuelta por la base de datos.
// Parámetros GET (los mismos de la URL de la página):
//   q  texto en el título            t  tipos (coma)          e  estados (coma)
//   g  géneros incluidos: TODOS      xg géneros excluidos: NINGUNO
//   a  autores incluidos: CUALQUIERA xa autores excluidos: NINGUNO
//   o  orden: titulo | recientes | vendidos | puntaje | precio
// Responde { ok, total, ids: [id_manga en orden] }. Todo va con consultas preparadas.
require __DIR__ . '/../config/conexion.php';

$q  = trim($_GET['q'] ?? '');
$g  = lista_enteros($_GET['g'] ?? '');   $xg = lista_enteros($_GET['xg'] ?? '');
$a  = lista_enteros($_GET['a'] ?? '');   $xa = lista_enteros($_GET['xa'] ?? '');
$t  = array_values(array_filter(array_map('trim', explode(',', $_GET['t'] ?? ''))));
$e  = array_values(array_filter(array_map('trim', explode(',', $_GET['e'] ?? ''))));
$ordenes = [
    'titulo'    => 'm.titulo',
    'recientes' => 'm.fecha_alta DESC, m.titulo',
    'vendidos'  => '(SELECT COUNT(*) FROM detalle_venta d WHERE d.id_manga = m.id_manga) DESC, m.puntaje DESC',
    'puntaje'   => 'm.puntaje DESC, m.titulo',
    'precio'    => 'm.precio_base_tokens, m.puntaje DESC',
];
$orden = $ordenes[$_GET['o'] ?? 'titulo'] ?? $ordenes['titulo'];   // lista blanca: nunca se concatena texto del usuario

$donde = ['m.activo = 1', 'm.volumenes > 0'];  $tipos = '';  $valores = [];   // visibles: lo mismo que api/catalogo.php
$marcas = fn(array $lista) => implode(',', array_fill(0, count($lista), '?'));
$agregar = function (string $condicion, string $tipo, array $lista) use (&$donde, &$tipos, &$valores) {
    $donde[] = $condicion;  $tipos .= str_repeat($tipo, count($lista));  array_push($valores, ...$lista);
};

if ($q !== '') $agregar("m.titulo LIKE CONCAT('%', ?, '%')", 's', [$q]);
if ($t) $agregar('m.tipo IN (' . $marcas($t) . ')', 's', $t);
if ($e) $agregar('m.estado IN (' . $marcas($e) . ')', 's', $e);
if ($g) {   // debe tener TODOS los géneros incluidos: se cuentan y deben ser tantos como se pidieron
    $agregar('(SELECT COUNT(*) FROM manga_genero mg WHERE mg.id_manga = m.id_manga AND mg.id_genero IN ('
             . $marcas($g) . ')) = ' . count($g), 'i', $g);
}
if ($xg) $agregar('NOT EXISTS (SELECT 1 FROM manga_genero mg WHERE mg.id_manga = m.id_manga AND mg.id_genero IN (' . $marcas($xg) . '))', 'i', $xg);
if ($a)  $agregar('EXISTS (SELECT 1 FROM manga_autor ma WHERE ma.id_manga = m.id_manga AND ma.id_autor IN (' . $marcas($a) . '))', 'i', $a);
if ($xa) $agregar('NOT EXISTS (SELECT 1 FROM manga_autor ma WHERE ma.id_manga = m.id_manga AND ma.id_autor IN (' . $marcas($xa) . '))', 'i', $xa);

$sql = 'SELECT m.id_manga FROM manga m WHERE ' . implode(' AND ', $donde) . ' ORDER BY ' . $orden;
$stmt = $conexion->prepare($sql);
if (!$stmt) responder(['ok' => false, 'error' => 'Consulta inválida'], 500);
if ($valores) $stmt->bind_param($tipos, ...$valores);
$stmt->execute();
$ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id_manga'));
$stmt->close();  $conexion->close();
responder(['ok' => true, 'total' => count($ids), 'ids' => $ids]);
