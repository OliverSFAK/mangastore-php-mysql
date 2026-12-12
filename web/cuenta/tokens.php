<?php
// MangaStore — cuenta/tokens.php: tienda de tokens.
//   1. Paquetes activos (GET api/paquetes.php).
//   2. Al elegir uno: pantalla "Pago de demostración" (NO se pide ni se guarda ningún dato bancario).
//   3. Confirmar → POST api/comprar_paquete.php → CALL sp_comprar_paquete → referencia DEMO-xxxxxx y saldo nuevo.
//   Abajo: canjear un código promocional → POST api/canjear.php → CALL sp_canjear_codigo.
require __DIR__ . '/../inc/plantilla.php';
$u = requiere_login();
$b = base_url();
pagina_inicio('Comprar tokens');
?>
    <div class="seccion-cabeza pagina-cabeza"><h1 class="titulo-pagina">Comprar tokens</h1>
      <small>Tu saldo: <b><span data-saldo><?= $u['saldo'] ?></span><i class="tk"></i></b></small></div>
    <p class="sub">Los tokens son la moneda de MangaStore: con ellos compras obras completas (3, 5 u 8 tokens según su extensión).</p>

    <section id="pasoPaquetes">
      <div class="paquetes" id="paquetes"><p class="ayuda">Cargando paquetes…</p></div>
    </section>

    <section class="pago oculto" id="pasoPago" aria-live="polite">
      <div class="pago-caja">
        <div class="aviso-demo" role="note"><b>Pago de demostración.</b> Esta pantalla simula el cobro para el proyecto escolar:
          <b>no se pide ni se guarda ningún dato bancario</b> y no se cobra dinero real.</div>
        <h2 class="titulo-seccion">Resumen del pago</h2>
        <dl>
          <dt>Paquete</dt><dd id="pagoNombre"></dd>
          <dt>Tokens</dt><dd><span id="pagoTokens"></span><i class="tk"></i></dd>
          <dt>Total a pagar (simulado)</dt><dd id="pagoPrecio"></dd>
          <dt>Saldo después</dt><dd><span id="pagoDespues"></span><i class="tk"></i></dd>
        </dl>
        <div class="mensaje oculto" id="mensajePago" role="alert"></div>
        <div class="acciones"><button class="btn btn-principal" id="btnConfirmar">Confirmar pago de demostración</button>
          <button class="btn btn-borde" id="btnCancelar">Elegir otro paquete</button></div>
      </div>
    </section>

    <section class="compra-ok oculto" id="pasoListo" aria-live="polite">
      <div class="palomita">✔</div>
      <h2>¡Tokens agregados!</h2>
      <p>Referencia <b id="okReferencia"></b> · <span id="okPaquete"></span></p>
      <p><b>+<span id="okTokens"></span><i class="tk"></i></b> · pago simulado de <span id="okMonto"></span></p>
      <p>Tu saldo ahora: <b><span id="okSaldo"></span><i class="tk"></i></b></p>
      <div class="acciones centro"><a class="btn btn-principal" href="<?= $b ?>index.php">Ir a la tienda</a>
        <a class="btn btn-borde" id="okRecibo" href="<?= $b ?>cuenta/index.php#paquetes">Ver recibo</a>
        <a class="btn btn-borde" href="<?= $b ?>cuenta/carrito.php">Ver mi carrito</a>
        <a class="btn btn-borde" href="<?= $b ?>cuenta/index.php#historial">Ver mi historial</a></div>
    </section>

    <section class="seccion canje">
      <h2 class="titulo-seccion">Canjear un código</h2>
      <p class="sub">Si tienes un código promocional (MS-XXXX-XXXX-XXXX), escríbelo aquí. Cada código sirve una sola vez.</p>
      <form class="formulario en-linea" id="formCanje" novalidate>
        <label><span>Código</span><input type="text" name="codigo" maxlength="50" placeholder="MS-XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" required></label>
        <button class="btn btn-principal" type="submit">Canjear</button>
      </form>
      <div class="mensaje oculto" id="mensajeCanje" role="alert"></div>
    </section>
<?php pagina_fin(['tokens.js']);
