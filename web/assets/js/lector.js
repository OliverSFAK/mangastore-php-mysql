// MangaStore — lector.js: lector de un tomo.
//   Continuo: todas las páginas hacia abajo; cada imagen se pide hasta que está cerca de la pantalla (carga diferida).
//   Página:   una página a la vez; se cambia con los botones, con ← → o tocando la mitad izquierda o derecha.
// La página actual se guarda sola en api/progreso.php (con una pausa de 0.8 s para no llamar en cada movimiento)
// y al volver a abrir el tomo se retoma ahí.
(() => {
  const L = window.MS_LECTOR, $ = id => document.getElementById(id);
  const hojas = $('hojas'), barra = $('barraLector');
  const url = p => `${MS.BASE}lector/imagen.php?m=${L.manga}&t=${L.tomo}&p=${p}`;
  let modo = localStorage.getItem('ms_lector_modo') === 'pagina' ? 'pagina' : 'continuo';
  let actual = L.inicio, guardada = 0, espera = null, observador = null;

  // ---------------- página actual, contador y progreso ----------------
  function ponerActual(p, guardar = true) {
    p = Math.max(1, Math.min(L.total, p));
    actual = p;
    $('numPagina').textContent = p;
    $('avance').style.width = (p / L.total * 100) + '%';
    $('btnAnterior').disabled = p <= 1;
    $('btnSiguiente').disabled = p >= L.total;
    $('finTomo').classList.toggle('visible', p >= L.total);
    if (guardar) { clearTimeout(espera); espera = setTimeout(guardarProgreso, 800); }
  }
  async function guardarProgreso() {
    if (L.admin || actual === guardada) return;           // vista de administrador: no guarda progreso
    const p = actual;
    const r = await MS.api('progreso.php', { id_manga: L.manga, tomo: L.tomo, pagina: p });
    if (r.ok) { guardada = p; $('guardado').textContent = `Guardado: pág. ${p}`; }
  }
  // Al cerrar o cambiar de pestaña se guarda lo último sin esperar (sendBeacon sale aunque la página se cierre).
  function guardarAlSalir() {
    if (L.admin || actual === guardada) return;
    const d = new FormData();
    d.append('csrf', window.MS_SESION.csrf); d.append('id_manga', L.manga); d.append('tomo', L.tomo); d.append('pagina', actual);
    if (navigator.sendBeacon(MS.BASE + 'api/progreso.php', d)) guardada = actual;
  }
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') guardarAlSalir(); });
  window.addEventListener('pagehide', guardarAlSalir);

  // ---------------- modo continuo ----------------
  function pintarContinuo() {
    let html = '';
    for (let p = 1; p <= L.total; p++) html += `<div class="hoja pendiente" id="hoja-${p}" data-p="${p}"><img alt="Página ${p}" data-src="${url(p)}"><span class="num">${p}</span></div>`;
    hojas.innerHTML = html;
    // Carga diferida: la imagen se pide cuando su hoja está a menos de 2 pantallas de distancia.
    observador = new IntersectionObserver(entradas => {
      for (const en of entradas) {
        if (!en.isIntersecting) continue;
        const img = en.target.querySelector('img');
        if (img.dataset.src) {
          img.addEventListener('load', () => en.target.classList.remove('pendiente'), { once: true });
          img.addEventListener('error', () => { en.target.classList.add('error'); en.target.querySelector('.num').textContent = `No se pudo cargar la página ${en.target.dataset.p}`; }, { once: true });
          img.src = img.dataset.src;
          delete img.dataset.src;
        }
        observador.unobserve(en.target);
      }
    }, { rootMargin: '200% 0px' });
    hojas.querySelectorAll('.hoja').forEach(h => observador.observe(h));
    if (actual > 1) irA(actual, false);
  }
  // La página actual es la primera hoja cuya parte de abajo ya pasó de la barra del lector.
  let marco = 0, reacomodando = null;
  function alDesplazar() {
    if (modo !== 'continuo' || marco || reacomodando) return;
    marco = requestAnimationFrame(() => {
      marco = 0;
      const tope = barra.getBoundingClientRect().bottom + 40;
      let a = 1, b = L.total;                        // búsqueda binaria: las hojas están en orden
      while (a < b) {
        const medio = (a + b) >> 1;
        if ($('hoja-' + medio).getBoundingClientRect().bottom > tope) b = medio; else a = medio + 1;
      }
      if (a !== actual) ponerActual(a);
    });
  }
  window.addEventListener('scroll', alDesplazar, { passive: true });
  // Al cambiar el tamaño de la ventana (o girar el celular) las hojas cambian de alto: se vuelve a la misma página.
  window.addEventListener('resize', () => {
    if (modo !== 'continuo') return;
    const p = actual;
    clearTimeout(reacomodando);
    reacomodando = setTimeout(() => { reacomodando = null; irA(p, false); }, 200);
  });

  // ---------------- modo página por página ----------------
  function pintarPagina() {
    observador?.disconnect();
    hojas.innerHTML = `<div class="hoja unica" id="hojaUnica"><img alt="" id="imgUnica"><span class="num"></span>
      <button class="zona izquierda" data-paso="-1" aria-label="Página anterior"></button>
      <button class="zona derecha" data-paso="1" aria-label="Página siguiente"></button></div>`;
    mostrarUnica();
  }
  function mostrarUnica() {
    const img = $('imgUnica'), hoja = $('hojaUnica');
    hoja.classList.add('pendiente');
    img.onload = () => hoja.classList.remove('pendiente');
    img.alt = 'Página ' + actual;
    img.src = url(actual);
    if (actual < L.total) new Image().src = url(actual + 1);       // adelanta la siguiente
    window.scrollTo({ top: 0, behavior: 'instant' });
  }

  // ---------------- moverse ----------------
  function irA(p, guardar = true) {
    p = Math.max(1, Math.min(L.total, p));
    ponerActual(p, guardar);
    if (modo === 'pagina') mostrarUnica();
    else {
      const y = $('hoja-' + p).getBoundingClientRect().top + window.scrollY - barra.offsetHeight - 6;
      // 'instant': la tienda usa desplazamiento suave, y con la animación a medias el cálculo de la página actual se confundía
      window.scrollTo({ top: y, behavior: 'instant' });
    }
  }
  function ponerModo(nuevo) {
    modo = nuevo;
    localStorage.setItem('ms_lector_modo', modo);
    $('modoContinuo').setAttribute('aria-pressed', String(modo === 'continuo'));
    $('modoPagina').setAttribute('aria-pressed', String(modo === 'pagina'));
    document.body.classList.toggle('modo-pagina', modo === 'pagina');
    if (modo === 'pagina') pintarPagina(); else pintarContinuo();
  }

  $('modoContinuo').addEventListener('click', () => ponerModo('continuo'));
  $('modoPagina').addEventListener('click', () => ponerModo('pagina'));
  $('btnAnterior').addEventListener('click', () => irA(actual - 1));
  $('btnSiguiente').addEventListener('click', () => irA(actual + 1));
  hojas.addEventListener('click', ev => { const z = ev.target.closest('[data-paso]'); if (z) irA(actual + Number(z.dataset.paso)); });
  document.addEventListener('keydown', ev => {
    if (ev.target.matches?.('input, select, textarea') || ev.ctrlKey || ev.altKey || ev.metaKey) return;
    if (ev.key === 'ArrowRight') { ev.preventDefault(); irA(actual + 1); }
    if (ev.key === 'ArrowLeft') { ev.preventDefault(); irA(actual - 1); }
  });
  $('selTomo').addEventListener('change', ev => {
    guardarAlSalir();
    location.href = `${MS.BASE}lector/leer.php?m=${L.manga}&t=${ev.target.value}`;
  });

  ponerActual(actual);          // también deja anotado que se abrió este tomo (así "Continuar" lleva aquí)
  ponerModo(modo);
})();
