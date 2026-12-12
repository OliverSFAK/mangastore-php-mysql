<?php
// MangaStore — cuenta/carrito.php: obras en el carrito, total, saldo actual y saldo después de comprar.
// "Comprar" llama a api/comprar.php → CALL sp_comprar_carrito (todo o nada). La página se pinta con
// los datos de api/carrito.php (assets/js/carrito.js), así se actualiza al quitar una obra sin recargar.
require __DIR__ . '/../inc/plantilla.php';
$u = requiere_login();
$b = base_url();
pagina_inicio('Carrito');
?>
    <div class="seccion-cabeza pagina-cabeza"><h1 class="titulo-pagina">Carrito</h1><small id="cuentaObras"></small></div>

    <div class="dos-columnas" id="vistaCarrito">
      <section>
        <div class="lista-obras" id="listaCarrito"><p class="ayuda">Cargando…</p></div>
        <div class="vacio oculto" id="carritoVacio"><img src="<?= $b ?>assets/mascota/chibi_nada.svg" alt=""><b>Tu carrito está vacío</b>
          Busca una obra en la tienda y pulsa «Agregar al carrito».
          <div class="acciones centro"><a class="btn btn-principal" href="<?= $b ?>index.php">Ir a la tienda</a></div></div>
      </section>

      <aside class="resumen" id="resumen" aria-label="Resumen de la compra">
        <h2 class="titulo-seccion">Resumen</h2>
        <dl>
          <dt>Obras</dt><dd id="resObras">0</dd>
          <dt>Total</dt><dd><span id="resTotal">0</span><i class="tk"></i></dd>
          <dt>Tu saldo</dt><dd><span id="resSaldo"><?= $u['saldo'] ?></span><i class="tk"></i></dd>
          <dt>Saldo después</dt><dd id="resDespuesCaja"><span id="resDespues">0</span><i class="tk"></i></dd>
        </dl>
        <div class="mensaje oculto" id="mensaje" role="alert"></div>
        <button class="btn btn-principal ancho" id="btnComprar" disabled>Comprar con tokens</button>
        <a class="btn btn-borde ancho oculto" id="btnTokens" href="<?= $b ?>cuenta/tokens.php">Comprar tokens</a>
        <p class="ayuda">Se compra la obra completa (todos sus tomos). La compra es todo o nada: si falta saldo no se cobra nada.</p>
      </aside>
    </div>

    <section class="compra-ok oculto" id="compraOk" aria-live="polite">
      <div class="palomita">✔</div>
      <h2>¡Compra realizada!</h2>
      <p>Venta <b id="okVenta"></b> · <span id="okFecha"></span></p>
      <div class="tabla-caja"><table class="tabla-usuario"><thead><tr><th>Obra</th><th>Tokens</th></tr></thead><tbody id="okObras"></tbody>
        <tfoot><tr><th>Total</th><th class="num"><span id="okTotal"></span><i class="tk"></i></th></tr></tfoot></table></div>
      <p>Tu saldo ahora: <b><span id="okSaldo"></span><i class="tk"></i></b></p>
      <div class="acciones centro"><a class="btn btn-principal" href="<?= $b ?>cuenta/biblioteca.php">Ir a mi biblioteca</a>
        <a class="btn btn-borde" id="okRecibo" href="<?= $b ?>cuenta/index.php#compras">Ver recibo</a>
        <a class="btn btn-borde" href="<?= $b ?>index.php">Seguir en la tienda</a></div>
    </section>
<?php pagina_fin(['carrito.js']);
