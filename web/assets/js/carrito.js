// MangaStore — carrito.js: pinta el carrito (GET api/carrito.php), quita obras y compra (POST api/comprar.php).
(async () => {
  const $ = id => document.getElementById(id), e = MS.esc;

  function mensaje(texto, ok = false) {
    $('mensaje').textContent = texto;
    $('mensaje').className = 'mensaje ' + (texto ? (ok ? 'ok' : 'error') : 'oculto');
  }

  function pintar(c) {
    const n = c.obras.length, falta = c.total - c.saldo;
    $('cuentaObras').textContent = n === 1 ? '1 obra' : n + ' obras';
    $('listaCarrito').innerHTML = c.obras.map(o => `
      <div class="fila-obra${o.activo ? '' : ' inactiva'}">
        <a class="mini-portada" href="${MS.BASE}obra.php?id=${o.id}">${MS.imgPortada(o.portada)}</a>
        <div class="datos"><a class="titulo" href="${MS.BASE}obra.php?id=${o.id}">${e(o.titulo)}</a>
          <small><span class="tipo ${MS.claseTipo(o.tipo)}">${e(o.tipo)}</span> ${o.volumenes} ${o.volumenes === 1 ? 'tomo' : 'tomos'} · nivel ${e(o.nivel || '—')}
          ${o.activo ? '' : ' · <b class="rojo">ya no está a la venta: quítala para poder comprar</b>'}</small></div>
        <span class="precio">${o.precio}<i class="tk"></i></span>
        <button class="btn btn-borde btn-chico" data-quitar="${o.id}" aria-label="Quitar ${e(o.titulo)} del carrito">Quitar</button>
      </div>`).join('');
    $('carritoVacio').classList.toggle('oculto', n > 0);
    $('resumen').classList.toggle('oculto', n === 0);
    $('resObras').textContent = n;
    $('resTotal').textContent = c.total;
    $('resSaldo').textContent = c.saldo;
    $('resDespues').textContent = c.saldo_despues;
    $('resDespuesCaja').classList.toggle('rojo', falta > 0);
    $('btnComprar').disabled = n === 0;
    $('btnTokens').classList.toggle('oculto', falta <= 0);
    mensaje(falta > 0 ? `Te faltan ${falta} tokens para esta compra. Compra tokens o quita alguna obra.` : '');
  }

  async function cargar() {
    const c = await MS.api('carrito.php');
    if (c.ok) pintar(c); else if (!c.login) mensaje(c.error);
  }

  $('listaCarrito').addEventListener('click', async ev => {
    const b = ev.target.closest('[data-quitar]');
    if (!b) return;
    const r = await MS.quitarCarrito(Number(b.dataset.quitar));
    if (r.ok) cargar();
  });

  $('btnComprar').addEventListener('click', async () => {
    $('btnComprar').disabled = true;
    const r = await MS.api('comprar.php', {});
    if (r.login) return;
    if (!r.ok) {                                   // p. ej. "Saldo insuficiente": el mensaje viene del procedimiento
      await cargar();
      mensaje(r.error + (r.sin_saldo ? '. No se cobró nada: compra tokens o quita alguna obra.' : ''));
      $('btnTokens').classList.toggle('oculto', !r.sin_saldo);
      return;
    }
    $('vistaCarrito').classList.add('oculto');
    $('cuentaObras').textContent = '';
    $('okVenta').textContent = '#' + r.id_venta;
    $('okFecha').textContent = r.fecha;
    $('okObras').innerHTML = r.obras.map(o => `<tr><td><a href="${MS.BASE}obra.php?id=${o.id}">${e(o.titulo)}</a></td><td class="num">${o.precio}</td></tr>`).join('');
    $('okTotal').textContent = r.total;
    $('okSaldo').textContent = r.saldo;
    $('okRecibo').href = `${MS.BASE}recibo.php?venta=${encodeURIComponent(r.id_venta)}`;
    $('compraOk').classList.remove('oculto');
    MS.aviso('Compra realizada. Las obras ya están en tu biblioteca.');
  });

  cargar();
})();
