<?php
// MangaStore — cuenta/biblioteca.php: obras compradas, con "Continuar en tomo X pág. Y" (progreso_lectura),
// Leer, Descargar PDF por tomo y la calificación del usuario. Filtro por texto en el navegador (assets/js/lista.js).
require __DIR__ . '/../inc/plantilla.php';
$u = requiere_login();
$b = base_url();

$obras = consultar("SELECT m.id_manga, m.titulo, m.tipo, m.volumenes, m.activo, COALESCE(m.portada_local, m.url_imagen) AS portada,
                           bu.fecha_adquisicion, p.numero_tomo AS tomo, p.numero_pagina AS pagina, c.valor AS calificacion,
                           (SELECT COALESCE(SUM(t.total_paginas), 0) FROM tomo t WHERE t.id_manga = m.id_manga) AS paginas,
                           (SELECT GROUP_CONCAT(a.nombre ORDER BY a.nombre SEPARATOR '; ') FROM manga_autor ma
                              JOIN autor a ON a.id_autor = ma.id_autor WHERE ma.id_manga = m.id_manga) AS autores
                      FROM biblioteca_usuario bu
                      JOIN manga m ON m.id_manga = bu.id_manga
                      LEFT JOIN progreso_lectura p ON p.id_usuario = bu.id_usuario AND p.id_manga = bu.id_manga
                      LEFT JOIN calificacion c     ON c.id_usuario = bu.id_usuario AND c.id_manga = bu.id_manga
                     WHERE bu.id_usuario = ?
                     ORDER BY COALESCE(p.fecha, bu.fecha_adquisicion) DESC", 'i', $u['id']);
$tomos = [];
foreach (consultar("SELECT t.id_manga, t.numero_tomo, t.total_paginas FROM tomo t
                      JOIN biblioteca_usuario bu ON bu.id_manga = t.id_manga
                     WHERE bu.id_usuario = ? ORDER BY t.id_manga, t.numero_tomo", 'i', $u['id']) as $t) {
    $tomos[$t['id_manga']][] = $t;
}

pagina_inicio('Mi biblioteca', 'biblioteca');
?>
    <div class="seccion-cabeza pagina-cabeza"><h1 class="titulo-pagina">Mi biblioteca</h1>
      <small><span id="cuentaLista"><?= count($obras) ?></span> <?= count($obras) === 1 ? 'obra' : 'obras' ?></small></div>
<?php if ($obras): ?>
    <div class="campo filtro-pagina">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      <input type="search" id="filtroLista" placeholder="Filtrar por título o autor…" aria-label="Filtrar mi biblioteca" autocomplete="off">
    </div>
    <div class="lista-obras" id="lista">
<?php foreach ($obras as $o): $id = (int)$o['id_manga']; $autores = implode(', ', array_map('nombre_autor', explode('; ', (string)$o['autores']))); ?>
      <div class="fila-obra" data-buscar="<?= e(mb_strtolower($o['titulo'] . ' ' . $autores)) ?>">
        <a class="mini-portada" href="<?= $b ?>obra.php?id=<?= $id ?>"><?= portada_html($o['portada']) ?></a>
        <div class="datos">
          <a class="titulo" href="<?= $b ?>obra.php?id=<?= $id ?>"><?= e($o['titulo']) ?></a>
          <small><span class="tipo <?= clase_tipo($o['tipo']) ?>"><?= e($o['tipo']) ?></span> <?= e($autores) ?> ·
            <?= (int)$o['volumenes'] ?> <?= $o['volumenes'] == 1 ? 'tomo' : 'tomos' ?> · <?= number_format($o['paginas']) ?> páginas</small>
          <small>Comprada el <?= fecha_corta($o['fecha_adquisicion'], false) ?> ·
            <?= $o['calificacion'] !== null ? 'Tu calificación: <b>' . (int)$o['calificacion'] . '</b> de 5' : '<a href="' . $b . 'obra.php?id=' . $id . '">Calificar</a>' ?></small>
        </div>
        <div class="botones">
          <a class="btn btn-principal btn-chico" href="<?= $b ?>lector/leer.php?m=<?= $id ?><?= $o['tomo'] ? '&amp;t=' . (int)$o['tomo'] : '' ?>">
            <?= $o['tomo'] ? 'Continuar · tomo ' . (int)$o['tomo'] . ', pág. ' . (int)$o['pagina'] : 'Leer' ?></a>
          <details class="descargas">
            <summary class="btn btn-borde btn-chico">Descargar PDF ▾</summary>
            <div class="descargas-lista">
<?php foreach ($tomos[$id] ?? [] as $t): ?>
              <a href="<?= $b ?>lector/pdf_tomo.php?m=<?= $id ?>&amp;t=<?= (int)$t['numero_tomo'] ?>" download>Tomo <?= (int)$t['numero_tomo'] ?> <small>(<?= (int)$t['total_paginas'] ?> pág.)</small></a>
<?php endforeach; ?>
            </div>
          </details>
        </div>
      </div>
<?php endforeach; ?>
    </div>
    <div class="vacio oculto" id="sinCoincidencias"><b>Nada con ese texto</b>Ninguna obra de tu biblioteca coincide.</div>
<?php else: ?>
    <div class="vacio"><img src="<?= $b ?>assets/mascota/chibi_nada.svg" alt=""><b>Tu biblioteca está vacía</b>
      Aquí aparecen las obras que compras: se quedan contigo para leerlas y descargarlas cuando quieras.
      <div class="acciones centro"><a class="btn btn-principal" href="<?= $b ?>index.php">Ir a la tienda</a></div></div>
<?php endif; ?>
<?php pagina_fin(['lista.js']);
