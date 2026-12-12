// MangaStore — inicio.js: arma la página de inicio (destacado, secciones y rejilla de resultados).
// Con sesión (sesion.js) marca las obras del usuario y hace funcionar "Agregar al carrito" y "Favorito".
// En la maqueta (index.html con file://) no hay sesión: esos botones no hacen nada.
(async () => {
  const $ = id => document.getElementById(id), e = MS.esc, POR_PAGINA = 24;
  const conServidor = MS.MODO === 'php';
  let visibles = POR_PAGINA, lista = [], destacadoActual = 0;

  try { await Promise.all([MS.cargarCatalogo(), MS.cargarMisObras?.()]); }
  catch (err) { console.error('Error al cargar el catálogo:', err); $('rejilla').innerHTML = '<p>No se pudo cargar el catálogo.</p>'; return; }
  const c = MS.catalogo, mias = MS.misObras;
  const top = (orden, n) => [...c.mangas].sort(Buscador.ORDENES[orden].f).slice(0, n);

  // ---------- Destacado: las 5 obras mejor puntuadas, con selector lateral ----------
  const destacados = top('puntaje', 5);
  function accionesDestacado(m) {
    const ficha = conServidor ? `<a class="btn btn-borde" href="${MS.BASE}obra.php?id=${m.id}">Ver ficha</a>` : '';
    if (mias?.biblioteca.has(m.id)) {
      return `<a class="btn btn-principal" href="${MS.BASE}lector/leer.php?m=${m.id}">Leer</a>
              <span class="marca mia fija">✔ En tu biblioteca</span>${ficha}`;
    }
    const enCarrito = mias?.carrito.has(m.id), fav = mias?.favoritos.has(m.id);
    return (enCarrito
        ? `<a class="btn btn-principal" href="${MS.BASE}cuenta/carrito.php">En el carrito · ver carrito</a>`
        : `<button class="btn btn-principal" data-carrito="${m.id}">Agregar al carrito · ${m.precio}<i class="tk"></i></button>`)
      + `<button class="btn btn-borde" data-favorito="${m.id}" aria-pressed="${!!fav}">${fav ? '♥ En favoritos' : '♡ Favorito'}</button>${ficha}`;
  }
  function pintarDestacado(i) {
    destacadoActual = i;
    const m = destacados[i];
    const generos = m.generos.map(id => `<span class="etiqueta">${e(c.generoPorId.get(id)?.nombre)}</span>`).join('');
    const autores = m.autores.map(id => c.autorPorId.get(id)?.mostrar).join(', ');
    $('destacado').innerHTML = `
      <div class="destacado-principal">
        ${m.portada ? MS.imgPortada(m.portada, '', 'class="destacado-fondo"') : ''}
        <div class="destacado-contenido">
          <div class="destacado-portada">${MS.imgPortada(m.portada, 'Portada de ' + m.titulo)}</div>
          <div class="destacado-texto">
            <div class="sobretitulo">Destacado · nivel ${e(m.nivel)}</div>
            <h1>${e(m.titulo)}</h1>
            <div class="meta"><span class="tipo ${MS.claseTipo(m.tipo)}">${e(m.tipo)}</span><span>${e(autores)}</span>
              <span><b>${m.volumenes}</b> tomos · <b>${m.paginas}</b> páginas</span><span>★ <b>${m.puntaje.toFixed(2)}</b></span></div>
            <p class="sinopsis">${e(m.sinopsis)}</p>
            <div class="etiquetas">${generos}</div>
            <div class="acciones">${accionesDestacado(m)}</div>
          </div>
        </div>
      </div>
      <div class="destacado-lista">${destacados.map((d, k) => `<button class="${k === i ? 'activo' : ''}" data-destacado="${k}"><span class="mini">${MS.imgPortada(d.portada)}</span><span>${e(d.titulo)}</span></button>`).join('')}</div>`;
  }

  // ---------- Secciones de la página principal ----------
  const fila = (titulo, orden, conRank) => `<section class="seccion"><div class="seccion-cabeza"><h2 class="titulo-seccion">${titulo}</h2></div>
    <div class="fila">${top(orden, 12).map((m, i) => MS.tarjeta(m, conRank ? i + 1 : 0)).join('')}</div></section>`;
  const pintarFilas = () => { $('portada-inicio').innerHTML = fila('Más vendidos', 'vendidos', true) + fila('Agregados recientes', 'recientes', false); };

  // ---------- Resultados ----------
  function pintarRejilla() {
    $('rejilla').innerHTML = lista.slice(0, visibles).map(m => MS.tarjeta(m)).join('');
    $('verMas').classList.toggle('oculto', visibles >= lista.length);
    $('vacio').classList.toggle('oculto', lista.length > 0);
  }
  async function actualizar() {
    const filtrando = Buscador.hayFiltros();
    lista = await Buscador.resultados(); visibles = POR_PAGINA;
    $('destacado').classList.toggle('oculto', filtrando);
    $('portada-inicio').classList.toggle('oculto', filtrando);
    $('resultados-titulo').textContent = filtrando ? 'Resultados' : 'Todo el catálogo';
    $('resultados-cuenta').textContent = `${lista.length} ${lista.length === 1 ? 'obra' : 'obras'}` + (filtrando ? ` de ${c.mangas.length}` : '');
    pintarRejilla();
  }
  $('verMas').addEventListener('click', () => { visibles += POR_PAGINA; pintarRejilla(); });

  // Vuelve a pintar todo lo que muestra el estado del usuario (después de agregar al carrito o cambiar un favorito).
  const repintar = () => { pintarDestacado(destacadoActual); pintarFilas(); pintarRejilla(); };

  // ---------- Clics ----------
  document.addEventListener('click', async ev => {
    const t = ev.target;
    const sel = t.closest('[data-destacado]');
    if (sel) { pintarDestacado(Number(sel.dataset.destacado)); return; }
    const fav = t.closest('[data-favorito]'), car = t.closest('[data-carrito]');
    if (fav || car) {
      ev.preventDefault();                     // el corazón está dentro del enlace de la tarjeta: no abrir la ficha
      if (!conServidor) return;
      const r = fav ? await MS.alternarFavorito(Number(fav.dataset.favorito)) : await MS.agregarCarrito(Number(car.dataset.carrito));
      if (r && !r.login) repintar();
      return;
    }
    // Maqueta: las piezas sin integrar (carrito, acceso, ficha…) no hacen nada.
    if (!conServidor && t.closest('[data-pendiente], [data-manga]')) ev.preventDefault();
  });

  pintarDestacado(0);
  pintarFilas();
  Buscador.iniciar({ alCambiar: actualizar });
  actualizar();
})();
