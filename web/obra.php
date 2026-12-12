<?php
// MangaStore — obra.php?id=: ficha de una obra.
// Cualquiera la puede ver. Con sesión: agregar al carrito / favorito; si ya es suya: leer, descargar el PDF
// de cada tomo y calificar (0 a 5). Las acciones van por fetch a la API (assets/js/obra.js).
require __DIR__ . '/inc/plantilla.php';

$id = (int)($_GET['id'] ?? 0);
$u = usuario_actual();
$uid = $u['id'] ?? 0;

$m = consultar_una("SELECT v.*, m.sinopsis,
                           fn_puede_descargar(?, v.id_manga) AS comprada,
                           EXISTS (SELECT 1 FROM favorito f WHERE f.id_usuario = ? AND f.id_manga = v.id_manga) AS favorita,
                           EXISTS (SELECT 1 FROM carrito c WHERE c.id_usuario = ? AND c.id_manga = v.id_manga) AS en_carrito,
                           (SELECT c.valor FROM calificacion c WHERE c.id_usuario = ? AND c.id_manga = v.id_manga) AS mi_calificacion
                      FROM v_catalogo v JOIN manga m ON m.id_manga = v.id_manga
                     WHERE v.id_manga = ?", 'iiiii', $uid, $uid, $uid, $uid, $id);
// Una obra desactivada o sin tomos no se muestra en la tienda; solo la ve quien ya la compró (o el administrador).
$visible = $m && (($m['activo'] && $m['volumenes'] > 0) || $m['comprada'] || ($u && $u['admin']));
if (!$visible) pagina_error(404, 'Esa obra no está en la tienda', 'No existe una obra con ese identificador, o ya no está disponible.');

$autores = consultar("SELECT a.id_autor, a.nombre FROM manga_autor ma JOIN autor a ON a.id_autor = ma.id_autor
                       WHERE ma.id_manga = ? ORDER BY a.nombre", 'i', $id);
$generos = consultar("SELECT g.id_genero, g.nombre FROM manga_genero mg JOIN genero g ON g.id_genero = mg.id_genero
                       WHERE mg.id_manga = ? ORDER BY g.nombre", 'i', $id);
$tomos   = consultar("SELECT numero_tomo, total_paginas FROM tomo WHERE id_manga = ? ORDER BY numero_tomo", 'i', $id);
$progreso = $m['comprada'] ? consultar_una("SELECT numero_tomo, numero_pagina FROM progreso_lectura WHERE id_usuario = ? AND id_manga = ?", 'ii', $uid, $id) : null;

$b = base_url();
$enVenta = $m['activo'] && $m['volumenes'] > 0;
pagina_inicio($m['titulo'], 'tienda');
?>
    <nav class="migas" aria-label="Ruta"><a href="<?= $b ?>index.php">Tienda</a> › <span><?= e($m['titulo']) ?></span></nav>

    <article class="ficha" data-obra="<?= $id ?>">
      <div class="ficha-portada"><?= portada_html($m['portada'], 'Portada de ' . $m['titulo']) ?></div>

      <div class="ficha-cuerpo">
        <div class="sobretitulo"><span class="tipo <?= clase_tipo($m['tipo']) ?>"><?= e($m['tipo']) ?></span> <?= e($m['estado']) ?></div>
        <h1><?= e($m['titulo']) ?></h1>

        <p class="ficha-linea"><span class="rotulo">Autores</span>
<?php foreach ($autores as $a): ?>
          <a class="chip-enlace" href="<?= $b ?>index.php?a=<?= (int)$a['id_autor'] ?>" title="Ver más obras de este autor"><?= e(nombre_autor($a['nombre'])) ?></a>
<?php endforeach; if (!$autores) echo '—'; ?>
        </p>
        <p class="ficha-linea"><span class="rotulo">Géneros</span>
<?php foreach ($generos as $g): ?>
          <a class="chip-enlace" href="<?= $b ?>index.php?g=<?= (int)$g['id_genero'] ?>" title="Ver más obras de este género"><?= e($g['nombre']) ?></a>
<?php endforeach; if (!$generos) echo '—'; ?>
        </p>

        <div class="ficha-datos">
          <div><b><?= (int)$m['volumenes'] ?></b><span><?= $m['volumenes'] == 1 ? 'tomo' : 'tomos' ?></span></div>
          <div><b><?= number_format($m['total_paginas']) ?></b><span>páginas</span></div>
          <div><b><?= e($m['nivel'] ?? '—') ?></b><span>nivel por extensión</span></div>
          <div class="acento"><b><?= (int)$m['precio_base_tokens'] ?><i class="tk"></i></b><span>tokens (obra completa)</span></div>
          <div><b><?= $m['puntaje'] > 0 ? number_format($m['puntaje'], 2) : '—' ?></b><span>puntaje MyAnimeList (0–10)</span></div>
          <div><b id="promedio"><?= $m['calificacion_promedio'] !== null ? e($m['calificacion_promedio']) : '—' ?></b>
               <span>calificación de lectores (0–5) · <span id="votos"><?= (int)$m['votos'] ?></span> <?= $m['votos'] == 1 ? 'voto' : 'votos' ?></span></div>
        </div>

        <div class="acciones" id="acciones">
<?php if ($m['comprada']): ?>
          <span class="marca mia fija">✔ En tu biblioteca</span>
          <a class="btn btn-principal" href="<?= $b ?>lector/leer.php?m=<?= $id ?><?= $progreso ? '&t=' . (int)$progreso['numero_tomo'] : '' ?>">
            <?= $progreso ? 'Continuar · tomo ' . (int)$progreso['numero_tomo'] . ', pág. ' . (int)$progreso['numero_pagina'] : 'Leer' ?></a>
<?php elseif (!$enVenta): ?>
          <span class="marca fija">No está a la venta</span>
<?php else: ?>
          <button class="btn btn-principal<?= $m['en_carrito'] ? ' oculto' : '' ?>" id="btnAgregar" data-carrito="<?= $id ?>">Agregar al carrito · <?= (int)$m['precio_base_tokens'] ?><i class="tk"></i></button>
          <a class="btn btn-principal<?= $m['en_carrito'] ? '' : ' oculto' ?>" id="btnVerCarrito" href="<?= $b ?>cuenta/carrito.php">En el carrito · ir a comprar</a>
          <button class="btn btn-borde" id="btnFavorito" data-favorito="<?= $id ?>" aria-pressed="<?= $m['favorita'] ? 'true' : 'false' ?>"><?= $m['favorita'] ? '♥ En favoritos' : '♡ Favorito' ?></button>
<?php endif; ?>
        </div>
<?php if (!$u && $enVenta): ?>
        <p class="ayuda">Para comprar necesitas <a href="<?= $b ?>cuenta/acceso.php?volver=<?= urlencode("obra.php?id=$id") ?>">iniciar sesión</a>. Se paga con tokens.</p>
<?php endif; ?>

        <h2 class="titulo-seccion">Sinopsis</h2>
        <p class="ficha-sinopsis"><?= $m['sinopsis'] ? nl2br(e($m['sinopsis'])) : 'Sin sinopsis.' ?></p>

<?php if ($m['comprada']): ?>
        <h2 class="titulo-seccion">Tu calificación</h2>
        <div class="calificador" id="calificador" role="radiogroup" aria-label="Calificación de 0 a 5">
<?php for ($v = 0; $v <= 5; $v++): ?>
          <button role="radio" aria-checked="<?= $m['mi_calificacion'] !== null && (int)$m['mi_calificacion'] === $v ? 'true' : 'false' ?>" data-valor="<?= $v ?>"><?= $v ?></button>
<?php endfor; ?>
          <span class="ayuda" id="textoCalificacion"><?= $m['mi_calificacion'] !== null ? 'Tu calificación: ' . (int)$m['mi_calificacion'] . ' de 5. Puedes cambiarla.' : 'Elige un número de 0 (no me gustó) a 5 (excelente).' ?></span>
        </div>
<?php endif; ?>

        <h2 class="titulo-seccion">Tomos</h2>
        <div class="tabla-caja">
          <table class="tabla-usuario">
            <thead><tr><th>Tomo</th><th>Páginas</th><?= $m['comprada'] ? '<th>Leer</th><th>Descargar</th>' : '<th></th>' ?></tr></thead>
            <tbody>
<?php foreach ($tomos as $t): $n = (int)$t['numero_tomo']; ?>
              <tr><td>Tomo <?= $n ?></td><td class="num"><?= (int)$t['total_paginas'] ?></td>
<?php if ($m['comprada']): ?>
                <td><a class="btn btn-borde btn-chico" href="<?= $b ?>lector/leer.php?m=<?= $id ?>&amp;t=<?= $n ?>">Leer</a></td>
                <td><a class="btn btn-borde btn-chico" href="<?= $b ?>lector/pdf_tomo.php?m=<?= $id ?>&amp;t=<?= $n ?>" download>Descargar PDF</a></td>
<?php else: ?>
                <td class="ayuda">Se lee y se descarga al comprar la obra</td>
<?php endif; ?>
              </tr>
<?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </article>
<?php pagina_fin(['obra.js']);
