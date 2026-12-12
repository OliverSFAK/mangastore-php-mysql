// MangaStore — datos.js: de dónde salen los datos y utilidades comunes.
// MODO 'maqueta' lee datos/catalogo.json; MODO 'php' pide api/catalogo.php (misma forma de respuesta).
// La maqueta solo se usa al abrir index.html con doble clic (file://). Servida por Apache —con o sin
// "index.php" en la URL, p. ej. localhost/mangastore/— siempre lee la base de datos.
const MS = {
  MODO: window.MS_SESION ? 'php' : 'maqueta',
  BASE: (window.MS_SESION && window.MS_SESION.base) || '',   // "/mangastore/" servido por Apache; '' en la maqueta
  BUSCAR_EN_SERVIDOR: false,   // true: los filtros los resuelve api/buscar.php con SQL; false: en memoria con .filter()
  catalogo: null,

  async cargarCatalogo() {
    const url = MS.MODO === 'php' ? MS.BASE + 'api/catalogo.php' : 'datos/catalogo.json';
    const r = await fetch(url);
    if (!r.ok) throw new Error('Error HTTP ' + r.status);
    const d = await r.json();
    d.generoPorId = new Map(d.generos.map(g => [g.id, g]));
    d.autorPorId = new Map(d.autores.map(a => [a.id, a]));
    d.mangas.forEach(m => { m._titulo = MS.normalizar(m.titulo); });
    d.generos.forEach(g => { g._n = MS.normalizar(g.nombre); });
    d.autores.forEach(a => { a._n = MS.normalizar(a.nombre + ' ' + a.mostrar); });
    MS.catalogo = d;
    return d;
  },

  // Quita acentos y mayúsculas para comparar: "Acción" y "accion" son lo mismo.
  normalizar: s => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(),
  // Escapa texto antes de meterlo al HTML (evita que un título con < > rompa la página).
  esc: s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])),
  claseTipo: t => 'tipo-' + MS.normalizar(t || 'manga').replace(/\s+/g, '-'),

  // Portada: si la obra no tiene o la imagen no carga (onerror), se pone el recuadro "Sin portada".
  get SIN_PORTADA() { return `<div class="sin-portada"><img src="${MS.BASE}assets/mascota/chibi_nada.svg" alt=""><span>Sin portada</span></div>`; },
  imgPortada(src, alt = '', extra = '') {
    if (!src) return MS.SIN_PORTADA;
    const url = src.startsWith('assets/') ? MS.BASE + src : src;      // las portadas locales se piden desde la raíz de la tienda
    return `<img src="${MS.esc(url)}" alt="${MS.esc(alt)}" ${extra} onerror="MS.portadaRota(this)">`;
  },
  portadaRota(img) {
    if (img.classList.contains('destacado-fondo')) { img.remove(); return; }   // el fondo difuminado solo se quita
    img.outerHTML = MS.SIN_PORTADA;
  },

  // Tarjeta de una obra. Enlaza a su ficha (obra.php). Con sesión muestra si ya es del usuario o si es favorita.
  tarjeta(m, rank) {
    const c = MS.catalogo, e = MS.esc, mias = MS.misObras;
    const autores = m.autores.map(id => c.autorPorId.get(id)?.mostrar).filter(Boolean).join(', ');
    const generos = m.generos.slice(0, 3).map(id => `<span class="etiqueta">${e(c.generoPorId.get(id)?.nombre)}</span>`).join('');
    const mia = mias?.biblioteca.has(m.id), fav = mias?.favoritos.has(m.id), enCarrito = mias?.carrito.has(m.id);
    const marca = mia ? '<span class="marca mia" title="En tu biblioteca">✔ En tu biblioteca</span>'
                : enCarrito ? '<span class="marca carrito" title="En tu carrito">En el carrito</span>' : '';
    const corazon = MS.sesion && !mia
      ? `<button class="corazon ${fav ? 'puesto' : ''}" data-favorito="${m.id}" aria-pressed="${!!fav}" aria-label="${fav ? 'Quitar de favoritos' : 'Agregar a favoritos'}" title="${fav ? 'Quitar de favoritos' : 'Agregar a favoritos'}">${fav ? '♥' : '♡'}</button>` : '';
    const href = MS.MODO === 'php' ? `${MS.BASE}obra.php?id=${m.id}` : '#';
    return `<a class="tarjeta ${mia ? 'es-mia' : ''}" href="${href}" data-manga="${m.id}" title="${e(m.titulo)}">
      <div class="portada">${MS.imgPortada(m.portada, '', 'loading="lazy"')}
        <span class="tipo ${MS.claseTipo(m.tipo)}">${e(m.tipo)}</span>${corazon}${marca}${rank ? `<span class="rank">${rank}</span>` : ''}</div>
      <h3>${e(m.titulo)}</h3>
      <div class="autores">${e(autores)}</div>
      <div class="etiquetas">${generos}</div>
      <div class="pie"><span>★ ${m.puntaje ? m.puntaje.toFixed(2) : '—'}</span><span class="precio">${m.precio}<i class="tk"></i></span></div>
    </a>`;
  },
};
