<?php
// MangaStore — api/catalogo.php
// Devuelve en JSON el catálogo visible con los índices de géneros y autores.
// Visible = activa Y con al menos un tomo (una obra recién dada de alta, sin tomos, solo se ve en el admin).
// La página lo carga una vez y con eso arma tarjetas, sugerencias y filtros en memoria.
// Misma forma que datos/catalogo.json (la maqueta).
require __DIR__ . '/../config/conexion.php';

$sql = "SELECT m.id_manga AS id, m.titulo, m.tipo, m.estado, m.puntaje, m.precio_base_tokens AS precio,
               m.volumenes, COALESCE(m.portada_local, m.url_imagen) AS portada,
               DATE(m.fecha_alta) AS fecha_alta, m.sinopsis,
               (SELECT COALESCE(SUM(t.total_paginas), 0) FROM tomo t WHERE t.id_manga = m.id_manga) AS paginas,
               (SELECT COUNT(*) FROM detalle_venta d WHERE d.id_manga = m.id_manga) AS ventas,
               (SELECT ROUND(AVG(c.valor), 1) FROM calificacion c WHERE c.id_manga = m.id_manga) AS calificacion,
               (SELECT COUNT(*) FROM calificacion c WHERE c.id_manga = m.id_manga) AS votos,
               (SELECT GROUP_CONCAT(ma.id_autor)  FROM manga_autor ma  WHERE ma.id_manga = m.id_manga) AS autores,
               (SELECT GROUP_CONCAT(mg.id_genero) FROM manga_genero mg WHERE mg.id_manga = m.id_manga) AS generos
          FROM manga m
         WHERE m.activo = 1 AND m.volumenes > 0
         ORDER BY m.titulo";
$res = $conexion->query($sql);
if (!$res) responder(['ok' => false, 'error' => 'No se pudo leer el catálogo'], 500);

$niveles = [];
foreach ($conexion->query("SELECT nombre, tokens FROM nivel_precio ORDER BY tokens") as $n) {
    $niveles[] = ['nombre' => $n['nombre'], 'tokens' => (int)$n['tokens']];
}
$nombreNivel = array_column($niveles, 'nombre', 'tokens');

$mangas = [];
while ($f = $res->fetch_assoc()) {
    $sinopsis = (string)$f['sinopsis'];
    // Solo rutas locales (assets/...) o URLs http(s); lo demás (p. ej. un data:image cortado) se manda vacío.
    $portada = (string)$f['portada'];
    if (!preg_match('~^(assets/|https?://)~i', $portada)) $portada = '';
    if (mb_strlen($sinopsis) > 420) $sinopsis = mb_substr($sinopsis, 0, 420) . '…';
    $mangas[] = [
        'id' => (int)$f['id'], 'titulo' => $f['titulo'], 'tipo' => $f['tipo'], 'estado' => $f['estado'],
        'puntaje' => (float)$f['puntaje'], 'precio' => (int)$f['precio'],
        'nivel' => $nombreNivel[(int)$f['precio']] ?? '', 'paginas' => (int)$f['paginas'],
        'volumenes' => (int)$f['volumenes'], 'portada' => $portada, 'fecha_alta' => $f['fecha_alta'],
        'ventas' => (int)$f['ventas'],
        'calificacion' => $f['calificacion'] === null ? null : (float)$f['calificacion'], 'votos' => (int)$f['votos'],
        'autores' => lista_enteros((string)$f['autores']), 'generos' => lista_enteros((string)$f['generos']),
        'sinopsis' => $sinopsis,
    ];
}

$generos = [];
foreach ($conexion->query("SELECT id_genero, nombre FROM genero ORDER BY nombre") as $g) {
    $generos[] = ['id' => (int)$g['id_genero'], 'nombre' => $g['nombre']];
}
// Solo autores con al menos una obra visible (activa y con tomos). "Apellido, Nombre" se muestra como "Nombre Apellido".
$autores = [];
$sqlAutores = "SELECT a.id_autor, a.nombre FROM autor a
                WHERE EXISTS (SELECT 1 FROM manga_autor ma JOIN manga m ON m.id_manga = ma.id_manga
                               WHERE ma.id_autor = a.id_autor AND m.activo = 1 AND m.volumenes > 0)
                ORDER BY a.nombre";
foreach ($conexion->query($sqlAutores) as $a) {
    $partes = array_map('trim', explode(',', $a['nombre'], 2));
    $autores[] = ['id' => (int)$a['id_autor'], 'nombre' => $a['nombre'],
                  'mostrar' => count($partes) === 2 ? $partes[1] . ' ' . $partes[0] : $a['nombre']];
}
$conexion->close();
responder(['generos' => $generos, 'autores' => $autores, 'niveles' => $niveles, 'mangas' => $mangas]);
