// MangaStore — tokens.js: paquetes → pago de demostración → referencia; y canje de códigos.
(async () => {
  const $ = id => document.getElementById(id), e = MS.esc;
  const pesos = n => '$' + Number(n).toFixed(2) + ' MXN';
  let paquetes = [], elegido = null;

  const paso = id => ['pasoPaquetes', 'pasoPago', 'pasoListo'].forEach(p => $(p).classList.toggle('oculto', p !== id));
  function mensaje(caja, texto, ok = false) {
    $(caja).textContent = texto;
    $(caja).className = 'mensaje ' + (texto ? (ok ? 'ok' : 'error') : 'oculto');
  }

  const r = await MS.api('paquetes.php');
  paquetes = r.ok ? r.paquetes : [];
  $('paquetes').innerHTML = paquetes.map(p => `
    <article class="paquete">
      <h3>${e(p.nombre)}</h3>
      <div class="cantidad">${p.tokens}<i class="tk"></i></div>
      <div class="regalo">${p.regalo ? `+ ${p.regalo} de regalo = <b>${p.total} tokens</b>` : 'tokens'}</div>
      <div class="precio-mxn">${pesos(p.precio)}</div>
      <small>${pesos(p.precio / p.total)} por token</small>
      <button class="btn btn-principal ancho" data-paquete="${p.id}">Elegir</button>
    </article>`).join('') || '<p class="ayuda">Por ahora no hay paquetes a la venta.</p>';

  $('paquetes').addEventListener('click', ev => {
    const b = ev.target.closest('[data-paquete]');
    if (!b) return;
    elegido = paquetes.find(p => p.id === Number(b.dataset.paquete));
    $('pagoNombre').textContent = elegido.nombre;
    $('pagoTokens').textContent = elegido.total + (elegido.regalo ? ` (${elegido.tokens} + ${elegido.regalo} de regalo)` : '');
    $('pagoPrecio').textContent = pesos(elegido.precio);
    $('pagoDespues').textContent = MS.sesion.saldo + elegido.total;
    mensaje('mensajePago', '');
    paso('pasoPago');
    $('btnConfirmar').focus();
  });
  $('btnCancelar').addEventListener('click', () => paso('pasoPaquetes'));

  $('btnConfirmar').addEventListener('click', async () => {
    $('btnConfirmar').disabled = true;
    const c = await MS.api('comprar_paquete.php', { id_paquete: elegido.id });
    $('btnConfirmar').disabled = false;
    if (c.login) return;
    if (!c.ok) { mensaje('mensajePago', c.error); return; }
    $('okReferencia').textContent = c.referencia;
    $('okPaquete').textContent = c.paquete;
    $('okTokens').textContent = c.tokens;
    $('okMonto').textContent = pesos(c.monto);
    $('okSaldo').textContent = c.saldo;
    $('okRecibo').href = `${MS.BASE}recibo.php?paquete=${encodeURIComponent(c.id_compra)}`;
    paso('pasoListo');
    MS.aviso(`Se agregaron ${c.tokens} tokens a tu saldo.`);
  });

  $('formCanje').addEventListener('submit', async ev => {
    ev.preventDefault();
    const campo = ev.target.codigo, codigo = campo.value.trim();
    if (!codigo) { mensaje('mensajeCanje', 'Escribe el código.'); return; }
    const c = await MS.api('canjear.php', { codigo });
    if (c.login) return;
    if (!c.ok) { mensaje('mensajeCanje', c.error + '.'); return; }      // "El código no existe" / "El código ya fue canjeado"
    mensaje('mensajeCanje', `Código ${c.codigo} canjeado: +${c.valor} tokens. Tu saldo ahora es de ${c.saldo} tokens.`, true);
    campo.value = '';
  });
})();
