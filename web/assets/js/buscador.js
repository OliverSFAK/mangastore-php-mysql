// MangaStore — buscador.js: buscador por facetas en memoria.
// El catálogo (148 obras) y los índices de géneros y autores se cargan una vez; las sugerencias y
// los filtros se resuelven con .filter() sin volver a consultar al servidor (como el reto 2 de la Práctica 8).
// Reglas:  géneros incluidos = debe tener TODOS · autores incluidos = CUALQUIERA de ellos
//          excluidos (−) = no debe tener NINGUNO · tipo y estado = cualquiera de los marcados
//          texto libre = se busca en el título. api/buscar.php aplica las mismas reglas con SQL.
const Buscador = (() => {
  const ORDENES = {
    titulo:    { nombre: 'Título (A–Z)',     f: (a, b) => a._titulo.localeCompare(b._titulo) },
    recientes: { nombre: 'Recientes',        f: (a, b) => b.fecha_alta.localeCompare(a.fecha_alta) },
    vendidos:  { nombre: 'Más vendidos',     f: (a, b) => b.ventas - a.ventas || b.puntaje - a.puntaje },
    puntaje:   { nombre: 'Mejor puntuados',  f: (a, b) => b.puntaje - a.puntaje },
    precio:    { nombre: 'Más baratos',      f: (a, b) => a.precio - b.precio || b.puntaje - a.puntaje },
  };
  const RAPIDOS = ['recientes', 'vendidos', 'puntaje', 'precio'];
  const FACETAS = { g: { nombre: 'Género', lista: () => MS.catalogo.generos, texto: x => x.nombre },
                    a: { nombre: 'Autor',  lista: () => MS.catalogo.autores, texto: x => x.mostrar } };
  const est = { q: '', inc: { g: new Set(), a: new Set() }, exc: { g: new Set(), a: new Set() },
                tipos: new Set(), estados: new Set(), orden: 'titulo' };
  const $ = id => document.getElementById(id);
  const e = MS.esc;
  let alCambiar = () => {};
  let filtroFaceta = { g: '', a: '' };

  const hayFiltros = () => !!(est.q || est.tipos.size || est.estados.size ||
    est.inc.g.size || est.inc.a.size || est.exc.g.size || est.exc.a.size || est.orden !== 'titulo');

  function cumple(m) {
    if (est.q && !m._titulo.includes(est.q)) return false;
    if (est.tipos.size && !est.tipos.has(m.tipo)) return false;
    if (est.estados.size && !est.estados.has(m.estado)) return false;
    for (const g of est.inc.g) if (!m.generos.includes(g)) return false;           // todos
    for (const g of est.exc.g) if (m.generos.includes(g)) return false;            // ninguno
    if (est.inc.a.size && !m.autores.some(a => est.inc.a.has(a))) return false;    // cualquiera
    for (const a of est.exc.a) if (m.autores.includes(a)) return false;
    return true;
  }

  async function resultados() {
    const c = MS.catalogo;
    if (MS.BUSCAR_EN_SERVIDOR && MS.MODO === 'php') {
      const r = await fetch('api/buscar.php?' + aURL());
      const d = await r.json();
      const porId = new Map(c.mangas.map(m => [m.id, m]));
      return d.ids.map(id => porId.get(id)).filter(Boolean);
    }
    return c.mangas.filter(cumple).sort(ORDENES[est.orden].f);
  }

  // ---------- estado <-> URL (para que funcione el botón Atrás y se pueda compartir) ----------
  function aURL() {
    const p = new URLSearchParams();
    if (est.q) p.set('q', est.q);
    for (const [k, s] of [['g', est.inc.g], ['xg', est.exc.g], ['a', est.inc.a], ['xa', est.exc.a], ['t', est.tipos], ['e', est.estados]])
      if (s.size) p.set(k, [...s].join(','));
    if (est.orden !== 'titulo') p.set('o', est.orden);
    return p.toString();
  }
  function deURL() {
    const p = new URLSearchParams(location.search), c = MS.catalogo;
    const nums = k => (p.get(k) || '').split(',').filter(Boolean).map(Number)
      .filter(id => (k.endsWith('g') ? c.generoPorId : c.autorPorId).has(id));   // ignora ids que no existen
    est.q = MS.normalizar(p.get('q') || '');
    est.inc.g = new Set(nums('g')); est.exc.g = new Set(nums('xg'));
    est.inc.a = new Set(nums('a')); est.exc.a = new Set(nums('xa'));
    est.tipos = new Set((p.get('t') || '').split(',').filter(Boolean));
    est.estados = new Set((p.get('e') || '').split(',').filter(Boolean));
    est.orden = ORDENES[p.get('o')] ? p.get('o') : 'titulo';
    $('q').value = p.get('q') || '';
  }

  // ---------- acciones ----------
  function poner(faceta, id, modo) {          // modo: 'inc' | 'exc' | null (quitar). Volver a pulsar lo quita.
    const otro = modo === 'inc' ? 'exc' : 'inc';
    const ya = modo && est[modo][faceta].has(id);
    est.inc[faceta].delete(id); est.exc[faceta].delete(id);
    if (modo && !ya) est[modo][faceta].add(id);
    cambio();
  }
  function limpiar() {
    est.q = ''; $('q').value = '';
    for (const s of [est.inc.g, est.inc.a, est.exc.g, est.exc.a, est.tipos, est.estados]) s.clear();
    est.orden = 'titulo'; cambio();
  }
  function cambio() {
    history.replaceState(null, '', location.pathname + (aURL() ? '?' + aURL() : ''));
    pintar(); alCambiar();
  }

  // ---------- pintado ----------
  const botones = (f, id) => `<button class="mas ${est.inc[f].has(id) ? 'puesto' : ''}" data-poner="${f}:${id}:inc" title="Incluir" aria-label="Incluir">+</button>` +
                             `<button class="menos ${est.exc[f].has(id) ? 'puesto' : ''}" data-poner="${f}:${id}:exc" title="Excluir" aria-label="Excluir">−</button>`;
  function resaltar(texto, q) {
    const i = MS.normalizar(texto).indexOf(q);
    return i < 0 || !q ? e(texto) : e(texto.slice(0, i)) + '<mark>' + e(texto.slice(i, i + q.length)) + '</mark>' + e(texto.slice(i + q.length));
  }
  function pintarSugerencias() {
    const q = MS.normalizar($('q').value), caja = $('sugerencias'), c = MS.catalogo;
    if (q.length < 2) { caja.classList.add('oculto'); return; }
    const grupo = (titulo, items) => items.length ? `<h4>${titulo}</h4>` + items.join('') : '';
    const gen = c.generos.filter(g => g._n.includes(q)).slice(0, 6)
      .map(g => `<div class="opcion"><span class="nombre">${resaltar(g.nombre, q)}</span>${botones('g', g.id)}</div>`);
    const aut = c.autores.filter(a => a._n.includes(q)).slice(0, 6)
      .map(a => `<div class="opcion"><span class="nombre">${resaltar(a.mostrar, q)}</span>${botones('a', a.id)}</div>`);
    const tit = c.mangas.filter(m => m._titulo.includes(q)).slice(0, 6)
      .map(m => `<a class="opcion" href="#" data-titulo="${e(m.titulo)}"><span class="nombre">${resaltar(m.titulo, q)}</span><small>${e(m.tipo)} · ${m.precio} tokens</small></a>`);
    caja.innerHTML = grupo('Géneros', gen) + grupo('Autores', aut) + grupo('Títulos', tit) ||
      '<div class="opcion"><span class="nombre">Sin coincidencias. Pulsa Enter para buscar en títulos.</span></div>';
    caja.classList.remove('oculto');
  }
  function pintarFaceta(f) {
    const F = FACETAS[f], q = MS.normalizar(filtroFaceta[f]);
    const sel = id => est.inc[f].has(id) || est.exc[f].has(id);
    const items = F.lista().filter(x => !q || x._n.includes(q)).sort((x, y) => sel(y.id) - sel(x.id));
    $('lista-' + f).innerHTML = items.map(x => `<div class="opcion"><span class="nombre">${e(F.texto(x))}</span>${botones(f, x.id)}</div>`).join('') ||
      '<div class="opcion"><span class="nombre">Sin coincidencias</span></div>';
    const n = est.inc[f].size + est.exc[f].size;
    $('cont-' + f).textContent = `(${n}/${F.lista().length})`;
    $('cont-' + f).classList.toggle('con', n > 0);
  }
  function pintarChips() {
    const c = MS.catalogo, chips = [];
    const chip = (clase, clave, valor, quitar) => `<span class="chip ${clase}"><span><span class="clave">${clase === 'exc' ? '− ' : ''}${clave}:</span> <span class="valor">${e(valor)}</span></span><button data-quitar="${quitar}" aria-label="Quitar ${e(valor)}">×</button></span>`;
    if (est.q) chips.push(chip('', 'Título', est.q, 'q'));
    for (const f of ['g', 'a']) for (const modo of ['inc', 'exc']) for (const id of est[modo][f]) {
      const x = (f === 'g' ? c.generoPorId : c.autorPorId).get(id);
      if (x) chips.push(chip(modo, FACETAS[f].nombre, FACETAS[f].texto(x), `${f}:${id}`));
    }
    for (const t of est.tipos) chips.push(chip('', 'Tipo', t, 't:' + t));
    for (const s of est.estados) chips.push(chip('', 'Estado', s, 'e:' + s));
    if (est.orden !== 'titulo') chips.push(chip('', 'Orden', ORDENES[est.orden].nombre, 'o'));
    $('chips').innerHTML = chips.join('') + (chips.length ? '<button class="limpiar" data-limpiar>Limpiar todo</button>' : '');
  }
  function pintarMenus() {
    const c = MS.catalogo, unicos = k => [...new Set(c.mangas.map(m => m[k]).filter(Boolean))].sort();
    $('menu-tipo').innerHTML = unicos('tipo').map(t => `<label><input type="checkbox" data-set="tipos" value="${e(t)}" ${est.tipos.has(t) ? 'checked' : ''}><i class="punto ${MS.claseTipo(t)}" style="background:var(--c)"></i>${e(t)}</label>`).join('');
    $('menu-estado').innerHTML = unicos('estado').map(s => `<label><input type="checkbox" data-set="estados" value="${e(s)}" ${est.estados.has(s) ? 'checked' : ''}>${e(s)}</label>`).join('');
    $('menu-orden').innerHTML = Object.entries(ORDENES).map(([k, o]) => `<label><input type="radio" name="orden" value="${k}" ${est.orden === k ? 'checked' : ''}>${o.nombre}</label>`).join('');
    $('rapidos').innerHTML = RAPIDOS.map(k => `<button class="rapido ${est.orden === k ? 'activo' : ''}" data-orden="${k}">${ORDENES[k].nombre}</button>`).join('');
  }
  function pintar() { pintarMenus(); pintarFaceta('g'); pintarFaceta('a'); pintarChips(); if (!$('sugerencias').classList.contains('oculto')) pintarSugerencias(); }

  // ---------- eventos ----------
  function cerrarMenus(salvo) {
    document.querySelectorAll('.menu-panel').forEach(p => { if (p !== salvo) p.classList.add('oculto'); });
    document.querySelectorAll('[data-menu]').forEach(b => b.setAttribute('aria-expanded', String(!!salvo && b.dataset.menu === salvo.id.slice(5))));
  }
  function iniciar(opciones) {
    alCambiar = opciones.alCambiar; deURL();
    let espera;
    $('q').addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(pintarSugerencias, 150); });
    $('q').addEventListener('focus', pintarSugerencias);
    $('q').addEventListener('keydown', ev => {
      if (ev.key === 'Enter') { est.q = MS.normalizar($('q').value); $('sugerencias').classList.add('oculto'); cambio(); }
      if (ev.key === 'Escape') $('sugerencias').classList.add('oculto');
    });
    document.querySelectorAll('[data-faceta]').forEach(i => i.addEventListener('input', () => { filtroFaceta[i.dataset.faceta] = i.value; pintarFaceta(i.dataset.faceta); }));
    document.addEventListener('click', ev => {
      const t = ev.target, poniendo = t.closest('[data-poner]'), quitando = t.closest('[data-quitar]'), menu = t.closest('[data-menu]');
      if (poniendo) { const [f, id, modo] = poniendo.dataset.poner.split(':'); poner(f, Number(id), modo); return; }
      if (quitando) {
        const [k, v] = quitando.dataset.quitar.split(/:(.*)/);
        if (k === 'q') { est.q = ''; $('q').value = ''; } else if (k === 'o') est.orden = 'titulo';
        else if (k === 't') est.tipos.delete(v); else if (k === 'e') est.estados.delete(v);
        else { est.inc[k].delete(Number(v)); est.exc[k].delete(Number(v)); }
        cambio(); return;
      }
      if (t.closest('[data-limpiar]')) { limpiar(); return; }
      if (t.closest('[data-orden]')) { const k = t.closest('[data-orden]').dataset.orden; est.orden = est.orden === k ? 'titulo' : k; cambio(); return; }
      if (t.closest('[data-titulo]')) { ev.preventDefault(); const v = t.closest('[data-titulo]').dataset.titulo; $('q').value = v; est.q = MS.normalizar(v); $('sugerencias').classList.add('oculto'); cambio(); return; }
      if (menu) { const p = $('menu-' + menu.dataset.menu), abrir = p.classList.contains('oculto'); cerrarMenus(abrir ? p : null); p.classList.toggle('oculto', !abrir); return; }
      if (!t.closest('.menu-panel')) cerrarMenus(null);
      if (!t.closest('.campo')) $('sugerencias').classList.add('oculto');
    });
    document.addEventListener('change', ev => {
      const i = ev.target;
      if (i.dataset.set) { est[i.dataset.set][i.checked ? 'add' : 'delete'](i.value); cambio(); }
      if (i.name === 'orden') { est.orden = i.value; cambio(); }
    });
    pintar();
  }
  return { iniciar, resultados, hayFiltros, estado: est, ORDENES };
})();
