<?php
// MangaStore — cuenta/favoritos.php: obras marcadas como favoritas (la lista de "quiero comprar"),
// con "Agregar al carrito" y "Quitar". Las acciones van por fetch (assets/js/lista.js).
require __DIR__ . '/../inc/plantilla.php';
$u = requiere_login();
$b = base_url();

$obras = consultar("SELECT m.id_manga, m.titulo, m.tipo, m.volumenes, m.activo, m.precio_base_tokens AS precio,
                           COALESCE(m.portada_local, m.url_imagen) AS portada, f.fecha,
                           EXISTS (SELECT 1 FROM carrito c WHERE c.id_usuario = f.id_usuario AND c.id_manga = f.id_manga) AS en_carrito,
                           (SELECT GROUP_CONCAT(a.nombre ORDER BY a.nombre SEPARATOR '; ') FROM manga_autor ma
                              JOIN autor a ON a.id_autor = ma.id_autor WHERE ma.id_manga = m.id_manga) AS autores
                      FROM favorito f JOIN manga m ON m.id_manga = f.id_manga
                     WHERE f.id_usuario = ? ORDER BY f.fecha DESC", 'i', $u['id']);

pagina_inicio('Mis favoritos', 'favoritos');
?>
    <div class="seccion-cabeza pagina-cabeza"><h1 class="titulo-pagina">Mis favoritos</h1>
      <small><span id="cuentaLista"><?= count($obras) ?></span> <?= count($obras) === 1 ? 'obra' : 'obras' ?></small></div>
    <div class="lista-obras" id="lista">
<?php foreach ($obras as $o): $id = (int)$o['id_manga']; $enVenta = $o['activo'] && $o['volumenes'] > 0;
      $autores = implode(', ', array_map('nombre_autor', explode('; ', (string)$o['autores']))); ?>
      <div class="fila-obra" data-fila="<?= $id ?>">
        <a class="mini-portada" href="<?= $b ?>obra.php?id=<?= $id ?>"><?= portada_html($o['portada']) ?></a>
        <div class="datos">
          <a class="titulo" href="<?= $b ?>obra.php?id=<?= $id ?>"><?= e($o['titulo']) ?></a>
          <small><span class="tipo <?= clase_tipo($o['tipo']) ?>"><?= e($o['tipo']) ?></span> <?= e($autores) ?> · <?= (int)$o['volumenes'] ?> <?= $o['volumenes'] == 1 ? 'tomo' : 'tomos' ?></small>
          <small>Favorita desde el <?= fecha_corta($o['fecha'], false) ?></small>
        </div>
        <span class="precio"><?= (int)$o['precio'] ?><i class="tk"></i></span>
        <div class="botones">
<?php if (!$enVenta): ?>
          <span class="marca fija">No está a la venta</span>
<?php elseif ($o['en_carrito']): ?>
          <a class="btn btn-principal btn-chico" href="<?= $b ?>cuenta/carrito.php">En el carrito</a>
<?php else: ?>
          <button class="btn btn-principal btn-chico" data-carrito="<?= $id ?>">Agregar al carrito</button>
<?php endif; ?>
          <button class="btn btn-borde btn-chico" data-quitar-favorito="<?= $id ?>" aria-label="Quitar <?= e($o['titulo']) ?> de favoritos">Quitar</button>
        </div>
      </div>
<?php endforeach; ?>
    </div>
    <div class="vacio<?= $obras ? ' oculto' : '' ?>" id="listaVacia"><img src="<?= $b ?>assets/mascota/chibi_nada.svg" alt=""><b>No tienes favoritos</b>
      En la tienda, pulsa el corazón ♡ de una obra para guardarla aquí y comprarla después.
      <div class="acciones centro"><a class="btn btn-principal" href="<?= $b ?>index.php">Ir a la tienda</a></div></div>
<?php pagina_fin(['lista.js']);
