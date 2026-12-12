// MangaStore — sesion.js: lo común de las páginas con sesión.
// El servidor deja en window.MS_SESION { base, csrf, usuario, carrito } (inc/plantilla.php). Aquí:
//   MS.api()            → fetch a api/*.php con JSON y el token CSRF en el encabezado X-CSRF-Token
//   MS.aviso()          → mensaje flotante verde o rojo
//   MS.ponerEstado()    → actualiza el saldo y el contador del carrito del encabezado SIN recargar
//   MS.agregarCarrito() / MS.quitarCarrito() / MS.alternarFavorito()
// En la maqueta (index.html abierto con file://) no hay sesión: MS.sesion queda en null y nada de esto se usa.
(() => {
  const S = window.MS_SESION || { base: '', csrf: '', usuario: null, carrito: 0 };
  MS.BASE = S.base;
  MS.sesion = S.usuario;
  MS.misObras = { biblioteca: new Set(), favoritos: new Set(), carrito: new Set() };
  const $ = id => document.getElementById(id);

  // Llama a la API. datos = null → GET; con datos → POST en JSON. Siempre devuelve el objeto de respuesta
  // ({ ok: true, ... } o { ok: false, error }); si la sesión caducó manda a iniciar sesión.
  MS.api = async (ruta, datos = null) => {
    let d;
    try {
      const r = await fetch(S.base + 'api/' + ruta, datos === null ? {} : {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': S.csrf },
        body: JSON.stringify(datos),
      });
      d = await r.json();
    } catch (err) {
      console.error('Error al llamar a api/' + ruta, err);
      return { ok: false, error: 'No se pudo conectar con el servidor.' };
    }
    if (d.login) { MS.irAAcceso(); return d; }
    MS.ponerEstado(d);                       // si la respuesta trae saldo o contador del carrito, se actualiza el encabezado
    return d;
  };

  // Sin sesión: a iniciar sesión, y de regreso a esta misma página.
  MS.irAAcceso = () => {
    const aqui = (location.pathname + location.search).slice(S.base.length);
    location.href = S.base + 'cuenta/acceso.php?volver=' + encodeURIComponent(aqui);
  };

  MS.ponerEstado = ({ saldo, carrito }) => {
    if (typeof saldo === 'number' && MS.sesion) {
      MS.sesion.saldo = saldo;
      document.querySelectorAll('#saldoNum, [data-saldo]').forEach(n => { n.textContent = saldo; });
    }
    if (typeof carrito === 'number') {
      S.carrito = carrito;
      const c = $('carritoCuenta');
      if (c) { c.textContent = carrito; c.classList.toggle('oculto', !carrito); }
    }
  };

  MS.aviso = (texto, ok = true, ms = 4500) => {
    const caja = $('avisos');
    if (!caja) { console.log(texto); return; }
    const n = document.createElement('div');
    n.className = 'aviso-flotante ' + (ok ? 'ok' : 'error');
    n.setAttribute('role', ok ? 'status' : 'alert');
    n.textContent = texto;
    caja.appendChild(n);
    setTimeout(() => n.remove(), ms);
  };

  MS.agregarCarrito = async id => {
    if (!MS.sesion) { MS.irAAcceso(); return null; }
    const r = await MS.api('carrito.php', { accion: 'agregar', id_manga: id });
    if (r.login) return r;
    if (r.ok) MS.misObras.carrito.add(id);
    MS.aviso(r.ok ? r.mensaje : r.error, r.ok);
    return r;
  };
  MS.quitarCarrito = async id => {
    const r = await MS.api('carrito.php', { accion: 'quitar', id_manga: id });
    if (r.ok) MS.misObras.carrito.delete(id);
    if (!r.login) MS.aviso(r.ok ? r.mensaje : r.error, r.ok);
    return r;
  };
  MS.alternarFavorito = async id => {
    if (!MS.sesion) { MS.irAAcceso(); return null; }
    const r = await MS.api('favorito.php', { id_manga: id });
    if (r.login) return r;
    if (r.ok) MS.misObras.favoritos[r.favorito ? 'add' : 'delete'](id);
    MS.aviso(r.ok ? r.mensaje : r.error, r.ok);
    return r;
  };

  // Biblioteca, favoritos y carrito del usuario (para marcar las tarjetas de la tienda).
  MS.cargarMisObras = async () => {
    if (!MS.sesion) return MS.misObras;
    const r = await MS.api('mis_obras.php');
    if (r.ok) for (const k of ['biblioteca', 'favoritos', 'carrito']) MS.misObras[k] = new Set(r[k]);
    return MS.misObras;
  };

  // Menú del usuario (nombre ▾): abre y cierra; se cierra al pulsar fuera o con Escape.
  const boton = $('btnUsuario'), panel = $('panelUsuario');
  if (boton && panel) {
    const cerrar = () => { panel.classList.add('oculto'); boton.setAttribute('aria-expanded', 'false'); };
    boton.addEventListener('click', ev => {
      ev.stopPropagation();
      const abrir = panel.classList.contains('oculto');
      panel.classList.toggle('oculto', !abrir);
      boton.setAttribute('aria-expanded', String(abrir));
    });
    document.addEventListener('click', ev => { if (!ev.target.closest('#panelUsuario')) cerrar(); });
    document.addEventListener('keydown', ev => { if (ev.key === 'Escape') cerrar(); });
  }
})();
